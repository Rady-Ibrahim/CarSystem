<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Auth\Models\Admin;
use App\Domain\Catalog\Models\BodyType;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Catalog\Models\Color;
use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Geo\Services\GeoLookupService;
use App\Domain\Search\SearchTextNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogAdminTest extends TestCase
{
    use RefreshDatabase;

    private Admin $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->moderator = Admin::query()->create([
            'name' => 'Moderator',
            'email' => 'mod@example.com',
            'password' => 'password123',
            'role' => AdminRole::Moderator,
            'is_active' => true,
        ]);
    }

    private function png(string $name = 'logo.png'): UploadedFile
    {
        $content = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Z1ZkAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/catalog/governorates')->assertRedirect(route('admin.login'));
    }

    public function test_moderator_can_view_catalog_pages(): void
    {
        $this->actingAs($this->moderator, 'admin');

        foreach (['governorates', 'areas', 'brands', 'models'] as $type) {
            $this->get('/admin/catalog/'.$type)->assertOk()->assertSee('إضافة');
        }

        foreach (BodyType::query()->pluck('slug') as $slug) {
            $this->assertSame($slug, $slug);
        }

        foreach (['colors', 'body_types', 'fuel_types', 'transmissions', 'listing_conditions'] as $kind) {
            $this->get('/admin/catalog/options/'.$kind)->assertOk();
        }

        $this->get('/admin/catalog')->assertRedirect(route('admin.catalog.index', ['type' => 'governorates']));
    }

    public function test_governorate_create_update_toggle_and_cache_flush(): void
    {
        $this->actingAs($this->moderator, 'admin');
        $service = app(GeoLookupService::class);

        $before = collect($service->governorates())->pluck('name_ar');
        $this->assertNotContains('محافظة اختبار', $before);

        $this->post('/admin/catalog/governorates', [
            'name_ar' => 'محافظة اختبار',
            'name_en' => 'Test Gov',
            'is_active' => true,
            'sort_order' => 5,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $gov = Governorate::query()->where('name_ar', 'محافظة اختبار')->firstOrFail();
        $this->assertSame('test-gov', $gov->slug);
        $this->assertContains('محافظة اختبار', collect($service->governorates())->pluck('name_ar'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'catalog.created', 'entity_type' => 'Governorate', 'entity_id' => (string) $gov->id]);

        $this->put('/admin/catalog/governorates/'.$gov->id, [
            'name_ar' => 'محافظة معدلة',
            'name_en' => 'Test Gov',
            'slug' => 'test-gov',
            'is_active' => false,
            'sort_order' => 9,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $gov->refresh();
        $this->assertSame('محافظة معدلة', $gov->name_ar);
        $this->assertFalse($gov->is_active);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'catalog.updated', 'entity_type' => 'Governorate']);

        $this->post('/admin/catalog/governorates/'.$gov->id.'/toggle')->assertRedirect();
        $this->assertTrue($gov->fresh()->is_active);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'catalog.toggled', 'entity_type' => 'Governorate']);

        $this->post('/admin/catalog/governorates', [
            'name_ar' => 'محافظة مكررة',
            'slug' => 'test-gov',
        ])->assertSessionHasErrors('slug');
    }

    public function test_area_create_validates_duplicate_and_uses_normalized_name_key(): void
    {
        $this->actingAs($this->moderator, 'admin');
        $gov = Governorate::query()->where('slug', 'cairo')->firstOrFail();

        $this->post('/admin/catalog/areas', [
            'governorate_id' => $gov->id,
            'name_ar' => 'مدينة نصر',
        ])->assertSessionHasErrors('name_ar');

        $this->post('/admin/catalog/areas', [
            'governorate_id' => $gov->id,
            'name_ar' => 'أول مايو',
            'name_en' => 'First of May',
            'sort_order' => 3,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $area = Area::query()->where('governorate_id', $gov->id)->where('name_key', SearchTextNormalizer::normalize('أول مايو'))->firstOrFail();
        $this->assertSame('اول مايو', $area->name_key);

        $this->post('/admin/catalog/areas', [
            'governorate_id' => $gov->id,
            'name_ar' => 'اول مايو',
        ])->assertSessionHasErrors('name_ar');

        $giza = Governorate::query()->where('slug', 'giza')->firstOrFail();
        $this->post('/admin/catalog/areas', [
            'governorate_id' => $giza->id,
            'name_ar' => 'أول مايو',
        ])->assertSessionHasNoErrors();
    }

    public function test_brand_logo_upload_alias_parsing_and_replacement(): void
    {
        Storage::fake('public');
        $this->actingAs($this->moderator, 'admin');

        $this->post('/admin/catalog/brands', [
            'name_ar' => 'ماركة اختبار',
            'name_en' => 'Test Brand',
            'aliases' => "testbrand\nتيست, test brand\n",
            'is_popular' => true,
            'is_active' => true,
            'logo' => $this->png('logo1.png'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $brand = Brand::query()->where('name_ar', 'ماركة اختبار')->firstOrFail();
        $this->assertSame(['testbrand', 'تيست', 'test brand'], $brand->aliases);
        $this->assertTrue($brand->is_popular);
        $this->assertNotNull($brand->logo_path);
        $firstLogo = $brand->logo_path;
        Storage::disk('public')->assertExists($firstLogo);

        $this->put('/admin/catalog/brands/'.$brand->id, [
            'name_ar' => 'ماركة اختبار',
            'name_en' => 'Test Brand',
            'slug' => $brand->slug,
            'aliases' => 'testbrand',
            'is_popular' => false,
            'is_active' => true,
            'logo' => $this->png('logo2.png'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $brand->refresh();
        Storage::disk('public')->assertMissing($firstLogo);
        Storage::disk('public')->assertExists($brand->logo_path);
        $this->assertNotSame($firstLogo, $brand->logo_path);
        $this->assertFalse($brand->is_popular);

        $this->put('/admin/catalog/brands/'.$brand->id, [
            'name_ar' => 'ماركة اختبار',
            'name_en' => 'Test Brand',
            'slug' => $brand->slug,
            'remove_logo' => true,
            'is_active' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull($brand->fresh()->logo_path);

        $this->post('/admin/catalog/brands', [
            'name_ar' => 'ماركة اختبار',
        ])->assertSessionHasErrors('name_ar');

        $this->post('/admin/catalog/brands', [
            'name_ar' => 'ماركة أخرى',
            'logo' => UploadedFile::fake()->createWithContent('logo.txt', 'not an image'),
        ])->assertSessionHasErrors('logo');

        $this->assertSame(2, AdminAuditLog::query()->where('action', 'catalog.updated')->count());
    }

    public function test_model_creation_generates_slug_and_validates_years_and_duplicates(): void
    {
        $this->actingAs($this->moderator, 'admin');
        $brand = Brand::query()->where('slug', 'toyota')->firstOrFail();

        $this->post('/admin/catalog/models', [
            'brand_id' => $brand->id,
            'name_ar' => 'موديل اختبار',
            'name_en' => 'Test Model',
            'year_start' => 2020,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $model = CarModel::query()->where('brand_id', $brand->id)->where('name_key', SearchTextNormalizer::normalize('موديل اختبار'))->firstOrFail();
        $this->assertSame('toyota-test-model', $model->slug);

        $this->post('/admin/catalog/models', [
            'brand_id' => $brand->id,
            'name_ar' => 'موديل اختبار',
        ])->assertSessionHasErrors('name_ar');

        $this->post('/admin/catalog/models', [
            'brand_id' => $brand->id,
            'name_ar' => 'موديل سنة خطأ',
            'year_start' => 2022,
            'year_end' => 2020,
        ])->assertSessionHasErrors('year_end');
    }

    public function test_lookup_options_crud_and_hex_validation(): void
    {
        $this->actingAs($this->moderator, 'admin');

        $this->post('/admin/catalog/options/colors', [
            'name_ar' => 'لون اختبار',
            'hex_code' => 'red',
        ])->assertSessionHasErrors('hex_code');

        $this->post('/admin/catalog/options/colors', [
            'name_ar' => 'لون اختبار',
            'name_en' => 'Test Color',
            'hex_code' => '#A1B2C3',
            'sort_order' => 7,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $color = Color::query()->where('name_ar', 'لون اختبار')->firstOrFail();
        $this->assertSame('#A1B2C3', $color->hex_code);

        $this->post('/admin/catalog/options/colors', [
            'name_ar' => 'لون آخر',
            'slug' => $color->slug,
            'hex_code' => '#000000',
        ])->assertSessionHasErrors('slug');

        $this->put('/admin/catalog/options/colors/'.$color->id, [
            'name_ar' => 'لون معدل',
            'slug' => $color->slug,
            'hex_code' => '#112233',
            'is_active' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($color->fresh()->is_active);

        $this->post('/admin/catalog/options/colors/'.$color->id.'/toggle')->assertRedirect();
        $this->assertTrue($color->fresh()->is_active);

        $this->delete('/admin/catalog/options/colors/'.$color->id)->assertRedirect();
        $this->assertDatabaseMissing('colors', ['id' => $color->id]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'catalog.deleted', 'entity_type' => 'Color']);

        $this->post('/admin/catalog/options/body_types', [
            'name_ar' => 'نوع اختبار',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('body_types', ['name_ar' => 'نوع اختبار']);
    }

    public function test_deleting_referenced_catalog_item_is_rejected_with_friendly_message(): void
    {
        $this->actingAs($this->moderator, 'admin');
        $gov = Governorate::query()->where('slug', 'cairo')->firstOrFail();
        $this->assertTrue($gov->areas()->exists());

        $this->delete('/admin/catalog/governorates/'.$gov->id)
            ->assertRedirect()
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('governorates', ['id' => $gov->id]);

        $area = $gov->areas()->whereDoesntHave('governorate')->first();
        $this->assertNull($area);
    }

    public function test_deleting_unreferenced_governorate_succeeds(): void
    {
        $this->actingAs($this->moderator, 'admin');

        $gov = Governorate::query()->create([
            'name_ar' => 'محافظة فارغة',
            'slug' => 'empty-gov',
            'is_active' => true,
            'sort_order' => 99,
        ]);

        $this->delete('/admin/catalog/governorates/'.$gov->id)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('governorates', ['id' => $gov->id]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'catalog.deleted', 'entity_type' => 'Governorate']);
    }
}
