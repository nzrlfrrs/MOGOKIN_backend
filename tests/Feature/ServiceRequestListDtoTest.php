<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceRequestListDtoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * Kartu riwayat pengendara membaca `service_items` dan `payment` dari daftar,
     * jadi `index()` wajib menyertakannya.
     */
    public function test_list_includes_service_items_and_payment()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/service-requests');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'active_status_log',
                        'service_items',
                        'payment',
                    ],
                ],
            ]);

        $data = $response->json('data');
        $this->assertNotEmpty($data);

        foreach ($data as $order) {
            $this->assertIsArray($order['service_items']);
            $this->assertArrayHasKey('payment', $order);
        }
    }

    /**
     * Nilai item servis dan status pembayaran harus terisi, bukan sekadar
     * kunci kosong; inilah yang selama ini hilang dari daftar.
     */
    public function test_list_carries_filled_service_items_and_payment_values()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/service-requests');

        $response->assertStatus(200);

        $orders = collect($response->json('data'));
        $lunas = $orders->firstWhere('service_code', 'MGN-20261019-0001');

        $this->assertNotNull($lunas);
        $this->assertNotEmpty($lunas['service_items']);
        $this->assertSame('Jasa Tambal Tubeless Press', $lunas['service_items'][0]['item_name']);
        $this->assertNotNull($lunas['payment']);
        $this->assertSame('paid', $lunas['payment']['payment_status']);
        $this->assertSame('qris', $lunas['payment']['payment_method']);
    }

    /**
     * Order yang belum punya baris `payments` harus tetap menyertakan kunci
     * `payment` bernilai null (bukan key hilang) agar `fromJson` Flutter aman.
     * DEMO-SRV-001 milik demo.user@mogokin.id dan belum punya baris payment.
     */
    public function test_list_includes_payment_key_even_when_no_payment_row()
    {
        $user = User::where('email', 'demo.user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/service-requests');

        $response->assertStatus(200);

        $orders = collect($response->json('data'));
        $belumBayar = $orders->firstWhere('service_code', 'DEMO-SRV-001');

        $this->assertNotNull($belumBayar);
        $this->assertArrayHasKey('payment', $belumBayar);
        $this->assertNull($belumBayar['payment']);
        $this->assertSame([], $belumBayar['service_items']);
    }
}
