<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MileageDistanceService
{
    private const OFFLINE_ESTIMATE_LIMIT_KM = 20.0;

    /** Recompute the driving route server-side; allow only a small, clearly flagged offline estimate. */
    public function verify(string $origin, string $destination, float $submittedKm): array
    {
        $apiKey = config('services.google.maps_api_key');
        if ($apiKey) {
            $started = microtime(true);
            try {
                $response = Http::timeout(6)->get('https://maps.googleapis.com/maps/api/distancematrix/json', [
                    'origins' => $origin,
                    'destinations' => $destination,
                    'mode' => 'driving',
                    'units' => 'metric',
                    'key' => $apiKey,
                ]);

                $element = $response->json('rows.0.elements.0');
                if ($response->successful() && ($element['status'] ?? null) === 'OK' && isset($element['distance']['value'])) {
                    $verifiedKm = round(((float) $element['distance']['value']) / 1000, 2);
                    ProviderHealthService::record('google_maps', 'distance_matrix', 'success',
                        (int) round((microtime(true) - $started) * 1000), false);
                    $allowedDifference = max(1.0, $verifiedKm * 0.10);
                    if ($verifiedKm <= 0 || abs($submittedKm - $verifiedKm) > $allowedDifference) {
                        throw ValidationException::withMessages([
                            'mileage_km' => 'The submitted distance does not match the verified driving route. Please select both locations again and recalculate.',
                        ]);
                    }

                    return ['distance_km' => $verifiedKm, 'offline' => false];
                }
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (\Throwable $exception) {
                report($exception);
                ProviderHealthService::record('google_maps', 'distance_matrix', 'timeout',
                    (int) round((microtime(true) - $started) * 1000), true);
            }
        } else {
            ProviderHealthService::record('google_maps', 'distance_matrix', 'fallback', null, true);
        }

        if ($submittedKm <= 0 || $submittedKm > self::OFFLINE_ESTIMATE_LIMIT_KM) {
            throw ValidationException::withMessages([
                'mileage_km' => 'Route verification is temporarily unavailable. For safety, offline mileage estimates are limited to 20 km; please try again later for longer routes.',
            ]);
        }

        return ['distance_km' => round($submittedKm, 2), 'offline' => true];
    }
}
