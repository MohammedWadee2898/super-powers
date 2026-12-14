<?php

namespace App\Models;

use App\Enums\PlatformRole;
use Database\Factories\PlatformAdminFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A Super Powers account, signing in to the platform panel with the
 * `platform` guard. Kept in the central database, apart from every
 * company's users: neither can sign in where the other does.
 *
 * @property PlatformRole $role
 */
#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class PlatformAdmin extends Authenticatable
{
    /** @use HasFactory<PlatformAdminFactory> */
    use CentralConnection, HasFactory;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => PlatformRole::class,
            'last_login_at' => 'datetime',
        ];
    }

    public function may(string $area): bool
    {
        return $this->role->may($area);
    }
}
