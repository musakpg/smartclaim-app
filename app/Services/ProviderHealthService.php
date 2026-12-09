<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ProviderHealthService
{
    public static function record(string $provider, string $operation, string $status, ?int $latencyMs = null, bool $fallback = false): void
    {
        try {
            DB::table('provider_health_events')->insert([
                'provider' => $provider, 'operation' => $operation, 'status' => $status,
                'latency_ms' => $latencyMs, 'fallback_used' => $fallback,
                'is_demo' => auth()->check() ? (bool) (auth()->user()->is_demo ?? false) : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Telemetry must never break a claim submission.
        }
    }
}
