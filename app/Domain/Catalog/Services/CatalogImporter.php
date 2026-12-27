<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Admin\Models\CatalogImport;
use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Auth\Models\Admin;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Search\Jobs\ReindexListingSearchJob;
use App\Domain\Search\SearchTextNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Csv\Reader;

class CatalogImporter
{
    /**
     * @var array<int, string>
     */
    private const TYPES = ['governorates', 'areas', 'brands', 'models'];

    public function process(CatalogImport $import): void
    {
        $import->forceFill([
            'status' => CatalogImport::STATUS_PROCESSING,
            'started_at' => now(),
            'finished_at' => null,
            'total_rows' => 0,
            'created_rows' => 0,
            'updated_rows' => 0,
            'failed_rows' => 0,
            'error_file_path' => null,
        ])->save();

        $import->errors()->delete();

        $stream = null;

        try {
            if (! in_array($import->type, self::TYPES, true)) {
                $this->fail($import, 'invalid_type', 'نوع الاستيراد غير مدعوم.');

                return;
            }

            $stream = Storage::disk($import->disk)->readStream($import->path);

            if (! is_resource($stream)) {
                $this->fail($import, 'file_missing', 'تعذر قراءة ملف الاستيراد.');

                return;
            }

            $reader = Reader::fromStream($stream);
            $reader->setHeaderOffset(0);

            $header = $reader->getHeader() ?? [];
            $header = array_map(fn ($value) => ltrim((string) $value, "\xEF\xBB\xBF"), $header);
            $expected = CatalogExporter::columns($import->type);

            if ($header !== $expected) {
                $this->fail($import, 'invalid_header', 'ترويسة الملف غير متطابقة مع القالب المطلوب.', [
                    'header' => $header,
                    'expected' => $expected,
                ]);

                return;
            }

            $maxRows = max(1, (int) config('catalog.max_rows', 50000));
            $batchSize = max(1, (int) config('catalog.batch_size', 500));

            $seen = [];
            $batch = [];
            $counters = ['total' => 0, 'created' => 0, 'updated' => 0, 'failed' => 0];

            foreach ($reader->getRecords() as $offset => $record) {
                $counters['total']++;

                if ($counters['total'] > $maxRows) {
                    $this->fail($import, 'too_many_rows', "عدد الصفوف يتجاوز الحد الأقصى ({$maxRows} صف).");

                    return;
                }

                $batch[] = [(int) $offset + 1, is_array($record) ? $record : []];

                if (count($batch) >= $batchSize) {
                    $this->flushBatch($import, $batch, $seen, $counters);
                    $batch = [];
                }
            }

            if ($batch !== []) {
                $this->flushBatch($import, $batch, $seen, $counters);
            }

            $import->forceFill([
                'total_rows' => $counters['total'],
                'created_rows' => $counters['created'],
                'updated_rows' => $counters['updated'],
                'failed_rows' => $counters['failed'],
                'status' => $counters['failed'] > 0 ? CatalogImport::STATUS_COMPLETED_WITH_ERRORS : CatalogImport::STATUS_COMPLETED,
                'finished_at' => now(),
            ])->save();

            if ($counters['failed'] > 0) {
                $import->forceFill(['error_file_path' => $this->writeErrorFile($import)])->save();
            }

            $this->auditCompletion($import);

            if (($counters['created'] + $counters['updated']) > 0) {
                ReindexListingSearchJob::dispatch();
            }
        } catch (\Throwable $e) {
            report($e);
            $this->fail($import, 'processing_failed', 'فشلت معالجة ملف الاستيراد بسبب خطأ غير متوقع.');
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * @param  array<int, array{0: int, 1: array<string, mixed>}>  $batch
     * @param  array<string, bool>  $seen
     * @param  array{total: int, created: int, updated: int, failed: int}  $counters
     */
    private function flushBatch(CatalogImport $import, array $batch, array &$seen, array &$counters): void
    {
        $errorRows = [];

        DB::transaction(function () use ($import, $batch, &$seen, &$counters, &$errorRows): void {
            foreach ($batch as [$rowNumber, $record]) {
                $result = $this->validateRow($import->type, $record, $seen);

                if ($result['errors'] !== []) {
                    foreach ($result['errors'] as $error) {
                        $errorRows[] = [
                            'import_id' => $import->id,
                            'row_number' => $rowNumber,
                            'column_name' => $error['column'],
                            'error_code' => $error['code'],
                            'message' => $error['message'],
                            'raw_data' => json_encode($record, JSON_UNESCAPED_UNICODE),
                            'created_at' => now(),
                        ];
                    }
                    $counters['failed']++;

                    continue;
                }

                $created = $this->persistRow($import->type, $result);

                if ($result['seen_key'] !== null) {
                    $seen[$result['seen_key']] = true;
                }

                $counters[$created ? 'created' : 'updated']++;
            }

            if ($errorRows !== []) {
                $import->errors()->insert($errorRows);
            }
        });

        $import->forceFill([
            'total_rows' => $counters['total'],
            'created_rows' => $counters['created'],
            'updated_rows' => $counters['updated'],
            'failed_rows' => $counters['failed'],
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, bool>  $seen
     * @return array{errors: array<int, array{column: ?string, code: string, message: string}>, existing: ?Model, data: array<string, mixed>, seen_key: ?string}
     */
    private function validateRow(string $type, array $row, array $seen): array
    {
        return match ($type) {
            'governorates' => $this->validateGovernorate($row, $seen),
            'areas' => $this->validateArea($row, $seen),
            'brands' => $this->validateBrand($row, $seen),
            default => $this->validateModel($row, $seen),
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, bool>  $seen
     * @return array{errors: array<int, array{column: ?string, code: string, message: string}>, existing: ?Model, data: array<string, mixed>, seen_key: ?string}
     */
    private function validateGovernorate(array $row, array $seen): array
    {
        $errors = [];
        $nameAr = $this->textField($row, 'name_ar', $errors, 100, true);
        $nameEn = $this->textField($row, 'name_en', $errors, 100, false);
        $slug = $this->slugField($row, $errors, 100);
        $isActive = $this->booleanField($row, 'is_active', $errors, true);
        $sortOrder = $this->integerField($row, 'sort_order', $errors, 0, 0, 65535);

        $seenKey = $slug !== null ? 'governorates:'.$slug : null;

        if ($seenKey !== null && isset($seen[$seenKey])) {
            $errors[] = ['column' => 'slug', 'code' => 'duplicate_in_file', 'message' => 'هذا الصف مكرر داخل الملف.'];
        }

        $existing = $slug !== null ? Governorate::query()->where('slug', $slug)->first() : null;

        return [
            'errors' => $errors,
            'existing' => $existing,
            'data' => [
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'slug' => $slug,
                'is_active' => $isActive,
                'sort_order' => $sortOrder,
            ],
            'seen_key' => $seenKey,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, bool>  $seen
     * @return array{errors: array<int, array{column: ?string, code: string, message: string}>, existing: ?Model, data: array<string, mixed>, seen_key: ?string}
     */
    private function validateArea(array $row, array $seen): array
    {
        $errors = [];
        $governorateSlug = trim((string) ($row['governorate_slug'] ?? ''));
        $governorateId = null;

        if ($governorateSlug === '') {
            $errors[] = ['column' => 'governorate_slug', 'code' => 'required_field', 'message' => 'هذا الحقل مطلوب.'];
        } elseif (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $governorateSlug) || strlen($governorateSlug) > 100) {
            $errors[] = ['column' => 'governorate_slug', 'code' => 'invalid_slug', 'message' => 'قيمة slug غير صالحة.'];
        } else {
            $governorate = Governorate::query()->where('slug', $governorateSlug)->first();

            if ($governorate === null) {
                $errors[] = ['column' => 'governorate_slug', 'code' => 'governorate_not_found', 'message' => 'المحافظة غير موجودة.'];
            } else {
                $governorateId = $governorate->id;
            }
        }

        $nameAr = $this->textField($row, 'name_ar', $errors, 120, true);
        $nameEn = $this->textField($row, 'name_en', $errors, 120, false);
        $isActive = $this->booleanField($row, 'is_active', $errors, true);
        $sortOrder = $this->integerField($row, 'sort_order', $errors, 0, 0, 65535);

        $nameKey = $nameAr !== null ? SearchTextNormalizer::normalize($nameAr) : '';

        if ($nameAr !== null && $nameKey === '') {
            $errors[] = ['column' => 'name_ar', 'code' => 'invalid_name', 'message' => 'اسم المنطقة غير صالح.'];
        }

        $seenKey = ($governorateId !== null && $nameKey !== '') ? "areas:{$governorateId}|{$nameKey}" : null;

        if ($seenKey !== null && isset($seen[$seenKey])) {
            $errors[] = ['column' => 'name_ar', 'code' => 'duplicate_in_file', 'message' => 'هذا الصف مكرر داخل الملف.'];
        }

        $existing = ($governorateId !== null && $nameKey !== '')
            ? Area::query()->where('governorate_id', $governorateId)->where('name_key', $nameKey)->first()
            : null;

        return [
            'errors' => $errors,
            'existing' => $existing,
            'data' => [
                'governorate_id' => $governorateId,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'name_key' => $nameKey,
                'is_active' => $isActive,
                'sort_order' => $sortOrder,
            ],
            'seen_key' => $seenKey,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, bool>  $seen
     * @return array{errors: array<int, array{column: ?string, code: string, message: string}>, existing: ?Model, data: array<string, mixed>, seen_key: ?string}
     */
    private function validateBrand(array $row, array $seen): array
    {
        $errors = [];
        $nameAr = $this->textField($row, 'name_ar', $errors, 100, true);
        $nameEn = $this->textField($row, 'name_en', $errors, 100, false);
        $slug = $this->slugField($row, $errors, 120);
        $isPopular = $this->booleanField($row, 'is_popular', $errors, false);
        $isActive = $this->booleanField($row, 'is_active', $errors, true);
        $sortOrder = $this->integerField($row, 'sort_order', $errors, 0, 0, 65535);

        $nameKey = $nameAr !== null ? SearchTextNormalizer::normalize($nameAr) : '';

        if ($nameAr !== null && $nameKey === '') {
            $errors[] = ['column' => 'name_ar', 'code' => 'invalid_name', 'message' => 'اسم الماركة غير صالح.'];
        }

        $seenKey = $nameKey !== '' ? 'brands:'.$nameKey : null;

        if ($seenKey !== null && isset($seen[$seenKey])) {
            $errors[] = ['column' => 'name_ar', 'code' => 'duplicate_in_file', 'message' => 'هذا الصف مكرر داخل الملف.'];
        }

        $existingByName = $nameKey !== '' ? Brand::query()->where('name_key', $nameKey)->first() : null;
        $existingBySlug = $slug !== null ? Brand::query()->where('slug', $slug)->first() : null;

        if ($existingByName !== null && $existingBySlug !== null && $existingByName->id !== $existingBySlug->id) {
            $errors[] = ['column' => 'slug', 'code' => 'conflict', 'message' => 'قيمة slug مستخدمة لماركة أخرى.'];
        } elseif ($slug !== null && $existingBySlug !== null && $existingByName === null) {
            // Slug exists for a brand whose name differs; update that brand through the slug match.
        }

        return [
            'errors' => $errors,
            'existing' => $existingByName ?? $existingBySlug,
            'data' => [
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'name_key' => $nameKey,
                'slug' => $slug,
                'aliases' => $this->parseAliases($row['aliases'] ?? null),
                'is_popular' => $isPopular,
                'is_active' => $isActive,
                'sort_order' => $sortOrder,
            ],
            'seen_key' => $seenKey,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, bool>  $seen
     * @return array{errors: array<int, array{column: ?string, code: string, message: string}>, existing: ?Model, data: array<string, mixed>, seen_key: ?string}
     */
    private function validateModel(array $row, array $seen): array
    {
        $errors = [];
        $brandSlug = trim((string) ($row['brand_slug'] ?? ''));
        $brandId = null;

        if ($brandSlug === '') {
            $errors[] = ['column' => 'brand_slug', 'code' => 'required_field', 'message' => 'هذا الحقل مطلوب.'];
        } elseif (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $brandSlug) || strlen($brandSlug) > 120) {
            $errors[] = ['column' => 'brand_slug', 'code' => 'invalid_slug', 'message' => 'قيمة slug غير صالحة.'];
        } else {
            $brand = Brand::query()->where('slug', $brandSlug)->first();

            if ($brand === null) {
                $errors[] = ['column' => 'brand_slug', 'code' => 'brand_not_found', 'message' => 'الماركة غير موجودة.'];
            } else {
                $brandId = $brand->id;
            }
        }

        $nameAr = $this->textField($row, 'name_ar', $errors, 120, true);
        $nameEn = $this->textField($row, 'name_en', $errors, 120, false);
        $slug = $this->slugField($row, $errors, 160);
        $yearStart = $this->integerField($row, 'year_start', $errors, null, 1900, 2100);
        $yearEnd = $this->integerField($row, 'year_end', $errors, null, 1900, 2100);
        $isActive = $this->booleanField($row, 'is_active', $errors, true);
        $sortOrder = $this->integerField($row, 'sort_order', $errors, 0, 0, 65535);

        if ($yearStart !== null && $yearEnd !== null && $yearStart > $yearEnd) {
            $errors[] = ['column' => 'year_end', 'code' => 'invalid_year_range', 'message' => 'سنة البداية يجب ألا تتجاوز سنة النهاية.'];
        }

        $nameKey = $nameAr !== null ? SearchTextNormalizer::normalize($nameAr) : '';

        if ($nameAr !== null && $nameKey === '') {
            $errors[] = ['column' => 'name_ar', 'code' => 'invalid_name', 'message' => 'اسم الموديل غير صالح.'];
        }

        $seenKey = ($brandId !== null && $nameKey !== '') ? "models:{$brandId}|{$nameKey}" : null;

        if ($seenKey !== null && isset($seen[$seenKey])) {
            $errors[] = ['column' => 'name_ar', 'code' => 'duplicate_in_file', 'message' => 'هذا الصف مكرر داخل الملف.'];
        }

        $existingByName = ($brandId !== null && $nameKey !== '')
            ? CarModel::query()->where('brand_id', $brandId)->where('name_key', $nameKey)->first()
            : null;
        $existingBySlug = $slug !== null ? CarModel::query()->where('slug', $slug)->first() : null;

        if ($existingByName !== null && $existingBySlug !== null && $existingByName->id !== $existingBySlug->id) {
            $errors[] = ['column' => 'slug', 'code' => 'conflict', 'message' => 'قيمة slug مستخدمة لموديل آخر.'];
        }

        return [
            'errors' => $errors,
            'existing' => $existingByName ?? $existingBySlug,
            'data' => [
                'brand_id' => $brandId,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'name_key' => $nameKey,
                'slug' => $slug,
                'aliases' => $this->parseAliases($row['aliases'] ?? null),
                'year_start' => $yearStart,
                'year_end' => $yearEnd,
                'is_active' => $isActive,
                'sort_order' => $sortOrder,
            ],
            'seen_key' => $seenKey,
        ];
    }

    /**
     * @param  array{errors: array<int, array{column: ?string, code: string, message: string}>, existing: ?Model, data: array<string, mixed>, seen_key: ?string}  $result
     */
    private function persistRow(string $type, array $result): bool
    {
        if ($result['existing'] instanceof Model) {
            $result['existing']->fill($result['data'])->save();

            return false;
        }

        $modelClass = match ($type) {
            'governorates' => Governorate::class,
            'areas' => Area::class,
            'brands' => Brand::class,
            default => CarModel::class,
        };

        $modelClass::query()->create($result['data']);

        return true;
    }

    /**
     * @param  array<int, array{column: ?string, code: string, message: string}>  $errors
     */
    private function textField(array $row, string $column, array &$errors, int $max, bool $required): ?string
    {
        $value = trim((string) ($row[$column] ?? ''));

        if ($value === '') {
            if ($required) {
                $errors[] = ['column' => $column, 'code' => 'required_field', 'message' => 'هذا الحقل مطلوب.'];
            }

            return null;
        }

        if (mb_strlen($value) > $max) {
            $errors[] = ['column' => $column, 'code' => 'invalid_length', 'message' => "الحد الأقصى للطول هو {$max} حرف."];

            return null;
        }

        return $value;
    }

    /**
     * @param  array<int, array{column: ?string, code: string, message: string}>  $errors
     */
    private function slugField(array $row, array &$errors, int $max, string $column = 'slug'): ?string
    {
        $value = trim((string) ($row[$column] ?? ''));

        if ($value === '') {
            $errors[] = ['column' => $column, 'code' => 'required_field', 'message' => 'هذا الحقل مطلوب.'];

            return null;
        }

        if (strlen($value) > $max) {
            $errors[] = ['column' => $column, 'code' => 'invalid_length', 'message' => "الحد الأقصى للطول هو {$max} حرف."];

            return null;
        }

        if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value)) {
            $errors[] = ['column' => $column, 'code' => 'invalid_slug', 'message' => 'قيمة slug غير صالحة (أحرف لاتينية صغيرة وأرقام وشرطات فقط).'];

            return null;
        }

        return $value;
    }

    /**
     * @param  array<int, array{column: ?string, code: string, message: string}>  $errors
     */
    private function booleanField(array $row, string $column, array &$errors, bool $default): bool
    {
        $value = strtolower(trim((string) ($row[$column] ?? '')));

        if ($value === '') {
            return $default;
        }

        if (in_array($value, ['1', 'true', 'yes'], true)) {
            return true;
        }

        if (in_array($value, ['0', 'false', 'no'], true)) {
            return false;
        }

        $errors[] = ['column' => $column, 'code' => 'invalid_boolean', 'message' => 'قيمة منطقية غير صالحة (استخدم 1 أو 0).'];

        return $default;
    }

    /**
     * @param  array<int, array{column: ?string, code: string, message: string}>  $errors
     */
    private function integerField(array $row, string $column, array &$errors, ?int $default, int $min, int $max): ?int
    {
        $value = trim((string) ($row[$column] ?? ''));

        if ($value === '') {
            return $default;
        }

        if (! preg_match('/^\d+$/', $value)) {
            $errors[] = ['column' => $column, 'code' => 'invalid_integer', 'message' => 'قيمة رقمية غير صالحة.'];

            return $default;
        }

        $number = (int) $value;

        if ($number < $min || $number > $max) {
            $errors[] = ['column' => $column, 'code' => 'invalid_integer', 'message' => "القيمة يجب أن تكون بين {$min} و{$max}."];

            return $default;
        }

        return $number;
    }

    /**
     * @return array<int, string>
     */
    private function parseAliases(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $items = array_map(static fn ($item) => trim((string) $item), explode('|', $raw));

        return array_values(array_unique(array_filter($items, static fn ($item) => $item !== '')));
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function fail(CatalogImport $import, string $code, string $message, array $raw = []): void
    {
        $import->errors()->create([
            'row_number' => 0,
            'column_name' => null,
            'error_code' => $code,
            'message' => $message,
            'raw_data' => $raw === [] ? null : $raw,
            'created_at' => now(),
        ]);

        $import->forceFill([
            'status' => CatalogImport::STATUS_FAILED,
            'finished_at' => now(),
            'error_file_path' => $this->writeErrorFile($import),
        ])->save();

        $this->auditCompletion($import);
    }

    private function writeErrorFile(CatalogImport $import): ?string
    {
        $tmp = fopen('php://temp', 'r+');

        if (! is_resource($tmp)) {
            return null;
        }

        fwrite($tmp, "\xEF\xBB\xBF");
        fputcsv($tmp, ['row_number', 'column_name', 'error_code', 'message', 'raw_data'], ',', '"', '');

        $import->errors()->chunkById(500, function ($errors) use ($tmp): void {
            foreach ($errors as $error) {
                $cells = [
                    $error->row_number,
                    $error->column_name,
                    $error->error_code,
                    $error->message,
                    json_encode($error->raw_data, JSON_UNESCAPED_UNICODE),
                ];

                fputcsv($tmp, array_map(
                    static fn ($cell) => CatalogExporter::safeCell((string) ($cell ?? '')),
                    $cells,
                ), ',', '"', '');
            }
        });

        rewind($tmp);
        $path = 'catalog-imports/errors/import-'.$import->id.'-errors.csv';
        $stored = Storage::disk($import->disk)->writeStream($path, $tmp);
        fclose($tmp);

        return $stored ? $path : null;
    }

    private function auditCompletion(CatalogImport $import): void
    {
        $admin = $import->admin_id !== null ? Admin::query()->find($import->admin_id) : null;

        app(AuditLogger::class)->log('catalog.import_completed', $import, [], [
            'status' => $import->status,
            'total_rows' => $import->total_rows,
            'created_rows' => $import->created_rows,
            'updated_rows' => $import->updated_rows,
            'failed_rows' => $import->failed_rows,
        ], [
            'type' => $import->type,
            'filename' => $import->original_filename,
        ], $admin);
    }
}
