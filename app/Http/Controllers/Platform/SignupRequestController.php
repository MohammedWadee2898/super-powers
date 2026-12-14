<?php

namespace App\Http\Controllers\Platform;

use App\Enums\SignupRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\UpdateSignupRequestStatusRequest;
use App\Models\SignupRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The requests sent from the landing page: new ones first, each moved on to
 * contacted, converted (a company made from it) or rejected.
 */
class SignupRequestController extends Controller
{
    public function index(Request $request): Response
    {
        $status = SignupRequestStatus::tryFrom((string) $request->query('status')) ?? SignupRequestStatus::New;

        return Inertia::render('Platform/Requests/Index', [
            'status' => $status->value,
            'statuses' => SignupRequestStatus::options(),
            'counts' => SignupRequest::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'requests' => SignupRequest::query()->with('plan:id,name')->where('status', $status)->latest('id')->paginate(25)->withQueryString()
                ->through(fn (SignupRequest $signup): array => [
                    ...$signup->only(['id', 'company_name', 'contact_name', 'phone', 'subscriber_count', 'note', 'tenant_id']),
                    'plan' => $signup->plan?->name,
                    'status' => $signup->status->value,
                    'createdAt' => $signup->created_at->toDateTimeString(),
                ]),
        ]);
    }

    public function update(UpdateSignupRequestStatusRequest $request, SignupRequest $signupRequest): RedirectResponse
    {
        $signupRequest->forceFill($request->validated())->save();

        return back()->with('status', 'تم تحديث حالة الطلب.');
    }
}
