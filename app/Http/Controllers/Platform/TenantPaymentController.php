<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StoreTenantPaymentRequest;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Support\Platform\PlatformBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A company's payments in the panel: recorded by hand (extending its plan
 * and opening it at once), undone when recorded by mistake, and each one's
 * printable receipt.
 */
class TenantPaymentController extends Controller
{
    public function store(StoreTenantPaymentRequest $request, Tenant $tenant, PlatformBilling $billing): RedirectResponse
    {
        $payment = $billing->record($tenant, $request->validated(), $request->user('platform'));

        return to_route('platform.payments.show', $payment)->with('status', "سُجّلت الدفعة {$payment->number()} ومُدّد الاشتراك حتى {$payment->period_ends_on->toDateString()}.");
    }

    public function show(TenantPayment $payment): Response
    {
        return Inertia::render('Platform/Payments/Show', [
            'payment' => [...$payment->summary(), 'canUndo' => $payment->canBeUndone(), 'recordedBy' => $payment->recordedBy?->name],
            'undoHours' => (int) config('platform.payment_undo_hours'),
        ]);
    }

    public function undo(Request $request, TenantPayment $payment, PlatformBilling $billing): RedirectResponse
    {
        $billing->undo($payment, $request->user('platform'));

        return back()->with('status', "أُلغيت الدفعة {$payment->number()} وعادت خطة الشركة كما كانت.");
    }
}
