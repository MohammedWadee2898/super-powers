<?php

namespace App\Http\Requests;

use App\Enums\PermissionKey;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The job title grants no access. New employees start without permissions;
     * only a Super Admin may choose their administrative branch.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $actor = $this->user();

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'user_type_id' => ['nullable', 'integer', Rule::exists('user_types', 'id')],
            'username' => ['required', 'string', 'max:255', 'regex:/\A[\p{L}\p{M}\p{N}_. -]+\z/u', Rule::unique('users', 'username')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['prohibited'],
            // Whether the type's permission preset is given with the account (on unless the form turns it off).
            'apply_preset' => ['sometimes', 'boolean'],
            // The device limit is set on the same terms as editing it (UpdateUserRequest).
            'max_devices' => $actor->hasPermission(PermissionKey::ManageUserPasswords) ? ['sometimes', 'required', 'integer', 'between:1,20'] : ['exclude'],
        ];

        // Only a Super Admin chooses the branch, or makes the account another Super Admin over every branch.
        if ($actor->isSuperAdmin()) {
            $rules['company_wide'] = ['sometimes', 'boolean'];
            $rules['branch_id'] = ['exclude_if:company_wide,true', 'required', Rule::exists('branches', 'id')];
        }

        return $rules;
    }
}
