<?php

namespace Tests\Feature;

use App\Jobs\OptimizeUploadedImageJob;
use App\Jobs\SendFcmPushJob;
use App\Jobs\SendOperationalAlertJob;
use App\Jobs\SendOtpMailJob;
use App\Models\User;
use App\Services\FcmService;
use App\Services\ImageOptimizerService;
use App\Services\OperationalAlertService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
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

        $supervisordConf = file_get_contents(base_path('docker/supervisord.conf'));
        $this->assertIsString($supervisordConf);
        $this->assertStringContainsString('[program:queue-worker]', $supervisordConf);
        $this->assertStringContainsString('su-exec www-data php /var/www/html/artisan queue:work', $supervisordConf);

        $dockerfile = file_get_contents(base_path('Dockerfile'));
        $this->assertIsString($dockerfile);
        $this->assertStringContainsString('redis', $dockerfile);

        $composeFile = file_get_contents(base_path('docker-compose.yml'));
        $this->assertIsString($composeFile);
        $this->assertStringContainsString('redis:7-alpine', $composeFile);
        $this->assertStringContainsString('REDIS_HOST:', $composeFile);
    }

    public function test_operational_alert_formats_discord_embed_and_telegram_html(): void
    {
        $service = app(OperationalAlertService::class);

        $discord = $service->buildWebhookRequest(
            'https://discord.com/api/webhooks/123456/secret-token',
            '[MOGOKIN ALERT] 5xx RuntimeException',
            ['event' => 'server_exception', 'path' => '/api/service-requests', 'status' => 500]
        );
        $this->assertNull($discord['error']);
        $this->assertSame(0xDC2626, $discord['payload']['embeds'][0]['color']);
        $this->assertSame('[MOGOKIN ALERT] 5xx RuntimeException', $discord['payload']['content']);
        $this->assertNotEmpty($discord['payload']['embeds'][0]['fields']);

        $telegram = $service->buildWebhookRequest(
            'https://api.telegram.org/bot12345:AASECRET/sendMessage?chat_id=-100998877',
            '[MOGOKIN ALERT] Slow API <GET> & /api/pricing',
            ['event' => 'slow_request', 'duration_ms' => 1820.5]
        );
        $this->assertNull($telegram['error']);
        $this->assertSame('https://api.telegram.org/bot12345:AASECRET/sendMessage', $telegram['url']);
        $this->assertSame('-100998877', $telegram['payload']['chat_id']);
        $this->assertSame('HTML', $telegram['payload']['parse_mode']);
        $this->assertStringContainsString('&lt;GET&gt; &amp; /api/pricing', $telegram['payload']['text']);
    }

    public function test_mogokin_test_alert_command_and_async_webhook_dispatch(): void
    {
        Http::fake([
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
        ]);

        config([
            'services.mogokin_alerts.webhook_url' => 'https://discord.com/api/webhooks/999/test-secret',
            'services.mogokin_alerts.dedupe_seconds' => 60,
        ]);

        $exitCode = Artisan::call('mogokin:test-alert', ['--message' => 'Uji koneksi UAS']);
        $this->assertSame(0, $exitCode);
        Http::assertSentCount(1);

        Queue::fake();
        config(['queue.default' => 'database']);

        app(OperationalAlertService::class)->notifyServerException(new \RuntimeException('Async alert test'));
        Queue::assertPushed(SendOperationalAlertJob::class, 1);
    }

    public function test_fcm_and_otp_mail_dispatch_asynchronously_when_queue_is_enabled(): void
    {
        $this->seed(DatabaseSeeder::class);
        Queue::fake();
        config([
            'queue.default' => 'database',
            'services.fcm.async' => true,
            'services.fcm.credentials' => '{"project_id":"demo-mogokin"}',
        ]);

        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $user->forceFill(['fcm_token' => 'fake_device_token_123'])->save();

        $sent = app(FcmService::class)->sendToUser($user, 'Judul Uji', 'Isi Uji', ['type' => 'chat_message']);
        $this->assertTrue($sent);
        Queue::assertPushed(SendFcmPushJob::class, fn (SendFcmPushJob $job) => $job->userId === $user->id && $job->dataOnly === false);

        $this->postJson('/api/otp/request', ['email' => 'user@mogokin.id'])->assertStatus(200);
        Queue::assertPushed(SendOtpMailJob::class, fn (SendOtpMailJob $job) => $job->userEmail === 'user@mogokin.id' && $job->purpose === 'login');

        $this->postJson('/api/auth/forgot-password', ['email' => 'mitra@mogokin.id'])->assertStatus(200);
        Queue::assertPushed(SendOtpMailJob::class, fn (SendOtpMailJob $job) => $job->userEmail === 'mitra@mogokin.id' && $job->purpose === 'password_reset');
    }

    public function test_server_side_image_optimizer_downscales_oversized_jpeg(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi GD tidak tersedia di environment test.');
        }

        Storage::fake('public');
        $relativePath = 'inspection_photos/test_oversized.jpg';
        $absolutePath = Storage::disk('public')->path($relativePath);
        @mkdir(dirname($absolutePath), 0777, true);

        $img = imagecreatetruecolor(1700, 850);
        $this->assertInstanceOf(\GdImage::class, $img);
        $bg = imagecolorallocate($img, 20, 45, 90);
        imagefilledrectangle($img, 0, 0, 1700, 850, $bg);
        $accent = imagecolorallocate($img, 229, 57, 53);
        imagefilledellipse($img, 850, 425, 600, 400, $accent);
        imagejpeg($img, $absolutePath, 100);
        imagedestroy($img);
        unset($img);

        $job = new OptimizeUploadedImageJob('public', $relativePath);
        $job->handle(app(ImageOptimizerService::class));

        $afterInfo = getimagesize($absolutePath);
        $this->assertIsArray($afterInfo);
        $this->assertSame(1600, $afterInfo[0]);
        $this->assertSame(800, $afterInfo[1]);
    }
}
