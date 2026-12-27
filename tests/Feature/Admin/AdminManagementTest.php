<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Auth\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminManagementTest extends TestCase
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

    public function test_only_super_admin_can_manage_admins(): void
    {
        $this->actingAs($this->moderator, 'admin');

        $this->get('/admin/admins')->assertForbidden();
        $this->post('/admin/admins', [
            'name' => 'X',
            'email' => 'x@example.com',
            'role' => 'moderator',
            'password' => 'password123',
        ])->assertForbidden();
        $this->patch('/admin/admins/'.$this->moderator->id, ['role' => 'super_admin'])->assertForbidden();
        $this->post('/admin/admins/'.$this->moderator->id.'/toggle')->assertForbidden();
        $this->put('/admin/admins/'.$this->moderator->id.'/role', ['role' => 'super_admin'])->assertForbidden();

        $this->assertSame(AdminRole::Moderator, $this->moderator->fresh()->role);
        $this->assertDatabaseMissing('admin_audit_logs', ['action' => 'admin.created']);
    }

    public function test_super_admin_can_list_create_patch_toggle_and_audit(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/admins')
            ->assertOk()
            ->assertSee('super@example.com')
            ->assertSee('mod@example.com');

        $this->post('/admin/admins', [
            'name' => 'New Moderator',
            'email' => 'new-mod@example.com',
            'role' => 'moderator',
            'password' => 'password123',
        ])->assertRedirect()->assertSessionHas('status');

        $created = Admin::query()->where('email', 'new-mod@example.com')->firstOrFail();
        $this->assertSame(AdminRole::Moderator, $created->role);
        $this->assertTrue($created->is_active);
        $this->assertTrue(Hash::check('password123', $created->password));
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $this->superAdmin->id,
            'action' => 'admin.created',
        ]);

        $this->patch('/admin/admins/'.$created->id, ['role' => 'super_admin'])
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertSame(AdminRole::SuperAdmin, $created->fresh()->role);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.role_changed']);

        $this->patch('/admin/admins/'.$created->id, ['is_active' => false])
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertFalse($created->fresh()->is_active);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.disabled']);

        $this->post('/admin/admins/'.$created->id.'/toggle')->assertRedirect();
        $this->assertTrue($created->fresh()->is_active);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.activated']);

        $this->put('/admin/admins/'.$created->id.'/role', ['role' => 'moderator'])->assertRedirect();
        $this->assertSame(AdminRole::Moderator, $created->fresh()->role);

        $log = AdminAuditLog::query()->where('action', 'admin.role_changed')->latest('id')->firstOrFail();
        $this->assertSame(['role' => 'super_admin'], $log->before);
        $this->assertSame(['role' => 'moderator'], $log->after);
    }

    public function test_super_admin_cannot_disable_or_demote_self(): void
    {
        $this->actingAs($this->superAdmin, 'admin');

        $this->post('/admin/admins/'.$this->superAdmin->id.'/toggle')
            ->assertSessionHasErrors('admin');
        $this->put('/admin/admins/'.$this->superAdmin->id.'/role', ['role' => 'moderator'])
            ->assertSessionHasErrors('role');
        $this->patch('/admin/admins/'.$this->superAdmin->id, ['is_active' => false])
            ->assertSessionHasErrors('admin');
        $this->patch('/admin/admins/'.$this->superAdmin->id, ['role' => 'moderator'])
            ->assertSessionHasErrors('role');

        $fresh = $this->superAdmin->fresh();
        $this->assertTrue($fresh->is_active);
        $this->assertSame(AdminRole::SuperAdmin, $fresh->role);
    }

    public function test_cannot_deactivate_the_only_active_super_admin_guard_is_enforced(): void
    {
        $this->actingAs($this->superAdmin, 'admin');

        $this->patch('/admin/admins/'.$this->superAdmin->id, ['is_active' => false])
            ->assertSessionHasErrors('admin');

        $this->assertSame(1, Admin::query()->where('role', AdminRole::SuperAdmin->value)->where('is_active', true)->count());
    }

    public function test_admin_store_and_patch_validation(): void
    {
        $this->actingAs($this->superAdmin, 'admin');

        $this->post('/admin/admins', [
            'name' => 'Dup',
            'email' => 'mod@example.com',
            'role' => 'moderator',
            'password' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->post('/admin/admins', [
            'name' => 'Bad Role',
            'email' => 'bad-role@example.com',
            'role' => 'owner',
            'password' => 'short',
        ])->assertSessionHasErrors(['role', 'password']);

        $this->patch('/admin/admins/'.$this->moderator->id, [])
            ->assertSessionHasErrors('admin');

        $this->patch('/admin/admins/'.$this->moderator->id, ['role' => 'owner'])
            ->assertSessionHasErrors('role');
    }
}
