<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\CatalogImport;
use App\Domain\Admin\Services\AuditLogger;
use App\Domain\Catalog\Jobs\ProcessCatalogImportJob;
use App\Domain\Catalog\Services\CatalogExporter;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use League\Csv\Reader;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'type' => ['sometimes', 'nullable', Rule::in($this->types())],
            'status' => ['sometimes', 'nullable', 'string', 'max:30'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = CatalogImport::query()->with('admin')->orderByDesc('id');

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return view('admin.imports.index', [
            'imports' => $query->paginate(30)->withQueryString(),
            'filters' => $filters,
            'types' => $this->types(),
            'maxFileMb' => (int) config('catalog.max_file_mb', 10),
            'maxRows' => (int) config('catalog.max_rows', 50000),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $maxKb = max(1, (int) config('catalog.max_file_mb', 10)) * 1024;

        $data = $request->validate([
            'type' => ['required', Rule::in($this->types())],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:'.$maxKb],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $maxRows = max(1, (int) config('catalog.max_rows', 50000));

        try {
            $reader = Reader::fromPath($file->getRealPath());
            $reader->setHeaderOffset(0);
            $rows = 0;

            foreach ($reader->getRecords() as $ignored) {
                $rows++;

                if ($rows > $maxRows) {
                    break;
                }
            }
        } catch (\Throwable) {
            $rows = 0;
        }

        if ($rows > $maxRows) {
            throw ValidationException::withMessages([
                'file' => "عدد صفوف الملف يتجاوز الحد الأقصى ({$maxRows} صف).",
            ]);
        }

        $disk = (string) config('catalog.disk', 'local');
        $storedName = Str::uuid()->toString().'.csv';
        Storage::disk($disk)->putFileAs('catalog-imports', $file, $storedName);

        $admin = $request->user('admin');

        $import = CatalogImport::query()->create([
            'admin_id' => $admin?->id,
            'type' => $data['type'],
            'original_filename' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
            'disk' => $disk,
            'path' => 'catalog-imports/'.$storedName,
            'status' => CatalogImport::STATUS_PENDING,
        ]);

        ProcessCatalogImportJob::dispatch($import->id)->onQueue('default');

        $import->refresh();

        $audit->log('catalog.imported', $import, [], [
            'status' => $import->status,
            'total_rows' => $import->total_rows,
            'created_rows' => $import->created_rows,
            'updated_rows' => $import->updated_rows,
            'failed_rows' => $import->failed_rows,
        ], [
            'type' => $import->type,
            'filename' => $import->original_filename,
        ], $admin);

        return redirect()
            ->route('admin.imports.show', $import->id)
            ->with('status', 'تم رفع الملف وبدأت المعالجة.');
    }

    public function show(int $import): View
    {
        $model = CatalogImport::query()->with('admin')->findOrFail($import);

        return view('admin.imports.show', [
            'import' => $model,
            'errorRows' => $model->errors()->orderBy('row_number')->orderBy('id')->paginate(50)->withQueryString(),
        ]);
    }

    public function errors(int $import): StreamedResponse|RedirectResponse
    {
        $model = CatalogImport::query()->findOrFail($import);
        $path = $model->error_file_path;

        if (! is_string($path) || $path === '' || ! Storage::disk($model->disk)->exists($path)) {
            return back()->withErrors(['errors' => 'ملف الأخطاء غير متوفر لهذه العملية.']);
        }

        return Storage::disk($model->disk)->download($path, "import-{$model->id}-errors.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function template(Request $request, string $type, CatalogExporter $exporter, AuditLogger $audit): StreamedResponse
    {
        abort_unless(in_array($type, $this->types(), true), 404);

        $audit->log('catalog.exported', 'Catalog', [], [], [
            'type' => $type,
            'kind' => 'template',
        ], $request->user('admin'));

        return $exporter->template($type);
    }

    public function export(Request $request, string $type, CatalogExporter $exporter, AuditLogger $audit): StreamedResponse
    {
        abort_unless(in_array($type, $this->types(), true), 404);

        $audit->log('catalog.exported', 'Catalog', [], [], [
            'type' => $type,
            'kind' => 'export',
        ], $request->user('admin'));

        return $exporter->export($type);
    }

    /**
     * @return array<int, string>
     */
    private function types(): array
    {
        return (array) config('catalog.types', CatalogController::TYPES);
    }
}
