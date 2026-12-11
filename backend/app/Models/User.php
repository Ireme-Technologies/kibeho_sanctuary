<?php

namespace App\Models;

use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements CanResetPasswordContract
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use CanResetPassword, HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'locales',
        'approver_until',
    ];

    /** Set while an administrator works as this person (see ActAsUser). */
    public ?User $actingAdmin = null;

    public const ROLES = ['super_admin', 'publisher', 'editor', 'translator', 'media_manager', 'pilgrim_office'];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $appends = [
        'is_master_admin',
        'can_manage_users',
        'can_publish',
        'acting_admin_name',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'locales' => 'array',
        'approver_until' => 'datetime',
    ];

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isStaff(): bool
    {
        return in_array($this->role, self::ROLES, true);
    }

    public function canPublish(): bool
    {
        return in_array($this->role, ['super_admin', 'publisher'], true) || $this->isDeputyApprover();
    }

    /** Named by a publisher to approve in their absence, until a set date. */
    public function isDeputyApprover(): bool
    {
        return $this->isStaff() && $this->approver_until && $this->approver_until->isFuture();
    }

    /** The role used for admin access: a deputy works as a publisher while the delegation lasts. */
    public function accessRole(): string
    {
        return $this->isDeputyApprover() ? 'publisher' : (string) $this->role;
    }

    /** The name kept in history: includes the administrator when one acted for this person. */
    public function actorName(): string
    {
        return $this->actingAdmin ? $this->name.' (by '.$this->actingAdmin->name.')' : $this->name;
    }

    public function getActingAdminNameAttribute(): ?string
    {
        return $this->actingAdmin?->name;
    }

    /** Media managers publish videos themselves; everything else needs a publisher. */
    public function publishesDirectly(string $type): bool
    {
        return $this->canPublish() || ($type === 'videos' && $this->role === 'media_manager');
    }

    public function getCanPublishAttribute(): bool
    {
        return $this->canPublish();
    }

    public function isClient(): bool
    {
        return $this->role === 'client';
    }

    public function isMasterAdmin(): bool
    {
        $master = strtolower(trim((string) config('admin.master_email', 'admin@iremetech.com')));

        return $this->role === 'super_admin'
            && strtolower(trim((string) $this->email)) === $master;
    }

    /**
     * Only super admins manage accounts. Never decide this from the email
     * address: addresses are not verified at sign-up.
     */
    public function canManageUsers(): bool
    {
        return $this->role === 'super_admin';
    }

    public function getIsMasterAdminAttribute(): bool
    {
        return $this->isMasterAdmin();
    }

    public function getCanManageUsersAttribute(): bool
    {
        return $this->canManageUsers();
    }
}
