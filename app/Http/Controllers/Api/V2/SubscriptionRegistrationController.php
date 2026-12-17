<?php

namespace App\Http\Controllers\Api\V2;

use App\Enums\AccountingType;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\UpdateSubscriptionRequest;
use App\Http\Requests\ListMeterBoxOptionsRequest;
use App\Http\Requests\StoreSubscriptionRequest;
use App\Models\Branch;
use App\Models\CircuitBreaker;
use App\Models\MeterBox;
use App\Models\SubArea;
use App\Models\Subscription;
use App\Models\TariffSegment;
use App\Support\Subscriptions\MeterBoxOptions;
use App\Support\Subscriptions\SubscriptionForm;
use App\Support\Subscriptions\SubscriptionRegistration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * Registering a subscriber and editing one, as the website's subscription
 * forms do: the same Form Requests, SubscriptionPolicy, branch and plan
 * limit (SubscriptionRegistration), and the same choices
 * (SubscriptionForm), in API v2's shapes.
 */
class SubscriptionRegistrationController extends Controller
{
    /**
     * What the new-subscriber form offers (SubscriptionPolicy::create).
     */
    public function create(Request $request): JsonResponse
    {
        $this->authorize('create', Subscription::class);

        return response()->json(['form' => $this->form()]);
    }

    /**
     * A retry of an operation that already registered its subscriber gets
     * that subscriber back, before the request is validated (its national id
     * is taken by then): never a second subscriber or a second fee.
     */
    public function store(Request $request, SubscriptionRegistration $registration): JsonResponse
    {
        $operationId = strtolower((string) $request->input('operation_id'));

        try {
            $subscription = SubscriptionRegistration::registeredBy($request->user(), $operationId)
                ?? $registration->register(app(StoreSubscriptionRequest::class), $operationId);
        } catch (UniqueConstraintViolationException $exception) {
            // Two registrations of the same national id at once both passed the validation rule; the index refused the second.
            if ($this->isNationalIdViolation($exception)) {
                throw ValidationException::withMessages(['national_id' => 'رقم الهوية مسجل بالفعل. استخدم «إضافة اشتراك» من قائمة المشترك لإنشاء اشتراك آخر.']);
            }

            // The same operation arrived twice at once: the other one registered the subscriber, answer with it.
            $subscription = SubscriptionRegistration::registeredBy($request->user(), $operationId) ?? throw $exception;
        }

        return response()->json(['subscription' => $this->fields($subscription)], 201);
    }

    /**
     * A unique-index violation (SQLSTATE 23000 / MySQL 1062, PostgreSQL 23505,
     * SQLite 19) of the national id's index on `subscriber_profiles`, as named
     * by its migration (`subscriber_profiles_national_id_unique`) or, on SQLite,
     * by its column.
     */
    private function isNationalIdViolation(UniqueConstraintViolationException $exception): bool
    {
        $info = $exception->getPrevious() instanceof PDOException ? (array) $exception->getPrevious()->errorInfo : [];
        $isUniqueViolation = in_array((string) ($info[0] ?? ''), ['23000', '23505'], true) || in_array($info[1] ?? null, [1062, 19], true);
        $message = ($exception->getPrevious()?->getMessage() ?? '').' '.$exception->getMessage();

        return $isUniqueViolation
            && (str_contains($message, 'subscriber_profiles_national_id_unique') || str_contains($message, 'subscriber_profiles.national_id'));
    }

    /**
     * A subscription's editable fields and the form's choices
     * (SubscriptionPolicy::update). One outside the user's branches is not found.
     */
    public function edit(Request $request, string $subscription): JsonResponse
    {
        $model = Subscription::query()->visibleTo($request->user())->findOrFail($subscription);
        $this->authorize('update', $model);

        return response()->json(['subscription' => $this->fields($model), 'form' => $this->form()]);
    }

    public function update(UpdateSubscriptionRequest $request, SubscriptionRegistration $registration): JsonResponse
    {
        $subscription = $registration->change($request, $request->route('subscription'));

        return response()->json(['subscription' => $this->fields($subscription)]);
    }

    /**
     * The meter boxes the form offers, as the user types (the website's
     * drop-down, MeterBoxOptions).
     */
    public function meterBoxes(ListMeterBoxOptionsRequest $request): JsonResponse
    {
        $found = MeterBoxOptions::search($request->user(), $request->validated());

        return response()->json([
            'data' => $found['boxes']->map(fn (MeterBox $box): array => [
                'id' => $box->id,
                'label' => $box->label(),
                'hint' => MeterBoxOptions::hint($box),
                'branch_id' => $box->branch_id,
                'sub_area_id' => $box->sub_area_id,
            ])->all(),
            'has_more' => $found['has_more'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(Subscription $subscription): array
    {
        $fields = SubscriptionForm::subscriptionEditableFields($subscription->refresh()->load(['profile', 'meterBox']));
        unset($fields['meter_box']);

        return [
            ...$fields,
            'meter_box' => $subscription->meterBox === null ? null : ['id' => $subscription->meterBox->id, 'label' => $subscription->meterBox->label()],
        ];
    }

    /**
     * The website's choices for the form (SubscriptionForm::subscriptionFormOptions),
     * and what this user may set.
     *
     * @return array<string, mixed>
     */
    private function form(): array
    {
        $options = SubscriptionForm::subscriptionFormOptions();

        return [
            'branches' => ($options['branches'])()->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->values()->all(),
            'tariffs' => ($options['tariffs'])()->map(fn (array $tariff): array => ['id' => $tariff['id'], 'label' => $tariff['categoryLabel'], 'rate' => $tariff['rate']])->values()->all(),
            'segments' => ($options['segments'])()->map(fn (TariffSegment $segment): array => ['id' => $segment->id, 'name' => $segment->name])->values()->all(),
            'circuit_breakers' => ($options['circuitBreakers'])()->map(fn (CircuitBreaker $breaker): array => ['id' => $breaker->id, 'ampere' => $breaker->ampere, 'minimum_payment' => $breaker->minimum_payment])->values()->all(),
            'sub_areas' => ($options['subAreas'])()->map(fn (SubArea $area): array => ['id' => $area->id, 'name' => $area->name])->values()->all(),
            'statuses' => SubscriptionStatus::options(),
            'accounting_types' => AccountingType::options(),
            'can_choose_branch' => $options['canChooseBranch'],
            'can_edit_minimum_charge' => $options['canEditMinimumCharge'],
            'can_edit_kilowatt_price' => $options['canEditKilowattPrice'],
        ];
    }
}
