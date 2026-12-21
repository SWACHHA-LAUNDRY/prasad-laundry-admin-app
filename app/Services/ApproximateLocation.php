<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class ApproximateLocation
{
    /**
     * @return array{latitude: float, longitude: float}|null
     */
    public function lookup(?string $addressLine, ?string $city, ?string $pinCode): ?array
    {
        $city = trim((string) $city);
        $parts = array_values(array_filter([
            trim((string) $addressLine),
            $city !== '' && strcasecmp($city, 'Local') !== 0 ? $city : null,
            trim((string) $pinCode),
            'India',
        ], fn ($part) => $part !== null && $part !== ''));

        if (count($parts) < 2) {
            return null;
        }

        try {
            $request = Http::timeout(5)
                ->withHeaders([
                    'User-Agent' => 'SwachhaLaundry phone pickup',
                    'Accept-Language' => 'en',
                ]);
            $caBundle = $this->caBundle();
            if ($caBundle) {
                $request = $request->withOptions(['verify' => $caBundle]);
            }

            $response = $request->get('https://nominatim.openstreetmap.org/search', [
                    'q' => implode(', ', $parts),
                    'format' => 'json',
                    'limit' => 1,
                    'countrycodes' => 'in',
                ]);
        } catch (\Throwable) {
            return null;
        }

        if (! $response->ok()) {
            return null;
        }

        $row = $response->json('0');
        if (! is_array($row) || ! isset($row['lat'], $row['lon'])) {
            return null;
        }

        return [
            'latitude' => round((float) $row['lat'], 7),
            'longitude' => round((float) $row['lon'], 7),
        ];
    }

    private function caBundle(): ?string
    {
        if (ini_get('curl.cainfo') || ini_get('openssl.cafile')) {
            return null;
        }

        foreach ([
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
            base_path('storage/certs/cacert.pem'),
        ] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
