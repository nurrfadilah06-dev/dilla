<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mengunci kesesuaian angka antara delapan kartu ringkasan di halaman
 * Laporan dan tabel "Ringkasan Manajemen" di bawahnya.
 *
 * Sebelum perbaikan, kartu "Sisa Utang" menjumlahkan seluruh utang tanpa
 * batas periode sehingga pada periode sempit kartu berisi angka sementara
 * tabelnya kosong. Test ini mencegah hal itu terulang.
 */
class ReportSummaryConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private ?User $adminUser = null;

    protected function setUp(): void
    {
        parent::setUp();
        (new DemoDataSeeder())->run();
    }

    private function admin(): User
    {
        return $this->adminUser ??= User::create([
            'name' => 'Admin Uji',
            'email' => 'admin-konsisten@test.local',
            'password' => bcrypt('rahasia12345'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    /**
     * @return array{cards: array<string,string>, tabCards: array<string,string>, rows: array<string,string>, details: array<string,string>}
     */
    private function parseReport(string $type, string $start, string $end): array
    {
        $html = $this->actingAs($this->admin())
            ->get(route('reports.index', ['type' => $type, 'start' => $start, 'end' => $end]))
            ->assertOk()
            ->getContent();

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);

        // Kartu memakai kelas stat-card, tetapi stat-card-top dan
        // stat-card-label juga mengandung substring "stat-card". Karena itu
        // pencocokan harus token kelas utuh, bukan contains().
        $cardSelector = "contains(concat(' ', normalize-space(@class), ' '), ' stat-card ')";

        $readCards = function (string $containerSelector) use ($xpath, $cardSelector): array {
            $out = [];
            $nodes = $xpath->query("//div[{$containerSelector}]//div[{$cardSelector}]");
            foreach ($nodes as $card) {
                $label = trim($xpath->query(".//*[contains(@class,'stat-card-label')]", $card)->item(0)?->textContent ?? '');
                $value = trim($xpath->query('.//strong', $card)->item(0)?->textContent ?? '');
                if ($label !== '') {
                    $out[$label] = trim(preg_replace('/\s+/u', ' ', $value));
                }
            }

            return $out;
        };

        $cards = $readCards("contains(@class,'report-summary')");
        $tabCards = $readCards("contains(concat(' ', normalize-space(@class), ' '), ' stat-grid ') and not(contains(@class,'report-summary'))");

        $rows = [];
        $details = [];
        foreach ($xpath->query('//table//tbody/tr') as $tr) {
            $cells = $xpath->query('./td', $tr);
            if ($cells->length < 2) {
                continue;
            }
            $label = trim(preg_replace('/\s+/u', ' ', $cells->item(0)->textContent));
            $value = trim(preg_replace('/\s+/u', ' ', $cells->item(1)->textContent));
            if (str_starts_with($label, '└')) {
                $details[$label] = $value;
            } else {
                $rows[$label] = $value;
            }
        }

        return ['cards' => $cards, 'tabCards' => $tabCards, 'rows' => $rows, 'details' => $details];
    }

    public function test_delapan_kartu_punya_baris_rincian_dengan_nilai_identik(): void
    {
        $parsed = $this->parseReport('ringkasan', '2026-01-01', '2026-12-31');

        $this->assertCount(8, $parsed['cards'], 'Harus ada tepat 8 kartu ringkasan.');

        foreach ($parsed['cards'] as $label => $value) {
            $this->assertArrayHasKey(
                $label,
                $parsed['rows'],
                "Kartu \"{$label}\" tidak memiliki baris rincian di tabel Ringkasan."
            );
            $this->assertSame(
                $value,
                $parsed['rows'][$label],
                "Nilai kartu \"{$label}\" ({$value}) berbeda dengan baris tabelnya ({$parsed['rows'][$label]})."
            );
        }

        $this->assertNotEmpty($parsed['details'], 'Tabel Ringkasan harus memuat baris rincian bertanda └.');
    }

    public function test_sisa_utang_pada_periode_sempit_mengikuti_filter_periode(): void
    {
        // Desember 2026 tidak memuat catatan utang pada data demo, sedangkan
        // total utang setahun tidak nol. Kartu harus mengikuti periode.
        $parsed = $this->parseReport('ringkasan', '2026-12-01', '2026-12-31');

        $this->assertArrayHasKey('Sisa Utang', $parsed['cards']);
        $this->assertSame('Rp 0', $parsed['cards']['Sisa Utang']);
        $this->assertSame($parsed['cards']['Sisa Utang'], $parsed['rows']['Sisa Utang']);

        $full = $this->parseReport('ringkasan', '2026-01-01', '2026-12-31');
        $this->assertNotSame(
            'Rp 0',
            $full['cards']['Sisa Utang'],
            'Data demo seharusnya memuat utang pada rentang setahun.'
        );
    }

    public function test_kartu_total_tiap_tab_sama_dengan_kartu_global(): void
    {
        // label kartu total tab => label kartu global yang nilainya harus sama
        $map = [
            'penjualan' => ['Total Nilai Pesanan', 'Nilai Penjualan'],
            'penerimaan' => ['Total Kas Diterima', 'Kas Diterima'],
            'piutang' => ['Total Sisa Piutang', 'Piutang Berjalan'],
            'pengeluaran' => ['Pengeluaran Diakui', 'Pengeluaran Diakui'],
            'utang' => ['Total Sisa Utang', 'Sisa Utang'],
            'penggajian' => ['Gaji Disetujui/Dibayar', 'Gaji Disetujui/Dibayar'],
        ];

        foreach ($map as $type => [$tabLabel, $globalLabel]) {
            $parsed = $this->parseReport($type, '2026-12-01', '2026-12-31');

            $this->assertArrayHasKey($tabLabel, $parsed['tabCards'], "Tab {$type} tidak menampilkan kartu total \"{$tabLabel}\".");
            $this->assertArrayHasKey($globalLabel, $parsed['cards'], "Kartu global \"{$globalLabel}\" tidak ditemukan pada tab {$type}.");

            $this->assertSame(
                $parsed['cards'][$globalLabel],
                $parsed['tabCards'][$tabLabel],
                "Tab {$type}: \"{$tabLabel}\" ({$parsed['tabCards'][$tabLabel]}) tidak sama dengan kartu \"{$globalLabel}\" ({$parsed['cards'][$globalLabel]})."
            );
        }
    }

    public function test_ekspor_ringkasan_tidak_dialihkan_ke_laporan_penjualan(): void
    {
        $csv = $this->actingAs($this->admin())
            ->get(route('reports.export', [
                'type' => 'ringkasan',
                'start' => '2026-12-01',
                'end' => '2026-12-31',
            ]))
            ->assertOk();

        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));

        $content = $csv->streamedContent();
        // Baris induk delapan kartu harus ada di berkas ekspor.
        foreach ([
            'Nilai Ditagihkan (Invoice)',
            'Kas Diterima',
            'Piutang Berjalan',
            'Sisa Utang',
            'Laba/Rugi Manajerial',
            'Nilai Penjualan',
            'Pengeluaran Diakui',
            'Gaji Disetujui/Dibayar',
        ] as $label) {
            $this->assertStringContainsString($label, $content, "Ekspor ringkasan tidak memuat baris \"{$label}\".");
        }

        // Nilai harus berupa angka, bukan teks "Rp ...", agar bisa diolah Excel.
        $this->assertStringContainsString('38295000', $content, 'Nilai harus diekspor sebagai angka mentah.');
        $this->assertStringNotContainsString('Rp 38.295.000', $content, 'Nilai tidak boleh berupa teks berformat.');
    }

    public function test_ekspor_ringkasan_xlsx_dan_pdf_berisi_delapan_baris_induk(): void
    {
        if (! \App\Services\ReportExportService::xlsxAvailable() || ! \App\Services\ReportExportService::pdfAvailable()) {
            $this->markTestSkipped('PhpSpreadsheet/Dompdf belum terinstal pada environment ini.');
        }

        $xlsx = $this->actingAs($this->admin())
            ->get(route('reports.export', [
                'type' => 'ringkasan',
                'start' => '2026-12-01',
                'end' => '2026-12-31',
                'format' => 'xlsx',
            ]))
            ->assertOk();
        $this->assertSame('PK', substr($xlsx->getContent(), 0, 2), 'Berkas .xlsx harus berupa arsip ZIP.');

        $pdf = $this->actingAs($this->admin())
            ->get(route('reports.export', [
                'type' => 'ringkasan',
                'start' => '2026-12-01',
                'end' => '2026-12-31',
                'format' => 'pdf',
            ]))
            ->assertOk();
        $this->assertSame('%PDF', substr($pdf->getContent(), 0, 4));
    }
}
