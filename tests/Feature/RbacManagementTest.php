<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class RbacManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_admin_can_create_user(): void
    {
        $admin = $this->user('admin@ebr.local');
        $role = Role::where('name', 'operator')->first();

        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'مستخدم جديد',
            'email' => 'new@ebr.local',
            'password' => 'password123',
            'role_id' => $role->id,
        ]);

        $response->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', ['email' => 'new@ebr.local', 'role_id' => $role->id]);
        $this->assertDatabaseHas('audit_trails', ['action' => 'create']);
    }

    public function test_admin_can_update_role_permissions(): void
    {
        $admin = $this->user('admin@ebr.local');
        $role = Role::where('name', 'operator')->first();

        $response = $this->actingAs($admin)->post(route('roles.permissions.update', $role), [
            'permissions' => ['batches.view'],
        ]);

        $response->assertRedirect();
        $this->assertSame(['batches.view'], $role->permissions()->pluck('name')->all());
    }

    public function test_admin_updating_user_without_new_password_keeps_login_working(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');

        $response = $this->actingAs($admin)->put(route('users.update', $operator), [
            'name' => 'مشغل محدّث',
            'email' => $operator->email,
            'role_id' => $operator->role_id,
            'password' => '',
        ]);

        $response->assertRedirect();
        $this->assertSame('مشغل محدّث', $operator->fresh()->name);
        $this->assertTrue(Auth::validate(['email' => $operator->email, 'password' => 'password']), 'كلمة المرور القديمة يجب أن تبقى صالحة');
    }

    public function test_operator_cannot_manage_users(): void
    {
        $operator = $this->user('operator@ebr.local');

        $response = $this->actingAs($operator)->get(route('users.index'));
        $response->assertForbidden();
    }

    public function test_roles_page_shows_all_roles_with_permissions(): void
    {
        $admin = $this->user('admin@ebr.local');

        $response = $this->actingAs($admin)->get(route('roles.index'));
        $response->assertOk();
        $response->assertSee('مدير النظام');
        $response->assertSee('المشغّل');
    }

    public function test_admin_can_toggle_user_active_state(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');

        $response = $this->actingAs($admin)->post(route('users.toggle', $operator));
        $response->assertRedirect();
        $this->assertFalse($operator->fresh()->is_active);
    }

    public function test_guest_cannot_access_reports(): void
    {
        $response = $this->get(route('reports.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_operator_without_reports_permission_gets_forbidden(): void
    {
        $operator = $this->user('operator@ebr.local');

        $response = $this->actingAs($operator)->get(route('reports.index'));
        $response->assertForbidden();
    }

    public function test_admin_can_view_reports_and_dashboard(): void
    {
        $admin = $this->user('admin@ebr.local');

        $response = $this->actingAs($admin)->get(route('reports.index'));
        $response->assertOk();
        $response->assertSee('التقارير');

        $response = $this->actingAs($admin)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('لوحة التحكم');
    }
}
