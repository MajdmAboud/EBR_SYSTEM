<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_login_success_and_logout(): void
    {
        $response = $this->post(route('login'), ['email' => 'admin@ebr.local', 'password' => 'password']);
        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_fails_with_wrong_credentials(): void
    {
        $this->post(route('login'), ['email' => 'admin@ebr.local', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_guest_is_redirected_from_dashboard(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_operator_cannot_access_user_management(): void
    {
        $operator = User::where('email', 'operator@ebr.local')->firstOrFail();
        $this->actingAs($operator)->get(route('users.index'))->assertForbidden();
    }

    public function test_admin_can_access_user_management(): void
    {
        $admin = User::where('email', 'admin@ebr.local')->firstOrFail();
        $this->actingAs($admin)->get(route('users.index'))->assertOk();
    }

    public function test_qa_cannot_access_products_management_but_can_view(): void
    {
        $qa = User::where('email', 'qa@ebr.local')->firstOrFail();
        $this->actingAs($qa)->get(route('products.index'))->assertOk();
        $this->actingAs($qa)->get(route('products.create'))->assertForbidden();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $admin = User::where('email', 'admin@ebr.local')->firstOrFail();
        $admin->update(['is_active' => false]);

        $this->post(route('login'), ['email' => 'admin@ebr.local', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
