<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Ekspor laporan utama ke Excel (.xlsx) dan PDF.
 *
 * Memakai PhpSpreadsheet dan Dompdf yang diinstal lewat Composer (bukan
 * file CSV yang diganti ekstensi), supaya berkas yang diunduh benar-benar
 * dibuka Excel dan penampil PDF. Format masukan sama dengan yang dipakai
 * ReportController::build(): ['title','note','columns'=>[['key','label',
 * 'money'=>bool]],'rows'=>[...]].
 */
class ReportExportService
{
    public static function xlsxAvailable(): bool
    {
        return class_exists(Spreadsheet::class);
    }

    public static function pdfAvailable(): bool
    {
        return class_exists(Dompdf::class);
    }

    public function toXlsx(array $report): string
    {
        if (! self::xlsxAvailable()) {
            throw new RuntimeException('Ekspor Excel belum tersedia: pustaka PhpSpreadsheet belum terinstal.');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        // Judul sheet Excel tidak boleh mengandung [ ] : * ? / \ dan
        // maksimal 31 karakter (mis. "Laporan Penjualan / Pesanan").
        $sheetTitle = preg_replace('/[\\[\\]:*?\/\\\\]/', '-', $report['title'] ?? 'Laporan');
        $sheetTitle = trim(mb_substr((string) $sheetTitle, 0, 31)) ?: 'Laporan';
        $sheet->setTitle($sheetTitle);

        $columns = $report['columns'] ?? [];
        $labels = array_map(fn ($column) => $column['label'] ?? $column['key'], $columns);
        $sheet->fromArray($labels, null, 'A1');
        $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFont()->setBold(true);

        $rowNumber = 2;
        foreach ($report['rows'] ?? [] as $row) {
            $colNumber = 1;
            foreach ($columns as $column) {
                $value = $row[$column['key']] ?? '';
                $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($colNumber) . $rowNumber);
                if (! empty($column['money']) && is_numeric($value)) {
                    $cell->setValue((float) $value);
                    $cell->getStyle()->getNumberFormat()->setFormatCode('#,##0');
                } else {
                    $cell->setValue($value);
                }
                $colNumber++;
            }
            $rowNumber++;
        }

        foreach (range(1, count($columns)) as $colNumber) {
            $sheet->getColumnDimensionByColumn($colNumber)->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        $path = tempnam(sys_get_temp_dir(), 'simlji-xlsx-');
        (new Xlsx($spreadsheet))->save($path);
        $contents = file_get_contents($path);
        @unlink($path);
        $spreadsheet->disconnectWorksheets();

        if ($contents === false) {
            throw new RuntimeException('Gagal menulis berkas Excel.');
        }

        return $contents;
    }

    public function toPdf(array $report): string
    {
        if (! self::pdfAvailable()) {
            throw new RuntimeException('Ekspor PDF belum tersedia: pustaka Dompdf belum terinstal.');
        }

        $columns = $report['columns'] ?? [];
        $rows = $report['rows'] ?? [];
        $title = e($report['title'] ?? 'Laporan');
        $note = e($report['note'] ?? '');

        $header = '';
        foreach ($columns as $column) {
            $header .= '<th>' . e($column['label'] ?? $column['key']) . '</th>';
        }
        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($columns as $column) {
                $value = $row[$column['key']] ?? '';
                $body .= '<td>' . e(! empty($column['money']) && is_numeric($value)
                    ? 'Rp ' . number_format((float) $value, 0, ',', '.')
                    : (string) $value) . '</td>';
            }
            $body .= '</tr>';
        }
        if ($body === '') {
            $body = '<tr><td colspan="' . max(1, count($columns)) . '">Tidak ada data pada periode ini.</td></tr>';
        }

        $html = <<<HTML
            <!DOCTYPE html><html><head><meta charset="utf-8">
            <style>
                body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
                h1 { font-size: 15px; margin: 0 0 4px; }
                p { margin: 0 0 10px; color: #444; }
                table { width: 100%; border-collapse: collapse; }
                th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; }
                th { background: #eee; }
            </style></head><body>
            <h1>{$title}</h1>
            <p>{$note}</p>
            <table><thead><tr>{$header}</tr></thead><tbody>{$body}</tbody></table>
            </body></html>
            HTML;

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->loadHtml($html);
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
