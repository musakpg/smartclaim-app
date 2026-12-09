<?php

namespace Tests\Feature;

use App\Services\MileageDistanceService;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MileageDistanceServiceTest extends TestCase
{
    public function test_online_distance_is_recomputed_and_material_tampering_is_rejected(): void
    {
        config(['services.google.maps_api_key' => 'test-key']);
        Http::fake(['maps.googleapis.com/*' => Http::response([
            'rows' => [['elements' => [['status' => 'OK', 'distance' => ['value' => 12000]]]]],
        ])]);

        $result = app(MileageDistanceService::class)->verify('Office', 'Client site', 12.5);
        $this->assertSame(12.0, $result['distance_km']);
        $this->assertFalse($result['offline']);

        $this->expectException(ValidationException::class);
        app(MileageDistanceService::class)->verify('Office', 'Client site', 80.0);
    }

    public function test_offline_estimate_is_capped_and_marked_for_review(): void
    {
        config(['services.google.maps_api_key' => null]);

        $result = app(MileageDistanceService::class)->verify('Office', 'Nearby site', 15.0);
        $this->assertSame(15.0, $result['distance_km']);
        $this->assertTrue($result['offline']);

        $this->expectException(ValidationException::class);
        app(MileageDistanceService::class)->verify('Office', 'Far site', 25.0);
    }
}
