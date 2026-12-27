<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Admin\Models\CatalogImport;
use App\Domain\Auth\Models\Admin;
use App\Domain\Auth\Models\User;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsListings;
use Tests\TestCase;

class CatalogImportTest extends TestCase
{
    use BuildsListings;
    use RefreshDatabase;

    private Admin $superAdmin;

    private Admin $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake((string) config('catalog.disk', 'local'));

        $this->superAdmin = Admin::query()->create([
            'name' => 'Super',
            'email' => 'super@example.com',
            'password' => 'password123',
            'role' => AdminRole::SuperAdmin,
            'is_active' => true,
        ]);

        $this->moderator = Admin::query()->create([
            'name' => 'Moderator',
            'email' => 'mod@example.com',
            'password' => 'password123',
            'role' => AdminRole::Moderator,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<int, string>  $header
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function csv(array $header, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $header, ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '');
        }

        rewind($out);
        $content = (string) stream_get_contents($out);
        fclose($out);

        return $content;
    }

    private function upload(string $type, string $content, string $filename = 'import.csv'): CatalogImport
    {
        $response = $this->actingAs($this->superAdmin, 'admin')->post('/admin/imports', [
            'type' => $type,
            'file' => UploadedFile::fake()->createWithContent($filename, $content),
        ]);

        $response->assertRedirect()->assertSessionHasNoErrors();

        return CatalogImport::query()->latest('id')->firstOrFail();
    }

    public function test_only_super_admin_can_access_imports(): void
    {
        $this->get('/admin/imports')->assertRedirect(route('admin.login'));
        $this->get('/admin/imports/templates/governorates')->assertRedirect(route('admin.login'));

        $this->actingAs($this->moderator, 'admin');
        $this->get('/admin/imports')->assertForbidden();
        $this->post('/admin/imports', [])->assertForbidden();
        $this->get('/admin/imports/templates/governorates')->assertForbidden();
        $this->get('/admin/imports/export/governorates')->assertForbidden();

        $import = CatalogImport::query()->create([
            'admin_id' => $this->superAdmin->id,
            'type' => 'governorates',
            'original_filename' => 'x.csv',
            'disk' => (string) config('catalog.disk', 'local'),
            'path' => 'catalog-imports/x.csv',
            'status' => 'failed',
        ]);
        $this->get('/admin/imports/'.$import->id)->assertForbidden();
        $this->get('/admin/imports/'.$import->id.'/errors')->assertForbidden();

        $this->actingAs($this->superAdmin, 'admin');
        $this->get('/admin/imports')->assertOk()->assertSee('رفع ملف CSV');
        $this->get('/admin/imports/'.$import->id)->assertOk();
    }

    public function test_templates_have_bom_and_exact_headers_for_each_type(): void
    {
        $this->actingAs($this->superAdmin, 'admin');

        $expected = [
            'governorates' => ['name_ar', 'name_en', 'slug', 'is_active', 'sort_order'],
            'areas' => ['governorate_slug', 'name_ar', 'name_en', 'is_active', 'sort_order'],
            'brands' => ['name_ar', 'name_en', 'slug', 'aliases', 'is_popular', 'is_active', 'sort_order'],
            'models' => ['brand_slug', 'name_ar', 'name_en', 'slug', 'aliases', 'year_start', 'year_end', 'is_active', 'sort_order'],
        ];

        foreach ($expected as $type => $columns) {
            $response = $this->get('/admin/imports/templates/'.$type);
            $response->assertOk();
            $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

            $content = $response->streamedContent();
            $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
            $firstLine = trim(substr($content, 3));
            $this->assertSame(implode(',', $columns), $firstLine);
        }

        $this->assertSame(4, AdminAuditLog::query()->where('action', 'catalog.exported')->count());
    }

    public function test_valid_areas_import_is_idempotent(): void
    {
        $content = $this->csv(
            ['governorate_slug', 'name_ar', 'name_en', 'is_active', 'sort_order'],
            [
                ['cairo', 'منطقة تجريبية أولى', 'Demo Area One', '1', '9'],
                ['giza', 'منطقة تجريبية ثانية', '', 'true', '5'],
            ],
        );

        $import = $this->upload('areas', $content, 'areas.csv');

        $this->assertSame('completed', $import->status);
        $this->assertSame(2, $import->total_rows);
        $this->assertSame(2, $import->created_rows);
        $this->assertSame(0, $import->updated_rows);
        $this->assertSame(0, $import->failed_rows);
        $this->assertNull($import->error_file_path);
        $this->assertNotNull($import->started_at);
        $this->assertNotNull($import->finished_at);
        $this->assertSame(2, Area::query()->where('name_ar', 'like', 'منطقة تجريبية%')->count());

        $again = $this->upload('areas', $content, 'areas.csv');
        $this->assertSame('completed', $again->status);
        $this->assertSame(2, $again->total_rows);
        $this->assertSame(0, $again->created_rows);
        $this->assertSame(2, $again->updated_rows);
        $this->assertSame(0, $again->failed_rows);
        $this->assertSame(2, Area::query()->where('name_ar', 'like', 'منطقة تجريبية%')->count());

        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'catalog.imported', 'entity_type' => 'CatalogImport']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'catalog.import_completed', 'entity_type' => 'CatalogImport']);
    }

    public function test_mixed_file_imports_valid_rows_and_reports_row_errors(): void
    {
        $content = $this->csv(
            ['governorate_slug', 'name_ar', 'name_en', 'is_active', 'sort_order'],
            [
                ['cairo', 'منطقة صحيحة', 'Good Area', '1', '1'],
                ['unknown-gov', 'منطقة محافظة خطأ', '', '1', '2'],
                ['cairo', 'منطقة صحيحة', '', '1', '3'],
                ['cairo', '', '', '1', '4'],
                ['cairo', 'منطقة خيار خطأ', '', 'maybe', 'not-a-number'],
            ],
        );

        $import = $this->upload('areas', $content, 'areas-mixed.csv');

        $this->assertSame('completed_with_errors', $import->status);
        $this->assertSame(5, $import->total_rows);
        $this->assertSame(1, $import->created_rows);
        $this->assertSame(0, $import->updated_rows);
        $this->assertSame(4, $import->failed_rows);
        $this->assertNotNull($import->error_file_path);
        Storage::disk($import->disk)->assertExists($import->error_file_path);
        $this->assertDatabaseHas('areas', ['name_ar' => 'منطقة صحيحة']);
        $this->assertDatabaseMissing('areas', ['name_ar' => 'منطقة محافظة خطأ']);

        $errors = $import->errors()->orderBy('row_number')->get();
        $this->assertGreaterThanOrEqual(5, $errors->count());

        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $import->id,
            'row_number' => 3,
            'column_name' => 'governorate_slug',
            'error_code' => 'governorate_not_found',
        ]);
        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $import->id,
            'row_number' => 4,
            'error_code' => 'duplicate_in_file',
        ]);
        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $import->id,
            'row_number' => 5,
            'column_name' => 'name_ar',
            'error_code' => 'required_field',
        ]);
        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $import->id,
            'row_number' => 6,
            'column_name' => 'is_active',
            'error_code' => 'invalid_boolean',
        ]);
        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $import->id,
            'row_number' => 6,
            'column_name' => 'sort_order',
            'error_code' => 'invalid_integer',
        ]);

        foreach ($errors as $error) {
            $this->assertNotEmpty($error->message);
            $this->assertIsArray($error->raw_data);
        }

        $download = $this->get('/admin/imports/'.$import->id.'/errors');
        $download->assertOk();
        $download->assertDownload("import-{$import->id}-errors.csv");
        $csv = $download->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('governorate_not_found', $csv);
        $this->assertStringContainsString('duplicate_in_file', $csv);

        $this->get('/admin/imports/'.$import->id)->assertOk()->assertSee('منطقة محافظة خطأ');
    }

    public function test_invalid_header_marks_import_failed_with_generic_error(): void
    {
        $import = $this->upload('governorates', "wrong,header\nfoo,bar\n", 'bad.csv');

        $this->assertSame('failed', $import->status);
        $this->assertSame(0, $import->created_rows);
        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $import->id,
            'error_code' => 'invalid_header',
            'row_number' => 0,
        ]);
        $this->assertNotNull($import->error_file_path);
    }

    public function test_brand_and_model_import_validates_and_reindexes_listing_search_text(): void
    {
        $user = User::factory()->create();
        $toyota = Brand::query()->where('slug', 'toyota')->firstOrFail();
        $listing = $this->makeListing($user, ListingStatus::Published, ['brand_id' => $toyota->id]);
        DB::table('listings')->where('id', $listing->id)->update(['search_text' => 'stale']);

        $brands = $this->csv(
            ['name_ar', 'name_en', 'slug', 'aliases', 'is_popular', 'is_active', 'sort_order'],
            [
                ['تويوتا', 'Toyota', 'toyota', 'toyota|aliasbrand|تويوتا', '1', '1', '0'],
                ['ماركة csv', 'CSV Brand', 'csv-brand', 'csvbrand|brand alt', '0', '1', '50'],
                ['ماركة slug خطأ', 'Bad Brand', 'Bad Slug!', '', '0', '1', '51'],
                ['ماركة صف', 'Row Brand', 'row-brand', '', 'maybe', '0', '52'],
            ],
        );
        $brandImport = $this->upload('brands', $brands, 'brands.csv');

        $this->assertSame('completed_with_errors', $brandImport->status);
        $this->assertSame(1, $brandImport->created_rows);
        $this->assertSame(1, $brandImport->updated_rows);
        $this->assertSame(2, $brandImport->failed_rows);
        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $brandImport->id,
            'row_number' => 4,
            'column_name' => 'slug',
            'error_code' => 'invalid_slug',
        ]);
        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $brandImport->id,
            'row_number' => 5,
            'column_name' => 'is_popular',
            'error_code' => 'invalid_boolean',
        ]);

        $csvBrand = Brand::query()->where('slug', 'csv-brand')->firstOrFail();
        $this->assertSame('ماركة csv', $csvBrand->name_ar);
        $this->assertSame(['csvbrand', 'brand alt'], $csvBrand->aliases);
        $this->assertFalse($csvBrand->is_popular);

        $this->assertStringContainsString('aliasbrand', (string) Listing::query()->find($listing->id)->search_text);

        $models = $this->csv(
            ['brand_slug', 'name_ar', 'name_en', 'slug', 'aliases', 'year_start', 'year_end', 'is_active', 'sort_order'],
            [
                ['toyota', 'موديل csv', 'CSV Model', 'toyota-csv-model', 'csvmodel|موديل', '2020', '2025', '1', '90'],
                ['missing-brand', 'موديل ماركة مفقودة', '', 'missing-model', '', '', '', '1', '91'],
                ['toyota', 'موديل سنة خطأ', '', 'bad-years', '', '2024', '2020', '1', '92'],
                ['toyota', 'موديل csv', '', 'dup-model', '', '', '', '1', '93'],
            ],
        );
        $modelImport = $this->upload('models', $models, 'models.csv');

        $this->assertSame('completed_with_errors', $modelImport->status);
        $this->assertSame(1, $modelImport->created_rows);
        $this->assertSame(3, $modelImport->failed_rows);
        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $modelImport->id,
            'row_number' => 3,
            'column_name' => 'brand_slug',
            'error_code' => 'brand_not_found',
        ]);
        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $modelImport->id,
            'row_number' => 4,
            'column_name' => 'year_end',
            'error_code' => 'invalid_year_range',
        ]);
        $this->assertDatabaseHas('catalog_import_errors', [
            'import_id' => $modelImport->id,
            'row_number' => 5,
            'error_code' => 'duplicate_in_file',
        ]);

        $model = CarModel::query()->where('brand_id', $toyota->id)->where('slug', 'toyota-csv-model')->firstOrFail();
        $this->assertSame(['csvmodel', 'موديل'], $model->aliases);
        $this->assertSame(2020, $model->year_start);
        $this->assertSame(2025, $model->year_end);
    }

    public function test_governorate_import_and_export_round_trip_with_injection_guard(): void
    {
        Governorate::query()->create([
            'name_ar' => '=SUM(1,1)',
            'name_en' => '+cmd|calc',
            'slug' => 'inject-test',
            'is_active' => true,
            'sort_order' => 500,
        ]);

        $this->actingAs($this->superAdmin, 'admin');
        $response = $this->get('/admin/imports/export/governorates');
        $response->assertOk();
        $response->assertDownload('governorates.csv');
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"\'=SUM(1,1)"', $csv);
        $this->assertStringContainsString(",'+cmd|calc,", $csv);
        $this->assertStringNotContainsString(',=SUM(1,1),', $csv);

        $import = $this->upload('governorates', $this->csv(
            ['name_ar', 'name_en', 'slug', 'is_active', 'sort_order'],
            [
                ['محافظة مستوردة', 'Imported Gov', 'imported-gov', '0', '77'],
                ['محافظة اخرى', 'Another Gov', 'another-gov', '1', '78'],
                ['', 'No Name', 'no-name', '1', '79'],
            ],
        ), 'governorates.csv');

        $this->assertSame('completed_with_errors', $import->status);
        $this->assertSame(2, $import->created_rows);
        $this->assertSame(1, $import->failed_rows);
        $gov = Governorate::query()->where('slug', 'imported-gov')->firstOrFail();
        $this->assertSame('محافظة مستوردة', $gov->name_ar);
        $this->assertFalse($gov->is_active);
        $this->assertSame(77, $gov->sort_order);

        foreach (['areas', 'brands', 'models'] as $type) {
            $this->get('/admin/imports/export/'.$type)->assertOk();
        }
    }

    public function test_upload_rejects_rows_over_limit_and_bad_type(): void
    {
        config(['catalog.max_rows' => 3]);
        $this->actingAs($this->superAdmin, 'admin');

        $csv = $this->csv(
            ['name_ar', 'name_en', 'slug', 'is_active', 'sort_order'],
            [
                ['أ', '', 'a-one', '1', '1'],
                ['ب', '', 'b-two', '1', '2'],
                ['ج', '', 'c-three', '1', '3'],
                ['د', '', 'd-four', '1', '4'],
            ],
        );

        $this->post('/admin/imports', [
            'type' => 'governorates',
            'file' => UploadedFile::fake()->createWithContent('rows.csv', $csv),
        ])->assertSessionHasErrors('file');

        $this->post('/admin/imports', [
            'type' => 'colors',
            'file' => UploadedFile::fake()->createWithContent('rows.csv', $csv),
        ])->assertSessionHasErrors('type');

        $this->post('/admin/imports', [
            'type' => 'governorates',
            'file' => UploadedFile::fake()->createWithContent('rows.txt', 'plain text without good type?'),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, CatalogImport::query()->count());
    }
}
