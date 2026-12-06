<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aset sebuah perancangan: file desain UI/UX (kind=design) atau
 * source code / backup (kind=backup). Setiap aset berupa file yang
 * tersimpan di disk privat, tautan eksternal, atau keduanya.
 */
class SystemDesignFile extends Model
{
    protected $fillable = [
        'system_design_id',
        'kind',
        'file_path',
        'original_name',
        'mime',
        'size',
        'external_url',
        'version',
        'release_notes',
        'uploaded_by',
    ];

    public function design(): BelongsTo
    {
        return $this->belongsTo(SystemDesign::class, 'system_design_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Apakah file ini bisa dipratinjau inline di browser (gambar/PDF). */
    public function isPreviewable(): bool
    {
        if ($this->file_path === null) {
            return false;
        }

        $extension = strtolower(pathinfo($this->original_name ?? $this->file_path, PATHINFO_EXTENSION));

        return in_array($extension, ['png', 'jpg', 'jpeg', 'pdf'], true);
    }

    public function displayName(): string
    {
        return $this->original_name ?? basename((string) $this->external_url) ?? 'File';
    }
}
