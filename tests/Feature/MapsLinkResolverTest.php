<?php

namespace Tests\Feature;

use App\Services\MapsLinkResolver;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MapsLinkResolverTest extends TestCase
{
    public function test_extracts_coordinates_from_common_google_maps_urls(): void
    {
        $resolver = app(MapsLinkResolver::class);

        $this->assertSame([-5.15533, 119.44178], $this->round($resolver->coordinates('https://www.google.com/maps?q=-5.15533,119.44178')));
        $this->assertSame([-5.15533, 119.44178], $this->round($resolver->coordinates('https://www.google.com/maps/@-5.15533,119.44178,17z')));
        $this->assertSame([-5.15533, 119.44178], $this->round($resolver->coordinates('https://maps.google.com/?ll=-5.15533,119.44178')));
        $this->assertSame([-5.15533, 119.44178], $this->round($resolver->coordinates('https://www.google.com/maps/place/Office/@-5.2,119.5,17z/data=!3d-5.15533!4d119.44178')));
    }

    public function test_rejects_non_map_hosts_without_making_requests(): void
    {
        Http::fake();

        $resolver = app(MapsLinkResolver::class);

        $this->assertNull($resolver->coordinates('http://169.254.169.254/latest/meta-data'));
        $this->assertNull($resolver->coordinates('https://evil.example.com/?q=-5.1,119.4'));
        $this->assertNull($resolver->coordinates(''));

        Http::assertNothingSent();
    }

    public function test_short_link_without_coordinates_returns_null_when_expansion_fails(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 404),
        ]);

        $this->assertNull(app(MapsLinkResolver::class)->coordinates('https://maps.app.goo.gl/unknown'));
    }

    public function test_place_link_without_coordinates_is_resolved_via_place_search(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([
                [
                    'lat' => '-5.1476650',
                    'lon' => '119.4327320',
                    'display_name' => 'Pelabuhan Makassar, Sulawesi Selatan, Indonesia',
                ],
            ], 200),
        ]);

        $resolved = app(MapsLinkResolver::class)->resolve(
            'https://www.google.com/maps/place/Pelabuhan+Makassar/data=!4m2!3m1!1s0x2dbf1d5e5a4e9f27:0x1'
        );

        $this->assertNotNull($resolved);
        $this->assertSame(-5.147665, round($resolved['latitude'], 6));
        $this->assertSame(119.432732, round($resolved['longitude'], 6));
        $this->assertSame('Pelabuhan Makassar, Sulawesi Selatan, Indonesia', $resolved['address']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'nominatim.openstreetmap.org/search')
                && $request['q'] === 'Pelabuhan Makassar';
        });
    }

    public function test_place_link_without_search_result_returns_null(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([], 200),
        ]);

        $this->assertNull(app(MapsLinkResolver::class)->resolve(
            'https://www.google.com/maps/place/Tempat+Tidak+Ada/data=!4m2!3m1!1s0x0:0x0'
        ));
    }

    public function test_place_search_prefers_place_name_with_city(): void
    {
        Http::fake(function ($request) {
            if (! str_contains($request->url(), 'nominatim.openstreetmap.org/search')) {
                return Http::response('', 500);
            }

            if ($request['q'] === 'Kronborg Slot, 3000 Helsingør') {
                return Http::response([
                    ['lat' => '56.0392850', 'lon' => '12.6212512', 'display_name' => 'Kronborg Slot, Helsingør, Denmark'],
                ], 200);
            }

            return Http::response([], 200);
        });

        $resolved = app(MapsLinkResolver::class)->resolve(
            'https://www.google.com/maps/place/Kronborg+Slot,+Kronborg+1B,+3000+Helsing%C3%B8r/data=!4m2!3m1!1s0x4652310d8be4e5e3:0xc201c3cdc1f14036'
        );

        $this->assertNotNull($resolved);
        $this->assertSame(56.039285, round($resolved['latitude'], 6));
        $this->assertSame('Kronborg Slot, Helsingør, Denmark', $resolved['address']);
        Http::assertSentCount(1);
    }

    public function test_non_place_link_without_coordinates_does_not_search(): void
    {
        Http::fake();

        $this->assertNull(app(MapsLinkResolver::class)->resolve('https://www.google.com/maps/search/?api=1'));

        Http::assertNothingSent();
    }

    /**
     * @param  array{0: float, 1: float}|null  $coords
     * @return array{0: float, 1: float}|null
     */
    private function round(?array $coords): ?array
    {
        return $coords === null ? null : [round($coords[0], 5), round($coords[1], 5)];
    }
}