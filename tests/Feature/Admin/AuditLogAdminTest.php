<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Auth\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogAdminTest extends TestCase
{
    use RefreshDatabase;

    private Admin $superAdmin;

    private Admin $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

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

    private function log(array $overrides = []): AdminAuditLog
    {
        $log = AdminAuditLog::query()->create(array_merge([
            'admin_id' => $this->superAdmin->id,
            'action' => 'report.dismissed',
            'entity_type' => 'Listing',
            'entity_id' => 'TESTID',
            'before' => ['price' => 100, 'title' => 'قديم'],
            'after' => ['price' => 200, 'title' => 'قديم'],
        ], $overrides));

        if (isset($overrides['created_at'])) {
            $log->forceFill(['created_at' => $overrides['created_at']])->save();
        }

        return $log;
    }

    public function test_audit_logs_are_super_admin_only_and_read_only(): void
    {
        $log = $this->log();

        $this->actingAs($this->moderator, 'admin')->get('/admin/audit-logs')->assertForbidden();
        $this->actingAs($this->moderator, 'admin')->get('/admin/audit-logs/export')->assertForbidden();

        $this->actingAs($this->superAdmin, 'admin')->get('/admin/audit-logs/'.$log->id)->assertNotFound();
        $this->actingAs($this->superAdmin, 'admin')->delete('/admin/audit-logs')->assertStatus(405);
        $this->actingAs($this->superAdmin, 'admin')->put('/admin/audit-logs')->assertStatus(405);

        $this->assertDatabaseHas('admin_audit_logs', ['id' => $log->id]);
    }

    public function test_filters_by_admin_action_entity_and_date_range(): void
    {
        $this->log(['action' => 'report.dismissed', 'created_at' => '2026-01-10 10:00:00']);
        $this->log(['action' => 'listing.rejected', 'created_at' => '2026-02-10 10:00:00', 'entity_type' => 'Report', 'entity_id' => 'R1']);
        $this->log(['action' => 'user.suspended', 'admin_id' => $this->moderator->id, 'created_at' => '2026-03-10 10:00:00']);

        $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/audit-logs?action=listing.rejected')
            ->assertOk()
            ->assertSee('listing.rejected')
            ->assertDontSee('report.dismissed');

        $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/audit-logs?entity_type=Report&entity_id=R1')
            ->assertOk()
            ->assertSee('listing.rejected')
            ->assertDontSee('user.suspended');

        $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/audit-logs?admin_id='.$this->moderator->id)
            ->assertOk()
            ->assertSee('user.suspended')
            ->assertDontSee('report.dismissed');

        $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/audit-logs?date_from=2026-02-01&date_to=2026-02-28')
            ->assertOk()
            ->assertSee('listing.rejected')
            ->assertDontSee('report.dismissed')
            ->assertDontSee('user.suspended');

        $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/audit-logs?from=2026-01-01&to=2026-01-31')
            ->assertOk()
            ->assertSee('report.dismissed')
            ->assertDontSee('listing.rejected');
    }

    public function test_invalid_date_range_returns_validation_error(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->from('/admin/audit-logs')
            ->get('/admin/audit-logs?date_from=2026-03-01&date_to=2026-02-01')
            ->assertSessionHasErrors('date_to');
    }

    public function test_diff_is_rendered_in_readable_form(): void
    {
        $this->log();

        $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/audit-logs')
            ->assertOk()
            ->assertSee('price')
            ->assertSee('100')
            ->assertSee('200')
            ->assertSee('قبل')
            ->assertSee('بعد');
    }

    public function test_export_filters_and_sanitizes_csv_injection(): void
    {
        $this->log(['action' => "=cmd|' /C calc'!A0", 'created_at' => '2026-01-05 10:00:00', 'metadata' => ['note' => '+SUM(A1:A2)']]);
        $this->log(['action' => 'listing.rejected', 'created_at' => '2026-02-05 10:00:00']);

        $response = $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/audit-logs/export?date_from=2026-01-01&date_to=2026-01-31');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();

        $this->assertStringContainsString("'=cmd", $content);
        $this->assertStringNotContainsString('listing.rejected', $content);
    }
}
