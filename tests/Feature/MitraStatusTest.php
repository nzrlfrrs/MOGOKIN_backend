<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MitraStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_mitra_can_update_online_status_and_coordinates()
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson('/api/mitra/status', [
                'is_online' => true,
                'latitude' => -6.993450,
                'longitude' => 110.421560,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Status siaga mitra berhasil diperbarui.',
                'data' => [
                    'id' => $mitra->id,
                    'is_online' => true,
                    'latitude' => -6.993450,
                    'longitude' => 110.421560,
                ],
            ]);

        $mitra->refresh();
        $this->assertTrue((bool) $mitra->is_online);
        $this->assertEquals(-6.993450, (float) $mitra->latitude);
        $this->assertEquals(110.421560, (float) $mitra->longitude);
    }

    public function test_mitra_can_toggle_offline_without_passing_coordinates()
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson('/api/mitra/status', [
                'is_online' => false,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'is_online' => false,
                ],
            ]);

        $mitra->refresh();
        $this->assertFalse((bool) $mitra->is_online);
    }

    public function test_non_mitra_cannot_update_mitra_status()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson('/api/mitra/status', [
                'is_online' => true,
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Hanya akun mitra yang dapat memperbarui status siaga.',
            ]);
    }

    public function test_coordinates_validation_rules()
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('test_token')->plainTextToken;

        // Latitude out of range
        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson('/api/mitra/status', [
                'latitude' => 120.0,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['latitude']);
    }
}
