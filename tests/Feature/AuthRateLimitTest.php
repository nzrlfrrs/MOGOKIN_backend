<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /**
     * Memastikan rate-limiter email tetap memicu HTTP 429 meski IP peminta berubah.
     */
    private function assertEmailRateLimitedAcrossIps(string $uri, array $payload, int $allowedAttempts): void
    {
        for ($i = 1; $i <= $allowedAttempts; $i++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->postJson($uri, $payload);

            $this->assertNotSame(
                429,
                $response->getStatusCode(),
                "Attempt {$i}/{$allowedAttempts} on {$uri} should not hit throttle yet."
            );
        }

        $blocked = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->postJson($uri, $payload);

        $blocked->assertStatus(429);
    }

    public function test_login_rate_limit_blocks_by_email_even_when_ip_rotates(): void
    {
        $this->assertEmailRateLimitedAcrossIps(
            '/api/login',
            [
                'email' => 'ratecheck-login@mogokin.id',
                'password' => 'wrong-pass',
            ],
            10
        );
    }

    public function test_otp_request_rate_limit_blocks_by_email_even_when_ip_rotates(): void
    {
        $this->assertEmailRateLimitedAcrossIps(
            '/api/otp/request',
            [
                'email' => 'ratecheck-otp-req@mogokin.id',
            ],
            4
        );
    }

    public function test_otp_verify_rate_limit_blocks_by_email_even_when_ip_rotates(): void
    {
        $this->assertEmailRateLimitedAcrossIps(
            '/api/otp/verify',
            [
                'email' => 'ratecheck-otp-verify@mogokin.id',
                'code' => '123456',
            ],
            8
        );
    }
}
