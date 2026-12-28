<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'current_organization_id',
        'theme',
    ];

    protected $attributes = [
        'theme' => 'light',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array
    {
        return [];
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(
            Organization::class,
            'organization_members'
        )
            ->using(OrganizationMember::class)
            ->withPivot([
                'id',
                'role_id',
                'status',
                'joined_at',
            ])
            ->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    public function currentOrganization(): BelongsTo
    {
        return $this->belongsTo(
            Organization::class,
            'current_organization_id'
        );
    }

    public function hasPermission(
        string $permission,
        ?string $organizationId = null
    ): bool {
        $organizationId ??= $this->current_organization_id;

        if (! $organizationId) {
            return false;
        }

        $membership = $this->memberships()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->with('role.permissions')
            ->first();

        return $membership?->role?->permissions
            ->contains('slug', $permission) ?? false;
    }
}
