<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Proyek perancangan pesanan klien — PRD Modul Perancang Sistem.
 *
 * Satu perancangan memuat judul aplikasi, informasi klien, daftar modul,
 * dan spesifikasi tambahan, serta dibatasi hak aksesnya per pengguna
 * (tabel pivot system_design_user).
 */
class SystemDesign extends Model
{
    protected $fillable = ['title', 'client_info', 'order_id', 'modules', 'specifications', 'created_by'];

    protected $casts = [
        'modules' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Pesanan klien yang menjadi sumber perancangan ini. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Order::class, 'order_id');
    }

    /** Pengguna yang ditugaskan ke perancangan ini (Epic 1). */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'system_design_user')->withTimestamps();
    }

    public function files(): HasMany
    {
        return $this->hasMany(SystemDesignFile::class);
    }

    public function designFiles(): HasMany
    {
        return $this->files()->where('kind', 'design');
    }

    public function backupFiles(): HasMany
    {
        return $this->files()->where('kind', 'backup');
    }

    /**
     * Apakah pengguna boleh melihat/mengelola perancangan ini.
     * Super Admin selalu boleh; pembuat selalu boleh; selain itu harus
     * ditugaskan secara eksplisit pada proyek ini.
     */
    public function isAccessibleBy(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->role === 'super_admin') {
            return true;
        }

        if ((int) $this->created_by === (int) $user->id) {
            return true;
        }

        return $this->users()->where('users.id', $user->id)->exists();
    }

    /** Daftar perancangan yang terlihat oleh pengguna (dipakai index). */
    public function scopeVisibleTo($query, User $user)
    {
        if ($user->role === 'super_admin') {
            return $query;
        }

        return $query->where(function ($q) use ($user): void {
            $q->where('created_by', $user->id)
                ->orWhereHas('users', fn ($u) => $u->where('users.id', $user->id));
        });
    }
}
