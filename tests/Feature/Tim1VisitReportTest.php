<?php

namespace Tests\Feature;

use App\Models\ActivityPhoto;
use App\Models\ActivityReport;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Tim1VisitReportTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role, ?int $employeeId = null, string $name = ''): User
    {
        return User::create([
            'name' => $name ?: ucfirst($role).' User',
            'email' => $role.'-'.uniqid().'@visit.example.test',
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'employee_id' => $employeeId,
            'is_active' => true,
        ]);
    }

    public function test_staff_and_admin_without_employee_can_create_visit_report_with_photos_and_gps(): void
    {
        Storage::fake('local');

        $emp = Employee::create([
            'employee_code' => 'VIS-001',
            'name' => 'Marketing Lapangan',
            'employment_status' => 'Tetap',
        ]);
        $staff = $this->createUser('staff', $emp->id, 'Marketing Lapangan');
        $otherStaff = $this->createUser('staff', null, 'Staff Lain');
        $hrAdminWithoutEmployee = $this->createUser('hr', null, 'Admin Tanpa Employee');
        $director = $this->createUser('director', null, 'Direktur Pemeriksa');

        // 1. Karyawan membuat laporan kunjungan dengan 2 foto & koordinat GPS
        $file1 = UploadedFile::fake()->image('kunjungan-1.jpg', 640, 480);
        $file2 = UploadedFile::fake()->image('kunjungan-2.png', 640, 480);

        $response = $this->actingAs($staff)->post(route('tim1.visits.store'), [
            'report_type' => 'kunjungan',
            'title' => 'Presentasi Proposal',
            'report_date' => '2026-12-01',
            'visit_time' => '10:30',
            'visited_name' => 'Pak Hendra',
            'company_name' => 'PT Maju Bersama',
            'phone' => '081234567899',
            'purpose' => 'Presentasi sistem manajemen',
            'discussion' => 'Membahas integrasi modul HR dan absensi',
            'result' => 'Klien tertarik lanjut ke tahap penawaran',
            'follow_up' => 'Kirim penawaran resmi 3 Desember',
            'notes' => 'Pertemuan berjalan lancar',
            'latitude' => '-5.1476650',
            'longitude' => '119.4327320',
            'location_accuracy_m' => 12,
            'location_source' => 'gps',
            'photos' => [$file1, $file2],
            'submit_action' => 'submit',
        ]);

        $report = ActivityReport::where('user_id', $staff->id)->firstOrFail();
        $response->assertRedirect(route('tim1.visits.show', $report));

        $this->assertSame('Pak Hendra', $report->visited_name);
        $this->assertSame('PT Maju Bersama', $report->company_name);
        $this->assertSame('081234567899', $report->phone);
        $this->assertSame('Diajukan', $report->status);
        $this->assertTrue($report->hasCoordinates());
        $this->assertSame(2, $report->photos()->count());

        // Foto tersimpan privat dengan nama acak (bukan nama asli klien sebagai path)
        foreach ($report->photos as $photo) {
            Storage::disk('local')->assertExists($photo->path);
            $this->assertStringNotContainsString('kunjungan-', basename($photo->path));
        }

        // Staff lain tidak boleh melihat laporan atau mengunduh fotonya
        $firstPhoto = $report->photos->first();
        $this->actingAs($otherStaff)->get(route('tim1.visits.show', $report))->assertForbidden();
        $this->actingAs($otherStaff)->get(route('tim1.visits.photo.download', $firstPhoto))->assertForbidden();

        // Pembuat & atasan dapat mengunduh foto dan melihat tautan Google Maps
        $this->actingAs($staff)->get(route('tim1.visits.photo.download', $firstPhoto))->assertOk();
        $this->actingAs($director)->get(route('tim1.visits.show', $report))
            ->assertOk()
            ->assertSee('https://www.google.com/maps?q=')
            ->assertSee('Pak Hendra')
            ->assertSee('081234567899');

        // 2. Admin TANPA employee_id tetap dapat membuat laporan kunjungan (GPS ditolak ditangani tanpa koordinat palsu)
        $this->actingAs($hrAdminWithoutEmployee)->post(route('tim1.visits.store'), [
            'report_type' => 'kunjungan',
            'report_date' => '2026-12-01',
            'visit_time' => '14:00',
            'visited_name' => 'Ibu Dewi',
            'company_name' => 'CV Sinar Abadi',
            'phone' => '085211223344',
            'purpose' => 'Audit dokumen kontrak',
            'result' => 'Dokumen diterima lengkap',
            'location_source' => 'unavailable',
            'location_note' => 'Izin lokasi ditolak pengguna pada browser',
            'submit_action' => 'draft',
        ])->assertRedirect();

        $adminReport = ActivityReport::where('user_id', $hrAdminWithoutEmployee->id)->firstOrFail();
        $this->assertNull($adminReport->employee_id);
        $this->assertNull($adminReport->latitude);
        $this->assertNull($adminReport->longitude);
        $this->assertSame('unavailable', $adminReport->location_source);
        $this->assertSame('Draft', $adminReport->status);

        // Atasan tidak bisa memeriksa laporannya sendiri, Direktur bisa memeriksa laporan staff
        $this->actingAs($director)->post(route('tim1.visits.review', $report), [
            'status' => 'Disetujui',
            'review_note' => 'Laporan lengkap dengan dokumentasi GPS',
        ])->assertRedirect(route('tim1.visits.show', $report));

        $report->refresh();
        $this->assertSame('Disetujui', $report->status);
        $this->assertSame($director->id, $report->reviewed_by);
    }

    public function test_photo_deletion_when_draft_and_filter_summary(): void
    {
        Storage::fake('local');

        $staff = $this->createUser('staff', null, 'Pelapor Draft');
        $reviewer = $this->createUser('operations', null, 'Ops Reviewer');

        $file = UploadedFile::fake()->image('draft-foto.jpg', 400, 400);
        $this->actingAs($staff)->post(route('tim1.visits.store'), [
            'report_type' => 'kunjungan',
            'report_date' => '2026-12-01',
            'visited_name' => 'Klien Draft',
            'company_name' => 'PT Uji Filter',
            'photos' => [$file],
            'submit_action' => 'draft',
        ])->assertRedirect();

        $report = ActivityReport::where('user_id', $staff->id)->firstOrFail();
        /** @var ActivityPhoto $photo */
        $photo = $report->photos()->firstOrFail();
        $storedPath = $photo->path;

        $this->actingAs($staff)->delete(route('tim1.visits.photo.destroy', [$report, $photo]))
            ->assertRedirect();
        $this->assertDatabaseMissing('activity_photos', ['id' => $photo->id]);
        Storage::disk('local')->assertMissing($storedPath);

        $this->actingAs($reviewer)->get(route('tim1.visits.index', ['company_name' => 'PT Uji Filter']))
            ->assertOk()
            ->assertSee('Klien Draft');
    }

    public function test_visit_report_revision_workflow_self_review_block_and_mime_validation(): void
    {
        Storage::fake('local');

        $staff = $this->createUser('staff', null, 'Pelapor Revisi');
        $reviewer = $this->createUser('hr', null, 'HR Pemeriksa');

        // Tolak file bukan gambar (mis. .txt / .php)
        $badFile = UploadedFile::fake()->create('script.txt', 10, 'text/plain');
        $this->actingAs($staff)->post(route('tim1.visits.store'), [
            'report_type' => 'kunjungan',
            'report_date' => '2026-12-01',
            'visited_name' => 'Pak Budi',
            'photos' => [$badFile],
            'submit_action' => 'submit',
        ])->assertSessionHasErrors('photos.0');

        // Buat & ajukan laporan valid
        $this->actingAs($staff)->post(route('tim1.visits.store'), [
            'report_type' => 'kunjungan',
            'report_date' => '2026-12-01',
            'visited_name' => 'Pak Budi',
            'submit_action' => 'submit',
        ])->assertRedirect();

        $report = ActivityReport::where('user_id', $staff->id)->firstOrFail();

        // Pembuat tidak bisa memeriksa laporannya sendiri
        $this->actingAs($staff)->post(route('tim1.visits.review', $report), [
            'status' => 'Disetujui',
        ])->assertForbidden();

        // Reviewer minta revisi (wajib ada catatan)
        $this->actingAs($reviewer)->post(route('tim1.visits.review', $report), [
            'status' => 'Perlu Revisi',
            'review_note' => '',
        ])->assertSessionHasErrors('review_note');

        $this->actingAs($reviewer)->post(route('tim1.visits.review', $report), [
            'status' => 'Perlu Revisi',
            'review_note' => 'Lengkapi nama perusahaan dan tindak lanjut',
        ])->assertRedirect(route('tim1.visits.show', $report));

        $report->refresh();
        $this->assertSame('Perlu Revisi', $report->status);

        // Pelapor ubah dan ajukan ulang
        $this->actingAs($staff)->put(route('tim1.visits.update', $report), [
            'report_type' => 'kunjungan',
            'report_date' => '2026-12-01',
            'visited_name' => 'Pak Budi',
            'company_name' => 'PT Nusantara',
            'follow_up' => 'Kirim penawaran ulang',
            'submit_action' => 'submit',
        ])->assertRedirect(route('tim1.visits.show', $report));

        $report->refresh();
        $this->assertSame('Diajukan', $report->status);
        $this->assertSame('PT Nusantara', $report->company_name);
    }
}
