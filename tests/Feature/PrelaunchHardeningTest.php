<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OperationalAlertService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class PrelaunchHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_register_rate_limit_blocks_ip_burst_with_json_429(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.1'])
                ->postJson('/api/register', [
                    'email' => "burst{$i}@example.com",
                ]);

            $this->assertNotSame(429, $response->getStatusCode(), "Register attempt {$i} should not hit throttle.");
        }

        $blocked = $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.1'])
            ->postJson('/api/register', [
                'email' => 'burst11@example.com',
            ]);

        $blocked->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJson([
                'success' => false,
            ])
            ->assertJsonStructure(['success', 'message', 'retry_after']);
    }

    public function test_forgot_and_reset_password_ip_rate_limits_block_rotating_emails(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $resp = $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.2'])
                ->postJson('/api/auth/forgot-password', [
                    'email' => "rotate-forgot-{$i}@example.com",
                ]);
            $this->assertNotSame(429, $resp->getStatusCode());
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.2'])
            ->postJson('/api/auth/forgot-password', [
                'email' => 'rotate-forgot-11@example.com',
            ])
            ->assertStatus(429)
            ->assertJson(['success' => false]);

        for ($i = 1; $i <= 15; $i++) {
            $resp = $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.3'])
                ->postJson('/api/auth/reset-password', [
                    'email' => "rotate-reset-{$i}@example.com",
                    'otp' => '000000',
                    'password' => 'passwordBaru123',
                    'password_confirmation' => 'passwordBaru123',
                ]);
            $this->assertNotSame(429, $resp->getStatusCode());
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.3'])
            ->postJson('/api/auth/reset-password', [
                'email' => 'rotate-reset-16@example.com',
                'otp' => '000000',
                'password' => 'passwordBaru123',
                'password_confirmation' => 'passwordBaru123',
            ])
            ->assertStatus(429)
            ->assertJson(['success' => false]);
    }

    public function test_global_api_rate_limit_protects_public_endpoints(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $resp = $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.4'])
                ->getJson('/api/pricing');
            $resp->assertStatus(200);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.4'])
            ->getJson('/api/pricing')
            ->assertStatus(429)
            ->assertJson(['success' => false])
            ->assertJsonStructure(['success', 'message', 'retry_after']);
    }

    public function test_upload_rate_limit_protects_upload_endpoints(): void
    {
        $this->seed(DatabaseSeeder::class);
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $token = $mitra->createToken('upload_limit_test')->plainTextToken;

        for ($i = 1; $i <= 20; $i++) {
            $resp = $this->withHeader('Authorization', 'Bearer ' . $token)
                ->postJson('/api/mitra/documents', []);
            $this->assertNotSame(429, $resp->getStatusCode());
        }

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/mitra/documents', [])
            ->assertStatus(429)
            ->assertJson(['success' => false]);
    }

    public function test_monitor_api_performance_adds_header_and_alerts_with_dedupe(): void
    {
        Http::fake([
            'https://alerts.example.test/*' => Http::response(['ok' => true], 200),
        ]);

        config([
            'services.mogokin_alerts.webhook_url' => 'https://alerts.example.test/hook',
            'services.mogokin_alerts.slow_request_ms' => 1,
            'services.mogokin_alerts.dedupe_seconds' => 60,
        ]);

        Route::middleware('api')->get('/api/_test-slow-probe', function () {
            usleep(3000);

            return response()->json(['success' => true]);
        });

        $first = $this->getJson('/api/_test-slow-probe');
        $first->assertStatus(200);
        $this->assertNotNull($first->headers->get('X-Response-Time-Ms'));
        $this->assertGreaterThanOrEqual(1.0, (float) $first->headers->get('X-Response-Time-Ms'));

        // Panggilan kedua dalam jendela dedupe tidak boleh mengirim webhook ganda
        $this->getJson('/api/_test-slow-probe')->assertStatus(200);

        Http::assertSentCount(1);
    }

    public function test_operational_alert_service_alerts_5xx_and_ignores_4xx(): void
    {
        Http::fake([
            'https://alerts.example.test/*' => Http::response(['ok' => true], 200),
        ]);

        config([
            'services.mogokin_alerts.webhook_url' => 'https://alerts.example.test/hook',
            'services.mogokin_alerts.dedupe_seconds' => 60,
        ]);

        $service = app(OperationalAlertService::class);

        $this->assertFalse($service->shouldAlertException(new NotFoundHttpException('Not found')));
        $this->assertFalse($service->shouldAlertException(new AuthenticationException('Unauthenticated')));
        $this->assertTrue($service->shouldAlertException(new \RuntimeException('Database connection lost')));

        $service->notifyServerException(new NotFoundHttpException('Ignored 404'));
        Http::assertNothingSent();

        $boom = new \RuntimeException('Unexpected failure');
        $service->notifyServerException($boom);
        $service->notifyServerException($boom);
        Http::assertSentCount(1);
    }

    public function test_hardening_static_invariants_csprng_and_nginx_upload_scope(): void
    {
        $authController = file_get_contents(app_path('Http/Controllers/Api/AuthController.php'));
        $this->assertIsString($authController);
        $this->assertStringNotContainsString('mt_rand(', $authController);
        $this->assertStringContainsString('random_int(100000, 999999)', $authController);

        $nginxConf = file_get_contents(base_path('docker/nginx.conf'));
        $this->assertIsString($nginxConf);
        $this->assertStringContainsString('client_max_body_size 25M;', $nginxConf);
        $this->assertStringContainsString('location = /admin/app-release', $nginxConf);
        $this->assertStringContainsString('client_max_body_size 105M;', $nginxConf);
        $this->assertStringContainsString('limit_req_zone $limit_client_ip zone=api_general:10m', $nginxConf);
        $this->assertStringContainsString('limit_req_zone $limit_client_ip zone=api_auth_strict:10m', $nginxConf);
        $this->assertStringContainsString('limit_req_status 429;', $nginxConf);
        $this->assertStringContainsString('location = /api/register', $nginxConf);
        $this->assertStringContainsString('location = /api {', $nginxConf);
        $this->assertStringContainsString('location ^~ /api/', $nginxConf);

        $phpFpmConf = file_get_contents(base_path('docker/php-fpm-www.conf'));
        $this->assertIsString($phpFpmConf);
        $this->assertStringContainsString('pm.max_children = 24', $phpFpmConf);
    }
}
