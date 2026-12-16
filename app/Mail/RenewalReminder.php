<?php

namespace App\Mail;

use App\Models\Tenant;
use App\Support\Platform\CompanyLifecycle;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A company's reminder that its trial or plan ends soon, sent to the email
 * the platform keeps for it (platform:send-reminders).
 */
class RenewalReminder extends Mailable
{
    /**
     * @param  array{ends_on: string, days_left: int, state: string, on_trial: bool, grace_ends_on: string}  $subscription
     */
    public function __construct(public Tenant $tenant, public array $subscription) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "تذكير: اشتراك {$this->tenant->name} في Super Powers ينتهي ".CompanyLifecycle::inDays($this->subscription['days_left']));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.renewal-reminder', with: ['companyName' => $this->tenant->name, 'when' => CompanyLifecycle::inDays($this->subscription['days_left'])]);
    }
}
