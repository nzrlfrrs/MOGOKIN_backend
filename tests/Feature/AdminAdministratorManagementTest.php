<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Administrators/Index')
                ->where('totalAdmin', User::where('role', 'admin')->count())
                ->where('auth.user.email', $admin->email)
                ->has('admins.data', fn (Assert $data) => $data
                    ->first(fn (Assert $item) => $item
                        ->where('name', $admin->name)
                        ->where('email', $admin->email)
                        ->etc()
                    )
                )
            );
    }

    public function test_admin_can_search_administrators(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.administrators.index', [
            'search' => $admin->email,
        ]));

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Administrators/Index')
                ->where('filters.search', $admin->email)
                ->has('admins.data', 1)
            );
    }

    public function test_admin_can_view_administrator_detail(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.administrators.show', $admin->id));

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Administrators/Show')
                ->where('admin.id', $admin->id)
                ->where('admin.name', $admin->name)
                ->where('admin.email', $admin->email)
            );
    }

    public function test_administrator_detail_returns_404_for_non_admin_users(): void
    {
        $admin = User::where('role', 'admin')->first();
        $regularUser = User::where('role', 'user')->first();

        $response = $this->actingAs($admin, 'web')->get(route('admin.administrators.show', $regularUser->id));

        $response->assertStatus(404);
    }
}
