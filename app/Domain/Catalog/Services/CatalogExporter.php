<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogExporter
{
    /**
     * @return array<int, string>
     */
    public static function columns(string $type): array
    {
        return match ($type) {
            'governorates' => ['name_ar', 'name_en', 'slug', 'is_active', 'sort_order'],
            'areas' => ['governorate_slug', 'name_ar', 'name_en', 'is_active', 'sort_order'],
            'brands' => ['name_ar', 'name_en', 'slug', 'aliases', 'is_popular', 'is_active', 'sort_order'],
            'models' => ['brand_slug', 'name_ar', 'name_en', 'slug', 'aliases', 'year_start', 'year_end', 'is_active', 'sort_order'],
            default => throw new \InvalidArgumentException("Unsupported catalog type: {$type}"),
        };
    }

    public static function safeCell(?string $value): string
    {
        $value = (string) $value;

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }

    public function template(string $type): StreamedResponse
    {
        return $this->download($type, true);
    }

    public function export(string $type): StreamedResponse
    {
        return $this->download($type, false);
    }

    private function download(string $type, bool $template): StreamedResponse
    {
        $filename = $template ? "template-{$type}.csv" : "{$type}.csv";

        return response()->streamDownload(function () use ($type, $template): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::columns($type), ',', '"', '');

            if ($template) {
                fclose($out);

                return;
            }

            $write = function (array $row) use ($out): void {
                $cells = array_map(
                    fn ($cell) => self::safeCell(is_bool($cell) ? ($cell ? '1' : '0') : (string) ($cell ?? '')),
                    $row,
                );
                fputcsv($out, $cells, ',', '"', '');
            };

            if ($type === 'governorates') {
                Governorate::query()->orderBy('sort_order')->orderBy('id')->chunkById(500, function ($rows) use ($write): void {
                    foreach ($rows as $row) {
                        $write([$row->name_ar, $row->name_en, $row->slug, $row->is_active, $row->sort_order]);
                    }
                });
            } elseif ($type === 'areas') {
                Area::query()->with('governorate')->orderBy('sort_order')->orderBy('id')->chunkById(500, function ($rows) use ($write): void {
                    foreach ($rows as $row) {
                        $write([$row->governorate?->slug, $row->name_ar, $row->name_en, $row->is_active, $row->sort_order]);
                    }
                });
            } elseif ($type === 'brands') {
                Brand::query()->orderBy('sort_order')->orderBy('id')->chunkById(500, function ($rows) use ($write): void {
                    foreach ($rows as $row) {
                        $write([
                            $row->name_ar,
                            $row->name_en,
                            $row->slug,
                            implode('|', $row->aliases ?? []),
                            $row->is_popular,
                            $row->is_active,
                            $row->sort_order,
                        ]);
                    }
                });
            } elseif ($type === 'models') {
                CarModel::query()->with('brand')->orderBy('sort_order')->orderBy('id')->chunkById(500, function ($rows) use ($write): void {
                    foreach ($rows as $row) {
                        $write([
                            $row->brand?->slug,
                            $row->name_ar,
                            $row->name_en,
                            $row->slug,
                            implode('|', $row->aliases ?? []),
                            $row->year_start,
                            $row->year_end,
                            $row->is_active,
                            $row->sort_order,
                        ]);
                    }
                });
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
