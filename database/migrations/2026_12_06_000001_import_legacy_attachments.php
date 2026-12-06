<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Konsolidasi upload dokumen Invoice/Kontrak.
 *
 * Sebelumnya file disimpan sekali di kolom file_path baris invoice/kontrak,
 * sementara form edit juga menampilkan komponen attachments (tabel attachments).
 * Migrasi ini menyalin file lama ke tabel attachments agar tetap terlihat
 * lewat satu UI, tanpa menghapus data lama (bisa dibatalkan lewat down()).
 */
return new class extends Migration
{
    private const MODULES = ['contracts', 'invoices'];
    private const LEGACY_CATEGORY = 'Dokumen lama';

    public function up(): void
    {
        foreach (self::MODULES as $module) {
            foreach (DB::table($module)->whereNotNull('file_path')->get() as $row) {
                $exists = DB::table('attachments')
                    ->where('attachable_type', $module)
                    ->where('attachable_id', $row->id)
                    ->where('path', $row->file_path)
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('attachments')->insert([
                    'attachable_type' => $module,
                    'attachable_id' => $row->id,
                    'disk' => 'local',
                    'path' => $row->file_path,
                    'original_name' => $row->file_name ?: basename($row->file_path),
                    'mime' => $row->file_mime,
                    'size' => $row->file_size ?? 0,
                    'uploaded_by' => null,
                    'category' => self::LEGACY_CATEGORY,
                    'note' => 'Dipindahkan dari kolom file_path saat konsolidasi upload.',
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('attachments')
            ->whereIn('attachable_type', self::MODULES)
            ->where('category', self::LEGACY_CATEGORY)
            ->delete();
    }
};
