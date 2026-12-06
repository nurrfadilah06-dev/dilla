<?php

namespace App\Models;

use App\Support\MenuAccess;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'employee_id', 'is_active'];

    protected $hidden = ['password', 'remember_token'];
    protected static function booted(): void
    {
        static::created(function (User $user): void {
            MenuAccess::syncRoleDefaults($user);
        });

        static::updated(function (User $user): void {
            // Perubahan peran mengembalikan hak menu ke default peran baru.
            // Penyesuaian khusus tetap dapat dilakukan lagi lewat halaman
            // Manajemen Otorisasi.
            if ($user->wasChanged('role')) {
                $before = \Illuminate\Support\Facades\DB::table('user_permissions')
                    ->where('user_id', $user->id)->orderBy('permission')->pluck('permission')->all();
                $oldRole = $user->getOriginal('role');
                MenuAccess::resetToRoleDefaults($user);
                $after = \Illuminate\Support\Facades\DB::table('user_permissions')
                    ->where('user_id', $user->id)->orderBy('permission')->pluck('permission')->all();
                \Illuminate\Support\Facades\DB::table('audit_logs')->insert([
                    'user_id' => auth()->id(),
                    'module' => 'authorization',
                    'action' => 'permissions_reset_by_role_change',
                    'record_id' => $user->id,
                    'before_data' => json_encode(['role' => $oldRole, 'permissions' => $before]),
                    'after_data' => json_encode(['role' => $user->role, 'permissions' => $after]),
                    'ip_address' => request()->ip(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function activityReports(): HasMany
    {
        return $this->hasMany(ActivityReport::class);
    }

    public function hasRole(array|string $roles): bool
    {
        return in_array($this->role, (array) $roles, true);
    }
}
