<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VehicleApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_user_can_get_list_of_their_vehicles()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/vehicles');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'user_id', 'name', 'plate', 'color', 'photo', 'is_primary'],
                ],
            ]);
    }

    public function test_user_can_create_vehicle_with_valid_plate_and_optional_photo()
    {
        Storage::fake('public');
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $photo = UploadedFile::fake()->create('vario.jpg', 100, 'image/jpeg');

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/vehicles', [
                'name' => 'Honda Vario 160',
                'plate' => 'AD 1234 ABC',
                'color' => 'Hitam Doff',
                'photo' => $photo,
                'is_primary' => false,
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Kendaraan berhasil ditambahkan.',
                'data' => [
                    'name' => 'Honda Vario 160',
                    'plate' => 'AD 1234 ABC',
                    'color' => 'Hitam Doff',
                ],
            ]);

        $this->assertDatabaseHas('vehicles', [
            'user_id' => $user->id,
            'plate' => 'AD 1234 ABC',
            'name' => 'Honda Vario 160',
        ]);
    }

    public function test_cannot_add_duplicate_vehicle_plate()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        // Ambil salah satu plat yang sudah ada dari seeder
        $existing = Vehicle::first();

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/vehicles', [
                'name' => 'Motor Duplikat',
                'plate' => $existing->plate,
                'color' => 'Merah',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['plate']);
    }

    public function test_plate_format_regex_validation()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        // Coba plat dengan format ngawur
        $invalidPlates = ['1234567', 'PLATNOMORPALSU', '@@@', 'B 12345678 CD'];

        foreach ($invalidPlates as $invalidPlate) {
            $response = $this->withHeader('Authorization', 'Bearer ' . $token)
                ->postJson('/api/vehicles', [
                    'name' => 'Motor Test Format',
                    'plate' => $invalidPlate,
                ]);

            $response->assertStatus(422)
                ->assertJsonValidationErrors(['plate']);
        }
    }

    public function test_problem_types_endpoint_includes_lainnya()
    {
        $response = $this->getJson('/api/problem-types');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $keys = collect($response->json('data'))->pluck('key')->all();
        $this->assertContains('lainnya', $keys);
        $this->assertContains('ban_bocor', $keys);
        $this->assertContains('aki_mati', $keys);
        $this->assertContains('mesin_mogok', $keys);
        $this->assertContains('overheat', $keys);
    }
}
