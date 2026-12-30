<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property Carbon|null $last_login_at
 * @property-read ServiceBody|null $serviceBody
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'display_name',
        'email',
        'password',
        'type',
        'service_body_id',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Empty means active. A missing column also means active, so nobody is
     * locked out while a deploy has not run its migration yet.
     */
    public function isDeactivated(): bool
    {
        return $this->getAttribute('deactivated_at') !== null;
    }

    /** deactivated, never (has not signed in yet) or active. */
    public function accountStatus(): string
    {
        return match (true) {
            $this->isDeactivated() => 'deactivated',
            $this->last_login_at === null => 'never',
            default => 'active',
        };
    }

    /**
     * Users with one accountStatus(), or "recent": active and signed in during
     * the last 30 days.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithAccountStatus(Builder $query, string $status): void
    {
        match ($status) {
            'deactivated' => $query->whereNotNull('deactivated_at'),
            'never' => $query->whereNull('deactivated_at')->whereNull('last_login_at'),
            'active' => $query->whereNull('deactivated_at')->whereNotNull('last_login_at'),
            'recent' => $query->whereNull('deactivated_at')->where('last_login_at', '>=', now()->subDays(30)),
            default => null,
        };
    }

    /**
     * Users whose service_body is this one: a GSR's comes from their group,
     * everyone else's from their own account.
     *
     * @param  Builder<User>  $query
     */
    public function scopeInServiceBody(Builder $query, int $id): void
    {
        $isGsr = fn (Builder $roles) => $roles->where('name', 'gsr');
        $query->where(fn (Builder $either) => $either
            ->where(fn (Builder $q) => $q->where('service_body_id', $id)->whereDoesntHave('roles', $isGsr))
            ->orWhere(fn (Builder $q) => $q->whereHas('roles', $isGsr)->whereHas('group', fn (Builder $group) => $group->where('service_body_id', $id))));
    }

    /** @return HasOne<Group, $this> */
    public function group(): HasOne
    {
        return $this->hasOne(Group::class);
    }

    public function serviceBody()
    {
        return $this->belongsTo(ServiceBody::class);
    }

    public function getServiceBodyAttribute()
    {
        if ($this->hasRole('gsr')) {
            $group = Group::where('user_id', $this->id)->first();

            return $group ? $group->serviceBody : null;
        }

        return $this->getRelationValue('serviceBody');
    }

    public function getServiceBodyIdAttribute($value)
    {
        if ($this->hasRole('gsr')) {
            $group = Group::where('user_id', $this->id)->first();

            return $group ? $group->service_body_id : $value;
        }

        return $value;
    }
}
