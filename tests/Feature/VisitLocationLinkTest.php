<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Lokasi kunjungan ditampilkan sebagai tautan peta, bukan koordinat mentah.
 */
class VisitLocationLinkTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $employee = Employee::create([
            'employee_code' => 'VIS-LINK-01',
            'name' => 'Marketing Peta',
            'employment_status' => 'Tetap',
        ]);

        return User::create([
            'name' => 'Marketing Peta',
            'email' => 'marketing-peta@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'staff',
            'employee_id' => $employee->id,
            'is_active' => true,
        ]);
    }

    private function payload(): array
    {
        return [
            'report_type' => 'kunjungan',
            'title' => 'Kunjungan Peta',
            'report_date' => '2026-12-01',
            'visited_name' => 'Pak Peta',
            'company_name' => 'PT Peta',
            'purpose' => 'Cek lokasi',
            'latitude' => '-5.1553300',
            'longitude' => '119.4417800',
            'location_accuracy_m' => 13,
            'location_source' => 'gps',
            'location_recorded_at' => '2026-12-01 10:30:00',
            'submit_action' => 'draft',
        ];
    }

    public function test_form_shows_map_link_field_instead_of_raw_coordinate_inputs(): void
    {
        $this->actingAs($this->staff())->get('/laporan-kunjungan/buat')
            ->assertOk()
            ->assertSee('Lokasi di Peta')
            ->assertSee('name="latitude"', false)
            ->assertDontSee('id="latitude"', false)
            ->assertDontSee('id="longitude"', false);
    }

    public function test_detail_shows_map_links_for_reviewer(): void
    {
        Storage::fake('local');

        $staff = $this->staff();
        $this->actingAs($staff)->post('/laporan-kunjungan', $this->payload())->assertRedirect();

        $report = \App\Models\ActivityReport::where('employee_id', $staff->employee_id)->firstOrFail();

        $this->actingAs($staff)->get('/laporan-kunjungan/'.$report->id)
            ->assertOk()
            ->assertSee('Buka lokasi di Google Maps')
            ->assertSee('OpenStreetMap')
            ->assertSee('Akurasi ±13 m')
            ->assertDontSee('-5.15533, 119.44178');
    }
    public function test_address_is_resolved_and_stored_when_missing(): void
    {
        Storage::fake('local');
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                'display_name' => 'Jl. Boulevard, Makassar, Sulawesi Selatan, Indonesia',
            ], 200),
        ]);

        $staff = $this->staff();
        $this->actingAs($staff)->post('/laporan-kunjungan', $this->payload())->assertRedirect();

        $this->assertDatabaseHas('activity_reports', [
            'employee_id' => $staff->employee_id,
            'location_address' => 'Jl. Boulevard, Makassar, Sulawesi Selatan, Indonesia',
        ]);

        $report = \App\Models\ActivityReport::where('employee_id', $staff->employee_id)->firstOrFail();

        $this->actingAs($staff)->get('/laporan-kunjungan/'.$report->id)
            ->assertOk()
            ->assertSee('Jl. Boulevard, Makassar, Sulawesi Selatan, Indonesia');
    }

    public function test_provided_address_is_kept_without_calling_geocoder(): void
    {
        Storage::fake('local');
        Http::fake();

        $staff = $this->staff();
        $payload = $this->payload();
        $payload['location_address'] = 'Alamat manual dari petugas';

        $this->actingAs($staff)->post('/laporan-kunjungan', $payload)->assertRedirect();

        $this->assertDatabaseHas('activity_reports', [
            'employee_id' => $staff->employee_id,
            'location_address' => 'Alamat manual dari petugas',
        ]);

        Http::assertNothingSent();
    }
    public function test_manual_maps_url_is_stored_and_used_in_detail(): void
    {
        Storage::fake('local');
        Http::fake();

        $staff = $this->staff();
        $payload = $this->payload();
        $payload['location_maps_url'] = 'https://maps.app.goo.gl/abc123';

        $this->actingAs($staff)->post('/laporan-kunjungan', $payload)->assertRedirect();

        $this->assertDatabaseHas('activity_reports', [
            'employee_id' => $staff->employee_id,
            'location_maps_url' => 'https://maps.app.goo.gl/abc123',
        ]);

        $report = \App\Models\ActivityReport::where('employee_id', $staff->employee_id)->firstOrFail();

        $this->actingAs($staff)->get('/laporan-kunjungan/'.$report->id)
            ->assertOk()
            ->assertSee('https://maps.app.goo.gl/abc123', false)
            ->assertSee('Buka lokasi di Google Maps');
    }

    public function test_invalid_maps_url_is_rejected(): void
    {
        Storage::fake('local');
        Http::fake();

        $staff = $this->staff();
        $payload = $this->payload();
        $payload['location_maps_url'] = 'bukan-url';

        $this->actingAs($staff)
            ->from('/laporan-kunjungan/buat')
            ->post('/laporan-kunjungan', $payload)
            ->assertSessionHasErrors('location_maps_url');
    }
    public function test_maps_link_supplies_coordinates_and_address(): void
    {
        Storage::fake('local');
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response(['display_name' => 'Jl. Dari Link Maps'], 200),
        ]);

        $staff = $this->staff();
        $payload = $this->payload();
        unset($payload['latitude'], $payload['longitude'], $payload['location_accuracy_m'], $payload['location_source']);
        $payload['location_maps_url'] = 'https://www.google.com/maps?q=-5.15533,119.44178';

        $this->actingAs($staff)->post('/laporan-kunjungan', $payload)->assertRedirect();

        $this->assertDatabaseHas('activity_reports', [
            'employee_id' => $staff->employee_id,
            'location_source' => 'link',
            'location_address' => 'Jl. Dari Link Maps',
        ]);

        $report = \App\Models\ActivityReport::where('employee_id', $staff->employee_id)->firstOrFail();
        $this->assertEqualsWithDelta(-5.15533, (float) $report->latitude, 0.00001);
        $this->assertEqualsWithDelta(119.44178, (float) $report->longitude, 0.00001);
    }
    public function test_recorded_time_is_converted_to_app_timezone(): void
    {
        Storage::fake('local');
        Http::fake();

        $staff = $this->staff();
        $payload = $this->payload();
        $payload['location_recorded_at'] = '2026-12-01T10:30:00Z';

        $this->actingAs($staff)->post('/laporan-kunjungan', $payload)->assertRedirect();

        $this->assertDatabaseHas('activity_reports', [
            'employee_id' => $staff->employee_id,
            'location_recorded_at' => '2026-12-01 18:30:00',
        ]);
    }
    public function test_resolve_endpoint_returns_coordinates_and_address(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response(['display_name' => 'Jl. Hasil Endpoint'], 200),
        ]);

        $this->actingAs($this->staff())
            ->postJson('/laporan-kunjungan/resolve-lokasi', [
                'url' => 'https://www.google.com/maps?q=-5.15533,119.44178',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('latitude', -5.15533)
            ->assertJsonPath('address', 'Jl. Hasil Endpoint');
    }

    public function test_resolve_endpoint_resolves_place_link_without_coordinates(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([
                ['lat' => '-5.1476650', 'lon' => '119.4327320', 'display_name' => 'Pelabuhan Makassar'],
            ], 200),
        ]);

        $this->actingAs($this->staff())
            ->postJson('/laporan-kunjungan/resolve-lokasi', [
                'url' => 'https://www.google.com/maps/place/Pelabuhan+Makassar/data=!4m2!3m1!1s0x0:0x0',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('latitude', -5.147665)
            ->assertJsonPath('address', 'Pelabuhan Makassar');
    }

    public function test_place_link_supplies_coordinates_and_address_on_save(): void
    {
        Storage::fake('local');
        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([
                ['lat' => '-5.1476650', 'lon' => '119.4327320', 'display_name' => 'Pelabuhan Makassar'],
            ], 200),
        ]);

        $staff = $this->staff();
        $payload = $this->payload();
        unset($payload['latitude'], $payload['longitude'], $payload['location_accuracy_m'], $payload['location_source']);
        $payload['location_maps_url'] = 'https://www.google.com/maps/place/Pelabuhan+Makassar/data=!4m2!3m1!1s0x0:0x0';

        $this->actingAs($staff)->post('/laporan-kunjungan', $payload)->assertRedirect();

        $report = \App\Models\ActivityReport::where('employee_id', $staff->employee_id)->firstOrFail();
        $this->assertEqualsWithDelta(-5.147665, (float) $report->latitude, 0.00001);
        $this->assertEqualsWithDelta(119.432732, (float) $report->longitude, 0.00001);
        $this->assertSame('Pelabuhan Makassar', $report->location_address);
        $this->assertSame('link', $report->location_source);
    }

    public function test_resolve_endpoint_rejects_unknown_host_without_requests(): void
    {
        Http::fake();

        $this->actingAs($this->staff())
            ->postJson('/laporan-kunjungan/resolve-lokasi', [
                'url' => 'https://evil.example.com/?q=-5.1,119.4',
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        Http::assertNothingSent();
    }

    public function test_resolve_endpoint_requires_authentication(): void
    {
        $this->postJson('/laporan-kunjungan/resolve-lokasi', [
            'url' => 'https://www.google.com/maps?q=-5.15533,119.44178',
        ])->assertUnauthorized();
    }
}