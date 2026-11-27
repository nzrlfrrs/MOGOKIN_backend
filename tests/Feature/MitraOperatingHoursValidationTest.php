<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MitraOperatingHoursValidationTest extends TestCase
{
    use RefreshDatabase;

    private function createMitra(): User
    {
        return User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'workshop_name' => 'Bengkel Jam Test',
        ]);
    }

    private function buildSchedule(array $overrides = []): array
    {
        $days = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];
        $schedule = [];
        foreach ($days as $day) {
            $schedule[$day] = [
                'is_open' => true,
                'open' => '08:00',
                'close' => '17:00',
            ];
        }

        return array_replace($schedule, $overrides);
    }

    public function test_operating_hours_rejects_close_equal_to_open(): void
    {
        Sanctum::actingAs($this->createMitra());

        $response = $this->putJson('/api/mitra/operating-hours', [
            'operational_hours' => $this->buildSchedule([
                'senin' => ['is_open' => true, 'open' => '08:00', 'close' => '08:00'],
            ]),
            'emergency_24h' => false,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['operational_hours.senin.close']);

        $this->assertSame(
            'Jam tutup hari senin harus lebih besar dari jam buka.',
            $response->json('errors')['operational_hours.senin.close'][0] ?? null
        );
    }

    public function test_operating_hours_rejects_close_earlier_than_open(): void
    {
        Sanctum::actingAs($this->createMitra());

        $response = $this->putJson('/api/mitra/operating-hours', [
            'operational_hours' => $this->buildSchedule([
                'rabu' => ['is_open' => true, 'open' => '18:00', 'close' => '08:00'],
            ]),
            'emergency_24h' => true,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['operational_hours.rabu.close']);
    }

    public function test_operating_hours_accepts_close_greater_than_open_and_ignores_closed_days(): void
    {
        Sanctum::actingAs($this->createMitra());

        $response = $this->putJson('/api/mitra/operating-hours', [
            'operational_hours' => $this->buildSchedule([
                'senin' => ['is_open' => true, 'open' => '08:00', 'close' => '21:30'],
                'minggu' => ['is_open' => false, 'open' => '18:00', 'close' => '08:00'],
            ]),
            'emergency_24h' => true,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.operational_hours.senin.open', '08:00')
            ->assertJsonPath('data.operational_hours.senin.close', '21:30')
            ->assertJsonPath('data.emergency_24h', true);
    }
}
