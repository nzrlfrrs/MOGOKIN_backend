<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAdministratorManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_admin_cannot_access_administrator_management(): void
    {
        $customer = User::where('role', 'user')->first();

        $response = $this->actingAs($customer, 'web')->get(route('admin.administrators.index'));

        $response->assertStatus(403);
    }

    public function test_admin_can_view_administrator_list(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.administrators.index'));

        $response->assertStatus(200);
        $response->assertSee('Manajemen Administrator', false);
        $response->assertSee($admin->name, false);
        $response->assertSee($admin->email, false);
    }

    public function test_admin_can_view_administrator_detail(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.administrators.show', $admin->id));

        $response->assertStatus(200);
        $response->assertSee('Profil Administrator', false);
        $response->assertSee($admin->name, false);
    }

    public function test_administrator_detail_returns_404_for_non_admin_users(): void
    {
        $admin = User::where('role', 'admin')->first();
        $regularUser = User::where('role', 'user')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.administrators.show', $regularUser->id));

        $response->assertStatus(404);
    }
}
