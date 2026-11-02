<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MitraPublicListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_public_list_returns_verified_mitras_without_auth()
    {
        $response = $this->getJson('/api/mitra');

        $response
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        //Seeder membuat minimal satu mitra terverifikasi yang punya koordinat.
        $this->assertGreaterThan(0, User::where('role', 'mitra')->count());

        $data = $response->json('data');
        $this->assertNotEmpty($data);

        foreach ($data as $item) {
            $this->assertArrayHasKey('workshop_name', $item);
            $this->assertArrayHasKey('latitude', $item);
            $this->assertArrayHasKey('longitude', $item);
            $this->assertSame('approved', $item['verification_status']);
        }
    }

    public function test_public_list_respects_limit_parameter()
    {
        $response = $this->getJson('/api/mitra?limit=1');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }
}
