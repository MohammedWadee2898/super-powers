<?php

namespace App\Http\Requests\Platform;

use App\Enums\ProvisioningStatus;
use App\Enums\TenantStatus;
use App\Models\CompanyProvisioning;
use App\Models\Plan;
use App\Models\SignupRequest;
use App\Models\Tenant;
use App\Support\Tenancy\TenantProvisioner;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * A new company from the panel: its name, code and address, its first
 * Super Admin, and its plan, status and duration. Its address is the code
 * under TENANCY_SUBDOMAIN_BASE unless a domain is given (it must be, when
 * no base is set). A database name means one already made on the hosting
 * panel; without it the database is created.
 */
class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'regex:'.TenantProvisioner::ID_PATTERN, Rule::unique(Tenant::class, 'id'), Rule::unique(CompanyProvisioning::class, 'tenant_id')->whereIn('status', array_column(ProvisioningStatus::inProgress(), 'value'))],
            'domain' => [Rule::requiredIf(blank(config('tenancy.subdomain_base'))), 'nullable', 'string', 'max:190', 'regex:/^(?=.{1,190}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/'],
            'database_name' => ['nullable', 'string', 'regex:'.TenantProvisioner::DATABASE_NAME_PATTERN],
            'admin_username' => ['required', 'string', 'alpha_dash:ascii', 'max:50'],
            'admin_name' => ['required', 'string', 'max:120'],
            // A trial ends with its plan's trial end: without a plan it never would.
            'plan_id' => ['nullable', 'required_if:status,trial', 'integer', Rule::exists(Plan::class, 'id')],
            'status' => ['required', Rule::in([TenantStatus::Trial->value, TenantStatus::Active->value])],
            'trial_days' => ['nullable', 'required_if:status,trial', 'integer', 'min:1', 'max:365'],
            'months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'signup_request_id' => ['nullable', 'integer', Rule::exists(SignupRequest::class, 'id')->whereNull('tenant_id')],
            'contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9٠-٩\s-]{6,20}$/u'],
            'contact_email' => ['nullable', 'string', 'email', 'max:190'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            // A request becomes one company only: pressing again (another tab, a double press) is refused while the first is made.
            if ($this->filled('signup_request_id') && CompanyProvisioning::query()->where('signup_request_id', $this->integer('signup_request_id'))->whereIn('status', [...ProvisioningStatus::inProgress(), ProvisioningStatus::Ready])->exists()) {
                $validator->errors()->add('signup_request_id', 'هذا الطلب أصبح شركة أو قيد التجهيز.');
            }

            if ($validator->errors()->hasAny(['code', 'domain'])) {
                return;
            }

            $domain = $this->companyDomain();

            if (in_array($domain, [...config('tenancy.central_domains'), strtolower((string) config('tenancy.subdomain_base'))], true)
                || Domain::query()->where('domain', $domain)->exists()
                || CompanyProvisioning::query()->where('domain', $domain)->whereIn('status', ProvisioningStatus::inProgress())->exists()) {
                $validator->errors()->add($this->filled('domain') ? 'domain' : 'code', "العنوان {$domain} مستخدم.");
            }
        }];
    }

    /** The company's address: the domain given, else its code under the platform's subdomain base. */
    public function companyDomain(): string
    {
        return strtolower($this->filled('domain') ? $this->string('domain') : $this->string('code').'.'.config('tenancy.subdomain_base'));
    }

    public function attributes(): array
    {
        return [
            'name' => 'اسم الشركة',
            'code' => 'رمز الشركة',
            'domain' => 'النطاق',
            'database_name' => 'اسم قاعدة البيانات',
            'admin_username' => 'اسم مستخدم المدير',
            'admin_name' => 'اسم المدير',
            'plan_id' => 'الخطة',
            'status' => 'الحالة',
            'trial_days' => 'أيام التجربة',
            'months' => 'المدة بالأشهر',
            'signup_request_id' => 'طلب الاشتراك',
            'contact_phone' => 'هاتف الشركة',
            'contact_email' => 'بريد الشركة',
        ];
    }
}
