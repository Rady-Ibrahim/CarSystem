<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Auth\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(AdminRole $role = AdminRole::SuperAdmin, bool $active = true, string $password = 'password123'): Admin
    {
        return Admin::query()->create([
            'name' => 'Admin '.$role->value,
            'email' => $role->value.'@example.com',
            'password' => $password,
            'role' => $role,
            'is_active' => $active,
        ]);
    }

    public function test_login_page_renders(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('دخول لوحة التحكم');
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/listings')->assertRedirect('/admin/login');
    }

    public function test_admin_can_login_and_is_audited(): void
    {
        $admin = $this->makeAdmin();

        $response = $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ]);

        $response->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertNotNull($admin->fresh()->last_login_at);
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'admin.login',
        ]);
    }

    public function test_invalid_credentials_are_rejected_and_audited(): void
    {
        $admin = $this->makeAdmin();

        $this->from('/admin/login')
            ->post('/admin/login', [
                'email' => $admin->email,
                'password' => 'wrong-password',
            ])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest('admin');
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'admin.login_failed',
        ]);
    }

    public function test_inactive_admin_cannot_login(): void
    {
        $admin = $this->makeAdmin(active: false);

        $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('admin');
    }

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        $admin = $this->makeAdmin();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', [
                'email' => $admin->email,
                'password' => 'wrong-password',
            ]);
        }

        $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ])->assertStatus(429);

        $this->assertGuest('admin');
    }

    public function test_disabled_admin_is_logged_out_of_existing_session(): void
    {
        $admin = $this->makeAdmin(AdminRole::Moderator, false);

        $this->actingAs($admin, 'admin')
            ->get('/admin')
            ->assertRedirect('/admin/login');

        $this->assertGuest('admin');
    }

    public function test_moderator_cannot_access_super_admin_routes(): void
    {
        $moderator = $this->makeAdmin(AdminRole::Moderator);

        $this->actingAs($moderator, 'admin');

        $this->get('/admin')->assertOk();
        $this->get('/admin/admins')->assertForbidden();
        $this->get('/admin/audit-logs')->assertForbidden();
        $this->get('/admin/feature-flags')->assertForbidden();
        $this->put('/admin/settings', [])->assertForbidden();
    }

    public function test_admin_can_logout(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post('/admin/logout')
            ->assertRedirect('/admin/login');

        $this->assertGuest('admin');
    }
}
