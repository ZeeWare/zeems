<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Auth\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'locale', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_EDITOR = 'editor';

    public const ROLE_AUTHOR = 'author';

    public const ROLE_ANALYST = 'analyst';

    public function accessTokens(): HasMany
    {
        return $this->hasMany(AccessToken::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'author_id');
    }

    /** The user's role. An unknown role gets the fewest permissions. */
    public function roleEnum(): Role
    {
        return Role::tryFrom((string) $this->role) ?? Role::Analyst;
    }

    public function isAdmin(): bool
    {
        return $this->roleEnum() === Role::Admin;
    }

    /** Whether this is the only administrator left, who must not be removed or demoted. */
    public function isLastAdmin(): bool
    {
        return $this->isAdmin() && static::query()->where('role', Role::Admin->value)->count() <= 1;
    }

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
            'password' => 'hashed',
        ];
    }
}
