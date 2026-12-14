<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Models\MobileAccessToken;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Requests as the React Native app makes them: its build and platform on
 * every call, and a device token for the signed-in user.
 */
trait CallsApiV2
{
    /** @var array<int, string> One device token per user, as each user has one phone. */
    private array $appTokens = [];

    protected function asApp(?User $user = null): static
    {
        $this->withHeaders(['X-App-Build' => '100', 'X-App-Platform' => 'android', 'Accept' => 'application/json']);

        return $user === null ? $this : $this->withToken($this->appTokens[$user->id] ??= MobileAccessToken::issue($user));
    }

    /**
     * A user of a branch holding exactly these permissions.
     *
     * @param  list<PermissionKey>  $permissions
     * @param  array<string, mixed>  $attributes
     */
    protected function userWith(array $permissions, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->permissions()->sync(Permission::idsFor($permissions));

        return $user->refresh();
    }

    protected function operationId(): string
    {
        return (string) Str::uuid();
    }
}
