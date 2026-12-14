<?php

namespace App\Models;

use App\Enums\SignupRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A company's request to join, sent from the landing page, worked through
 * in the panel's inbox: new, contacted, converted into a company, or rejected.
 *
 * @property SignupRequestStatus $status
 */
#[Fillable(['company_name', 'contact_name', 'phone', 'subscriber_count', 'plan_id', 'note', 'ip_address'])]
class SignupRequest extends Model
{
    use CentralConnection;

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return [
            'status' => SignupRequestStatus::class,
            'subscriber_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
