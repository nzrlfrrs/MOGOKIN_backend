<?php

namespace Tests\Feature\Api;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MultiPhotoInspectionTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    private function fakePng(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode(self::TINY_PNG_BASE64)
        );
    }

    private function createInspectionOrder(): array
    {
        $user = User::create([
            'name' => 'Pengendara MultiFoto',
            'email' => 'user.multifoto@mogokin.id',
            'phone' => '081240001111',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'is_active' => true,
        ]);

        $mitra = User::create([
            'name' => 'Montir MultiFoto',
            'email' => 'mitra.multifoto@mogokin.id',
            'phone' => '081240002222',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'workshop_name' => 'Bengkel MultiFoto',
            'is_active' => true,
            'is_online' => true,
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $user->id,
            'name' => 'Honda PCX',
            'plate' => 'H 7788 ZZ',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261204-0901',
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'mesin_mogok',
            'problem_description' => 'Mesin mati total',
            'pickup_address' => 'Jl. Majapahit No. 12, Semarang',
            'pickup_latitude' => -6.9900,
            'pickup_longitude' => 110.4300,
            'call_fee' => 10000,
            'service_fee' => 0,
            'total_amount' => 10000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'inspeksi',
            'is_active' => true,
            'status_at' => now(),
        ]);

        return [$user, $mitra, $order];
    }

    public function test_mitra_can_upload_4_inspection_photos_and_order_detail_returns_all(): void
    {
        Storage::fake('public');
        [$user, $mitra, $order] = $this->createInspectionOrder();

        $response = $this->actingAs($mitra, 'sanctum')
            ->post("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Busi basah dan koil lemah.',
                'call_fee' => 10000,
                'service_items' => [
                    ['item_name' => 'Ganti Busi', 'item_price' => 35000, 'quantity' => 1],
                ],
                'inspection_photos' => [
                    $this->fakePng('foto1.png'),
                    $this->fakePng('foto2.png'),
                    $this->fakePng('foto3.png'),
                    $this->fakePng('foto4.png'),
                ],
            ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(4, 'data.inspection_photos')
            ->assertJsonCount(4, 'data.inspection_photo_urls');

        $photos = $response->json('data.inspection_photos');
        $this->assertSame($photos[0], $response->json('data.inspection_photo'));

        foreach ($photos as $path) {
            Storage::disk('public')->assertExists($path);
        }

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/service-requests/{$order->id}")
            ->assertOk()
            ->assertJsonCount(4, 'data.inspection_photos')
            ->assertJsonCount(4, 'data.inspection_photo_urls')
            ->assertJsonPath('data.inspection_photo', $photos[0]);
    }

    public function test_mitra_cannot_upload_more_than_4_inspection_photos(): void
    {
        Storage::fake('public');
        [, $mitra, $order] = $this->createInspectionOrder();

        $this->actingAs($mitra, 'sanctum')
            ->post("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Terlalu banyak foto.',
                'call_fee' => 10000,
                'service_items' => [
                    ['item_name' => 'Cek Mesin', 'item_price' => 25000, 'quantity' => 1],
                ],
                'inspection_photos' => [
                    $this->fakePng('f1.png'),
                    $this->fakePng('f2.png'),
                    $this->fakePng('f3.png'),
                    $this->fakePng('f4.png'),
                    $this->fakePng('f5.png'),
                ],
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['inspection_photos']);
    }

    public function test_legacy_single_inspection_photo_fallback_populates_inspection_photos(): void
    {
        Storage::fake('public');
        [$user, $mitra, $order] = $this->createInspectionOrder();

        $response = $this->actingAs($mitra, 'sanctum')
            ->post("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Sekring putus.',
                'call_fee' => 10000,
                'service_items' => [
                    ['item_name' => 'Ganti Sekring', 'item_price' => 15000, 'quantity' => 1],
                ],
                'inspection_photo' => $this->fakePng('single.png'),
            ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.inspection_photos')
            ->assertJsonCount(1, 'data.inspection_photo_urls');

        $singlePath = $response->json('data.inspection_photo');
        $this->assertSame($singlePath, $response->json('data.inspection_photos.0'));
        Storage::disk('public')->assertExists($singlePath);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/service-requests/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.inspection_photos.0', $singlePath);
    }
}
