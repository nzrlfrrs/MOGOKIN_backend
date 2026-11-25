<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityAuditFixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        RateLimiter::clear('forgot_password_rate:admin@mogokin.id');
        RateLimiter::clear('forgot_password_rate:user@mogokin.id');
        RateLimiter::clear('reset_password_attempts:admin@mogokin.id');
        RateLimiter::clear('reset_password_attempts:user@mogokin.id');
    }

    public function test_verification_document_svg_fallback_escapes_xml_special_characters(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $verification = Verification::firstOrFail();

        $verification->update([
            'id_card_photo' => 'verifications/<script>alert(1)</script>&demo.jpg',
        ]);

        $response = $this->actingAs($admin, 'web')
            ->get("/admin/bengkel/{$verification->id}/document/id_card");

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'image/svg+xml');
        $content = $response->getContent();

        $this->assertStringNotContainsString('<script>', $content);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;&amp;demo.jpg', $content);
        $this->assertNotFalse(@simplexml_load_string($content));
    }

    public function test_vehicle_store_and_update_reject_non_image_file_uploads(): void
    {
        Storage::fake('public');
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $token = $user->createToken('test_token')->plainTextToken;

        $maliciousHtml = UploadedFile::fake()->create('payload.html', 10, 'text/html');
        $maliciousSvg = UploadedFile::fake()->create('payload.svg', 10, 'image/svg+xml');

        $storeHtml = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->post('/api/vehicles', [
                'name' => 'Honda Beat',
                'plate' => 'H 7777 XY',
                'photo' => $maliciousHtml,
            ], ['Accept' => 'application/json']);

        $storeHtml->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        $storeSvg = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->post('/api/vehicles', [
                'name' => 'Honda Beat',
                'plate' => 'H 7778 XY',
                'photo' => $maliciousSvg,
            ], ['Accept' => 'application/json']);

        $storeSvg->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        $vehicle = Vehicle::where('user_id', $user->id)->firstOrFail();
        $updateHtml = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->post("/api/vehicles/{$vehicle->id}", [
                '_method' => 'PUT',
                'photo' => $maliciousHtml,
            ], ['Accept' => 'application/json']);

        $updateHtml->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);
    }

    public function test_forgot_and_reset_password_block_admin_accounts(): void
    {
        Mail::fake();
        $admin = User::where('role', 'admin')->firstOrFail();

        $forgotResponse = $this->postJson('/api/auth/forgot-password', [
            'email' => $admin->email,
        ]);

        $forgotResponse->assertStatus(200);
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $admin->email,
        ]);
        Mail::assertNothingSent();

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $admin->email],
            [
                'token' => '123456',
                'purpose' => 'reset_password',
                'created_at' => now(),
            ]
        );

        $resetResponse = $this->postJson('/api/auth/reset-password', [
            'email' => $admin->email,
            'otp' => '123456',
            'password' => 'adminBaru123',
            'password_confirmation' => 'adminBaru123',
        ]);

        $resetResponse->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_reset_password_invalidates_otp_and_rate_limits_after_5_failed_attempts(): void
    {
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'user@mogokin.id'],
            [
                'token' => '654321',
                'purpose' => 'reset_password',
                'created_at' => now(),
            ]
        );

        for ($i = 1; $i <= 5; $i++) {
            $resp = $this->postJson('/api/auth/reset-password', [
                'email' => 'user@mogokin.id',
                'otp' => '00000' . $i,
                'password' => 'passwordBaru123',
                'password_confirmation' => 'passwordBaru123',
            ]);
            $resp->assertStatus(422);
        }

        // Token sudah dihanguskan setelah 5x salah
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => 'user@mogokin.id',
            'purpose' => 'reset_password',
        ]);

        // Percobaan ke-6 langsung ditolak 429 walau memakai OTP asli
        $blocked = $this->postJson('/api/auth/reset-password', [
            'email' => 'user@mogokin.id',
            'otp' => '654321',
            'password' => 'passwordBaru123',
            'password_confirmation' => 'passwordBaru123',
        ]);

        $blocked->assertStatus(429)
            ->assertJsonValidationErrors(['otp']);
    }

    public function test_leaflet_popups_do_not_use_raw_template_interpolation(): void
    {
        $ordersShow = file_get_contents(resource_path('js/pages/Admin/Orders/Show.vue'));
        $overview = file_get_contents(resource_path('js/pages/Admin/Overview.vue'));

        $this->assertStringNotContainsString('.bindPopup(`', $ordersShow);
        $this->assertStringContainsString('createTextNode(props.order.pickup_address', $ordersShow);

        $this->assertStringNotContainsString('${m.workshop_name', $overview);
        $this->assertStringNotContainsString('${m.name', $overview);
        $this->assertStringContainsString('buildMontirPopup', $overview);
    }
}
