<?php

namespace App\Http\Requests;

use App\Enums\PermissionKey;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Stancl\Tenancy\Database\Models\Domain;

class UpdateBranchDomainRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasPermission(PermissionKey::ManageBranchDomains);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'domain' => ['nullable', 'required_if:domain_enabled,true', 'string', 'max:253',
                'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/',
                Rule::unique('branches', 'domain')->ignore($this->route('branch')->id),
                Rule::notIn([strtolower((string) parse_url(config('app.url'), PHP_URL_HOST))]),
                // Every address on the platform leads to one company: the platform's own are taken, and so is another
                // company's, anything under it or above it; under the platform's domain a company has only its own
                // subdomain's. One of the company's own addresses is only the branch's current one, kept.
                function (string $attribute, mixed $value, Closure $fail): void {
                    $base = strtolower((string) config('tenancy.subdomain_base'));
                    $labels = explode('.', $value);
                    $valueAndAbove = array_map(fn (int $from): string => implode('.', array_slice($labels, $from)), array_keys($labels));
                    $taken = in_array($value, config('tenancy.central_domains'), true)
                        || ($base !== '' && ($value === $base || (str_ends_with($value, '.'.$base) && ! str_ends_with($value, '.'.tenant('id').'.'.$base))))
                        || Domain::query()->where('tenant_id', '!=', tenant('id'))
                            ->where(fn ($query) => $query->whereIn('domain', $valueAndAbove)->orWhere('domain', 'like', '%.'.$value))->exists()
                        || Domain::query()->where('tenant_id', tenant('id'))->where('domain', $value)->where('domain', '!=', (string) $this->route('branch')->domain)->exists();

                    if ($taken) {
                        $fail('هذا الدومين مستخدم لموقع آخر.');
                    }
                },
            ],
            'domain_enabled' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('domain'))) {
            $this->merge(['domain' => strtolower(rtrim(trim($this->input('domain')), '.')) ?: null]);
        }
    }

    public function messages(): array
    {
        return ['domain.regex' => 'أدخل اسم الدومين فقط، مثل jenin.company.com، دون https أو مسار.',
            'domain.unique' => 'هذا الدومين مرتبط بفرع آخر.', 'domain.not_in' => 'هذا الدومين مخصص للوحة المركزية.',
            'domain.required_if' => 'أدخل الدومين قبل تفعيل رابط الفرع.'];
    }
}
