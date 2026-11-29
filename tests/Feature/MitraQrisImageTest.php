<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MitraQrisImageTest extends TestCase
{
    use RefreshDatabase;

    private function fakePng(string $name = 'qris.png'): UploadedFile
    {
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );

        return UploadedFile::fake()->createWithContent($name, $pngBytes);
    }

    private function createMitra(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'mitra',
            'is_active' => true,
            'workshop_name' => 'Bengkel QRIS Jaya',
            'workshop_address' => 'Jl. Pemuda No. 1, Semarang',
            'password' => Hash::make('password123'),
        ], $overrides));
    }

    public function test_mitra_can_upload_qris_and_it_is_exposed_in_profile_login_and_service_requests(): void
    {
        Storage::fake('public');

        $mitra = $this->createMitra();
        $rider = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);
        $vehicle = Vehicle::create([
            'user_id' => $rider->id,
            'name' => 'Honda Vario 160',
            'plate' => 'H 4821 TGH',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);
        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261128-0001',
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor',
            'pickup_address' => 'Jl. Pandanaran',
            'pickup_latitude' => -6.9900,
            'pickup_longitude' => 110.4200,
            'call_fee' => 10000,
            'service_fee' => 20000,
            'total_amount' => 30000,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Menunggu pembayaran',
        ]);

        Sanctum::actingAs($mitra);

        $upload = $this->post('/api/mitra/qris', [
            'qris_image' => $this->fakePng('qris_bengkel.png'),
        ], ['Accept' => 'application/json']);

        $upload->assertStatus(200)
            ->assertJsonPath('success', true);

        $storedPath = $upload->json('data.qris_image');
        $this->assertIsString($storedPath);
        $this->assertStringStartsWith('mitra_qris/', $storedPath);
        Storage::disk('public')->assertExists($storedPath);
        $this->assertSame($storedPath, $mitra->fresh()->qris_image);

        // Ekspos pada GET /api/profile
        $this->getJson('/api/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.qris_image', $storedPath);

        // Ekspos pada POST /api/login
        $this->postJson('/api/login', [
            'email' => $mitra->email,
            'password' => 'password123',
        ])->assertStatus(200)
            ->assertJsonPath('data.user.qris_image', $storedPath);

        // Ekspos pada GET /api/service-requests (index) & GET /api/service-requests/{id} (show)
        Sanctum::actingAs($rider);

        $this->getJson('/api/service-requests')
            ->assertStatus(200)
            ->assertJsonPath('data.0.mitra.qris_image', $storedPath);

        $this->getJson("/api/service-requests/{$order->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.mitra.qris_image', $storedPath);
    }

    public function test_replacing_qris_deletes_old_managed_file_and_keeps_unmanaged_files_safe(): void
    {
        Storage::fake('public');

        $mitra = $this->createMitra();
        Sanctum::actingAs($mitra);

        $first = $this->post('/api/mitra/qris', [
            'qris_image' => $this->fakePng('qris_1.png'),
        ], ['Accept' => 'application/json'])->assertStatus(200);

        $firstPath = $first->json('data.qris_image');
        Storage::disk('public')->assertExists($firstPath);

        $second = $this->post('/api/mitra/qris', [
            'qris_image' => $this->fakePng('qris_2.png'),
        ], ['Accept' => 'application/json'])->assertStatus(200);

        $secondPath = $second->json('data.qris_image');
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        // Pastikan path di luar prefix `mitra_qris/` atau mengandung `..` tidak pernah ikut terhapus.
        Storage::disk('public')->put('profiles/protected_avatar.png', 'protected');
        $mitra->update(['qris_image' => 'profiles/protected_avatar.png']);

        $this->post('/api/mitra/qris', [
            'qris_image' => $this->fakePng('qris_3.png'),
        ], ['Accept' => 'application/json'])->assertStatus(200);

        Storage::disk('public')->assertExists('profiles/protected_avatar.png');

        $mitra->update(['qris_image' => 'mitra_qris/../profiles/protected_avatar.png']);
        $this->deleteJson('/api/mitra/qris')->assertStatus(200);
        Storage::disk('public')->assertExists('profiles/protected_avatar.png');
    }

    public function test_mitra_can_delete_qris_image(): void
    {
        Storage::fake('public');

        $mitra = $this->createMitra();
        Sanctum::actingAs($mitra);

        $upload = $this->post('/api/mitra/qris', [
            'qris_image' => $this->fakePng('qris_del.png'),
        ], ['Accept' => 'application/json'])->assertStatus(200);

        $storedPath = $upload->json('data.qris_image');
        Storage::disk('public')->assertExists($storedPath);

        $delete = $this->deleteJson('/api/mitra/qris');
        $delete->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.qris_image', null);

        $this->assertNull($mitra->fresh()->qris_image);
        Storage::disk('public')->assertMissing($storedPath);

        // Idempoten saat dihapus ulang ketika sudah kosong.
        $this->deleteJson('/api/mitra/qris')
            ->assertStatus(200)
            ->assertJsonPath('data.qris_image', null);
    }

    public function test_qris_upload_validates_required_image_and_size(): void
    {
        Storage::fake('public');

        $mitra = $this->createMitra();
        Sanctum::actingAs($mitra);

        $this->postJson('/api/mitra/qris', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['qris_image']);

        $this->post('/api/mitra/qris', [
            'qris_image' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['qris_image']);

        $this->post('/api/mitra/qris', [
            'qris_image' => UploadedFile::fake()->create('huge_qris.jpg', 6000, 'image/jpeg'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['qris_image']);
    }

    public function test_non_mitra_cannot_upload_or_delete_qris(): void
    {
        Storage::fake('public');

        $rider = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);
        Sanctum::actingAs($rider);

        $this->post('/api/mitra/qris', [
            'qris_image' => $this->fakePng('qris.png'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(403)
            ->assertJsonPath('success', false);

        $this->deleteJson('/api/mitra/qris')
            ->assertStatus(403)
            ->assertJsonPath('success', false);
    }
}
