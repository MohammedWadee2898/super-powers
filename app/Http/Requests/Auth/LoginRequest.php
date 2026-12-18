<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\Branches\BranchDomainContext;
use App\Support\SignInThrottle;
use App\Support\UserDeviceAccess;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials. A stopped
     * account cannot sign in, even with the right password. A branch's
     * link admits only those who may enter that branch, and with branch
     * links on, the central site only the Super Admin and the auditors:
     * anyone else is told the details are wrong, as for a wrong password.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $isStopped = false;
        $signedIn = DB::transaction(function () use (&$isStopped): bool {
            $signedIn = Auth::attemptWhen(
                $this->only('username', 'password'),
                function (User $user) use (&$isStopped): bool {
                    $isStopped = ! $user->is_active;

                    $branch = BranchDomainContext::branch();

                    if ($isStopped) {
                        return false;
                    }

                    $allowed = $branch !== null ? $user->canEnterBranch($branch)
                        : (! config('powercollect.branch_domains_enabled') || $user->canUseCentralSite());
                    if ($allowed) {
                        app(UserDeviceAccess::class)->prepareWebLogin($user);
                    }

                    return $allowed;
                },
                $this->boolean('remember'),
            );
            if ($signedIn) {
                $this->session()->regenerate();
                app(UserDeviceAccess::class)->claimWeb($this, $this->user(), newLogin: true);
            }

            return $signedIn;
        });

        if (! $signedIn) {
            // An unknown username takes as long as a wrong password (the guard checks no hash for it).
            if (! $isStopped && ! User::query()->where('username', (string) $this->string('username'))->exists()) {
                SignInThrottle::passwordMatches(null, (string) $this->string('password'));
            }
            SignInThrottle::failed((string) $this->string('username'), (string) $this->ip());

            throw ValidationException::withMessages([
                'username' => trans($isStopped ? 'auth.inactive' : 'auth.failed'),
            ]);
        }

        SignInThrottle::succeeded((string) $this->string('username'), (string) $this->ip());
    }

    /**
     * Ensure the login request is not rate limited, counting it (SignInThrottle).
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $seconds = SignInThrottle::attempt((string) $this->string('username'), (string) $this->ip());
        if ($seconds === null) {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            'username' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }
}
