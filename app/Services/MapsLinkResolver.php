<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Ambil titik (dan bila mungkin alamat) dari tautan peta.
 *
 * Hanya host peta yang dikenal yang boleh dipanggil (mencegah SSRF), tautan
 * pendek (maps.app.goo.gl) diikuti redirect-nya di server, dan tautan tempat
 * tanpa koordinat diselesaikan lewat pencarian Nominatim/OpenStreetMap.
 */
class MapsLinkResolver
{
    private const ALLOWED_HOSTS = [
        'google.com',
        'google.co.id',
        'goo.gl',
        'maps.app.goo.gl',
        'openstreetmap.org',
    ];

    /**
     * Hasil lengkap: koordinat dan alamat (bila tersedia tanpa reverse geocode).
     *
     * @return array{latitude: float, longitude: float, address: string|null}|null
     */
    public function resolve(?string $url): ?array
    {
        $url = $this->normalize($url);
        if ($url === null) {
            return null;
        }

        $found = $this->locate($url);
        if ($found !== null) {
            return $found;
        }

        // Tautan pendek tidak memuat titik/tempat: ikuti redirect dulu.
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (! $this->isShortHost($host)) {
            return null;
        }

        $finalUrl = $this->expand($url);
        if ($finalUrl === null) {
            return null;
        }

        // Validasi ulang host tujuan agar redirect tidak keluar dari host peta.
        $finalHost = strtolower((string) parse_url($finalUrl, PHP_URL_HOST));
        if (! $this->isAllowedHost($finalHost)) {
            return null;
        }

        return $this->locate($finalUrl);
    }

    /**
     * @return array{0: float, 1: float}|null [latitude, longitude]
     */
    public function coordinates(?string $url): ?array
    {
        $resolved = $this->resolve($url);

        return $resolved === null ? null : [$resolved['latitude'], $resolved['longitude']];
    }

    private function normalize(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if (! preg_match('/^https?:\/\//i', $url)) {
            $url = 'https://'.$url;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $this->isAllowedHost($host) ? $url : null;
    }

    /**
     * @return array{latitude: float, longitude: float, address: string|null}|null
     */
    private function locate(string $url): ?array
    {
        $coords = $this->extract($url);
        if ($coords !== null) {
            return ['latitude' => $coords[0], 'longitude' => $coords[1], 'address' => null];
        }

        $place = $this->placeQuery($url);

        return $place === null ? null : $this->searchPlace($place);
    }

    private function isShortHost(string $host): bool
    {
        return str_contains($host, 'goo.gl');
    }

    private function isAllowedHost(string $host): bool
    {
        foreach (self::ALLOWED_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    private function expand(string $url): ?string
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => config('app.name', 'SIM-LJI').' (maps link resolver)',
            ])->timeout(6)->withOptions([
                'allow_redirects' => ['max' => 5, 'strict' => false],
            ])->get($url);

            $effective = $response->effectiveUri();

            return $effective ? (string) $effective : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Nama tempat/alamat dari path /maps/place/<nama>/ bila tautan tidak
     * memuat koordinat sama sekali (umum pada hasil tombol "Bagikan").
     */
    private function placeQuery(string $url): ?string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (preg_match('#/maps/place/([^/]+)#', $path, $matches) !== 1) {
            return null;
        }

        $query = rawurldecode($matches[1]);
        $query = trim((string) preg_replace('/\s+/', ' ', str_replace('+', ' ', $query)));

        if (mb_strlen($query) < 3 || mb_strlen($query) > 180) {
            return null;
        }

        return $query;
    }

    /**
     * @return array{latitude: float, longitude: float, address: string|null}|null
     */
    private function searchPlace(string $query): ?array
    {
        $segments = array_values(array_filter(array_map('trim', explode(',', $query))));
        $name = $segments[0] ?? $query;
        $last = $segments === [] ? null : $segments[array_key_last($segments)];

        $candidates = [];
        if (count($segments) >= 2 && is_string($last) && mb_strlen($last) >= 2 && $last !== $name) {
            // "Nama Tempat, Kota/Kode Pos" lebih sering ditemukan Nominatim
            // daripada alamat lengkap hasil tombol Bagikan Google Maps.
            $candidates[] = $name.', '.$last;
        }
        $candidates[] = $query;
        $candidates[] = $name;

        $candidates = array_values(array_unique(array_filter(
            $candidates,
            fn (?string $value): bool => is_string($value) && mb_strlen($value) >= 3
        )));

        foreach ($candidates as $index => $candidate) {
            if ($index > 0) {
                // Kebijakan Nominatim: maksimal 1 permintaan per detik.
                usleep(1_100_000);
            }

            $found = $this->searchNominatim($candidate);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @return array{latitude: float, longitude: float, address: string|null}|null
     */
    private function searchNominatim(string $query): ?array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => config('app.name', 'SIM-LJI').' (maps link resolver)',
                'Accept-Language' => 'id',
            ])->timeout(6)->get('https://nominatim.openstreetmap.org/search', [
                'format' => 'jsonv2',
                'q' => $query,
                'limit' => 1,
                'addressdetails' => 0,
            ]);

            if (! $response->ok()) {
                return null;
            }

            $row = $response->json('0');
            if (! is_array($row) || ! isset($row['lat'], $row['lon'])) {
                return null;
            }

            $latitude = (float) $row['lat'];
            $longitude = (float) $row['lon'];
            if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                return null;
            }

            $address = is_string($row['display_name'] ?? null) && $row['display_name'] !== ''
                ? Str::limit($row['display_name'], 490)
                : null;

            return ['latitude' => $latitude, 'longitude' => $longitude, 'address' => $address];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function extract(string $url): ?array
    {
        $candidates = [
            '/!3d(-?\d{1,3}(?:\.\d+)?)!4d(-?\d{1,3}(?:\.\d+)?)/',
            '/[?&](?:q|query|ll|center|destination)=(-?\d{1,3}(?:\.\d+)?),\s*(-?\d{1,3}(?:\.\d+)?)/i',
            '/@(-?\d{1,3}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)/',
        ];

        foreach ($candidates as $pattern) {
            if (preg_match($pattern, urldecode($url), $matches) === 1) {
                $lat = (float) $matches[1];
                $lng = (float) $matches[2];

                if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                    return [$lat, $lng];
                }
            }
        }

        return null;
    }
}