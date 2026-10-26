<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Review;
use App\Models\ServiceItem;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelRelationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_user_has_relations_to_vehicles_and_verifications()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $this->assertNotEmpty($user->vehicles);
        $this->assertInstanceOf(Vehicle::class, $user->vehicles->first());

        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $this->assertNotNull($mitra->latestVerification);
        $this->assertEquals('approved', $mitra->latestVerification->verification_status);
    }

    public function test_service_request_has_complete_relations()
    {
        $request = ServiceRequest::where('service_code', 'MGN-20261019-0001')->first();

        $this->assertNotNull($request->user);
        $this->assertNotNull($request->mitra);
        $this->assertNotNull($request->vehicle);
        $this->assertNotEmpty($request->serviceItems);
        $this->assertNotEmpty($request->statusLogs);
        $this->assertNotNull($request->activeStatusLog);
        $this->assertEquals('selesai', $request->activeStatusLog->status);
        $this->assertNotNull($request->payment);
        $this->assertEquals('paid', $request->payment->payment_status);
        $this->assertNotNull($request->review);
        $this->assertEquals(5, $request->review->rating);
    }

    public function test_service_status_logs_partial_unique_index_enforces_single_active_status()
    {
        $request = ServiceRequest::where('service_code', 'MGN-20261019-0001')->first();

        // Mencoba menambahkan status kedua yang juga is_active = true untuk service_request yang sama harus gagal
        $this->expectException(QueryException::class);

        ServiceStatusLog::create([
            'service_request_id' => $request->id,
            'status' => 'inspeksi',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Status aktif duplikat yang melanggar partial unique index',
        ]);
    }
}
