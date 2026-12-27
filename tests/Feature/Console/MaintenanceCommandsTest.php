<?php

namespace Tests\Feature\Console;

use App\Domain\Auth\Models\OtpCode;
use App\Domain\Auth\Models\User;
use App\Domain\Engagement\Models\Favourite;
use App\Domain\Engagement\Models\Report;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use App\Domain\Media\Enums\ImageProcessingStatus;
use App\Domain\Media\Models\ListingImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsListings;
use Tests\TestCase;

class MaintenanceCommandsTest extends TestCase
{
    use BuildsListings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_expire_command_expires_only_due_published_listings(): void
    {
        $owner = User::factory()->create();
        $due = $this->makeListing($owner, ListingStatus::Published);
        $due->forceFill(['expires_at' => now()->subMinute()])->save();

        $future = $this->makeListing($owner, ListingStatus::Published);
        $future->forceFill(['expires_at' => now()->addDay()])->save();

        $pending = $this->makeListing($owner, ListingStatus::Pending);
        $pending->forceFill(['expires_at' => now()->subDay()])->save();

        $this->artisan('listings:expire')->assertSuccessful();

        $this->assertSame(ListingStatus::Expired, $due->fresh()->status);
        $this->assertSame(ListingStatus::Published, $future->fresh()->status);
        $this->assertSame(ListingStatus::Pending, $pending->fresh()->status);

        $this->assertDatabaseHas('listing_status_history', [
            'listing_id' => $due->id,
            'from_status' => 'published',
            'to_status' => 'expired',
            'actor_type' => 'system',
            'reason_code' => 'listing_expired',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $owner->id,
            'notifiable_type' => User::class,
        ]);
        $this->assertDatabaseHas('analytics_events', [
            'event_name' => 'listing_expired',
            'listing_id' => $due->id,
        ]);

        $this->artisan('listings:expire')->assertSuccessful();
        $this->assertSame(1, DB::table('listing_status_history')
            ->where('listing_id', $due->id)
            ->where('to_status', 'expired')
            ->count());
    }

    public function test_expiry_reminders_are_sent_once_within_window(): void
    {
        $owner = User::factory()->create();

        $soon = $this->makeListing($owner, ListingStatus::Published);
        $soon->forceFill(['expires_at' => now()->addDays(2)])->save();

        $far = $this->makeListing($owner, ListingStatus::Published);
        $far->forceFill(['expires_at' => now()->addDays(20)])->save();

        $this->artisan('listings:send-expiry-reminders')->assertSuccessful();

        $this->assertNotNull($soon->fresh()->expiry_reminder_sent_at);
        $this->assertNull($far->fresh()->expiry_reminder_sent_at);
        $this->assertDatabaseCount('notifications', 1);

        $this->artisan('listings:send-expiry-reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_otp_prune_removes_old_codes_only(): void
    {
        $old = $this->insertOtp('01000000001', overrides: ['expires_at' => now()->subDays(2), 'created_at' => now()->subDays(2)]);
        $recent = $this->insertOtp('01000000002', overrides: ['expires_at' => now()->addMinutes(5)]);

        $this->artisan('otp:prune')->assertSuccessful();

        $this->assertDatabaseMissing('otp_codes', ['id' => $old->id]);
        $this->assertDatabaseHas('otp_codes', ['id' => $recent->id]);
    }

    public function test_media_cleanup_purges_old_trashed_images_and_orphan_temps(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $listing = $this->makeListing(User::factory()->create(), ListingStatus::Draft);
        $images = $this->makeReadyImages($listing, 2);

        $trashed = $images[0];
        $paths = array_values($trashed->variants);
        Storage::disk('public')->put($paths[0], 'x');
        $trashed->forceFill(['deleted_at' => now()->subDays(10)])->save();

        $kept = $images[1];
        Storage::disk('public')->put(array_values($kept->variants)[0], 'y');

        Storage::disk('local')->put('tmp/listings/orphan/source', 'x');
        Storage::disk('local')->put('tmp/listings/referenced/source', 'x');
        $kept->forceFill(['original_path' => 'tmp/listings/referenced/source'])->save();

        $stuck = ListingImage::query()->create([
            'listing_id' => $listing->id,
            'disk' => 'public',
            'processing_status' => ImageProcessingStatus::Processing,
            'sort_order' => 5,
        ]);
        DB::table('listing_images')->where('id', $stuck->id)->update([
            'updated_at' => now()->subHours(2),
            'created_at' => now()->subHours(2),
        ]);

        $this->artisan('media:cleanup-orphans')->assertSuccessful();

        $this->assertDatabaseMissing('listing_images', ['id' => $trashed->id]);
        Storage::disk('public')->assertMissing($paths[0]);
        Storage::disk('local')->assertMissing('tmp/listings/orphan/source');
        Storage::disk('local')->assertExists('tmp/listings/referenced/source');
        $this->assertDatabaseHas('listing_images', ['id' => $kept->id]);
        $this->assertSame(ImageProcessingStatus::Failed, $stuck->fresh()->processing_status);
        $this->assertSame('processing_timeout', $stuck->fresh()->failure_code);
    }

    public function test_reindex_search_rebuilds_search_text(): void
    {
        $listing = $this->makeListing(
            User::factory()->create(),
            ListingStatus::Published,
            ['title' => 'تويوتا كورولا للبيع', 'description' => 'سيارة عائلية بحالة ممتازة جداً للاستخدام اليومي'],
        );

        DB::table('listings')->where('id', $listing->id)->update(['search_text' => null]);

        $this->artisan('listings:reindex-search')->assertSuccessful();

        $fresh = $listing->fresh();
        $this->assertStringContainsString('كورولا', (string) $fresh->search_text);
        $this->assertStringContainsString('تويوتا', (string) $fresh->search_text);
    }

    public function test_recover_stale_imports_marks_old_processing_failed(): void
    {
        $oldId = DB::table('catalog_imports')->insertGetId([
            'type' => 'brands',
            'original_filename' => 'brands.csv',
            'disk' => 'local',
            'path' => 'imports/brands.csv',
            'status' => 'processing',
            'started_at' => now()->subHours(2),
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        $recentId = DB::table('catalog_imports')->insertGetId([
            'type' => 'brands',
            'original_filename' => 'brands2.csv',
            'disk' => 'local',
            'path' => 'imports/brands2.csv',
            'status' => 'processing',
            'started_at' => now()->subMinutes(5),
            'created_at' => now()->subMinutes(5),
            'updated_at' => now()->subMinutes(5),
        ]);

        $this->artisan('imports:recover-stale')->assertSuccessful();

        $old = DB::table('catalog_imports')->find($oldId);
        $recent = DB::table('catalog_imports')->find($recentId);

        $this->assertSame('failed', $old->status);
        $this->assertNotNull($old->finished_at);
        $this->assertSame('processing', $recent->status);
    }

    public function test_recount_counters_reports_and_optionally_fixes(): void
    {
        $owner = User::factory()->create();
        $listing = $this->makeListing($owner, ListingStatus::Published);

        Favourite::query()->create(['user_id' => $owner->id, 'listing_id' => $listing->id]);
        Report::query()->create([
            'listing_id' => $listing->id,
            'reporter_user_id' => User::factory()->create()->id,
            'reason_code' => 'fraud',
            'status' => 'open',
        ]);

        $this->artisan('listings:recount-counters')->assertSuccessful();
        $this->assertSame(0, (int) $listing->fresh()->favourites_count);
        $this->assertSame(0, (int) $listing->fresh()->reports_count);

        $this->artisan('listings:recount-counters', ['--fix' => true])->assertSuccessful();
        $this->assertSame(1, (int) $listing->fresh()->favourites_count);
        $this->assertSame(1, (int) $listing->fresh()->reports_count);
    }
}
