<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Ubah koordinat menjadi alamat yang mudah dibaca (reverse geocoding).
 * Memakai Nominatim/OpenStreetMap: tanpa API key, wajib User-Agent jelas
 * dan pemakaian wajar (maks. ~1 permintaan/detik).
 */
class ReverseGeocoder
{
    public function addressFor(float|string|null $latitude, float|string|null $longitude): ?string
    {
        if ($latitude === null || $longitude === null || $latitude === '' || $longitude === '') {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => config('app.name', 'SIM-LJI').' (internal attendance system)',
                'Accept-Language' => 'id',
            ])->timeout(5)->get('https://nominatim.openstreetmap.org/reverse', [
                'format' => 'jsonv2',
                'lat' => $latitude,
                'lon' => $longitude,
                'zoom' => 18,
                'addressdetails' => 0,
            ]);

            if (! $response->ok()) {
                return null;
            }

            $address = $response->json('display_name');

            return is_string($address) && $address !== '' ? Str::limit($address, 490) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}