<?php

namespace App\Support\Navigation;

/**
 * SEAM FOR PHASE 2 (plans and billing): which plan features the company
 * has. Until the plans exist (app/Support/Plans, owned by Phase 2) every
 * feature is on. Phase 2 replaces this class's body, or binds its own
 * class in its place, and API v2 (`GET /me`, the screens, the
 * `v2.feature:<key>` route middleware) follows without other changes.
 *
 * The keys are those proposed in docs/saas/api-v2/SCREENS.md.
 */
class PlanFeatures
{
    /** @var list<string> */
    public const KEYS = [
        'mobile_app', 'field_readings', 'reading_distribution', 'field_collections', 'split_payments',
        'sms_messaging', 'cash_boxes', 'dashboard', 'advanced_reports', 'financial_audit', 'disconnections', 'multi_branch',
    ];

    public function enabled(string $feature): bool
    {
        return in_array($feature, self::KEYS, true);
    }

    /**
     * The plan as `GET /me` sends it.
     *
     * @return array{name: ?string, features: list<string>, limits: array<string, ?int>, status: string, ends_at: ?string}
     */
    public function plan(): array
    {
        return [
            'name' => null,
            'features' => array_values(array_filter(self::KEYS, fn (string $feature): bool => $this->enabled($feature))),
            'limits' => [],
            'status' => 'active',
            'ends_at' => null,
        ];
    }
}
