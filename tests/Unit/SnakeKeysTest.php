<?php

namespace Tests\Unit;

use App\Support\Api\SnakeKeys;
use PHPUnit\Framework\TestCase;

class SnakeKeysTest extends TestCase
{
    public function test_only_camel_case_keys_change_at_every_level(): void
    {
        $this->assertSame(
            ['charges_total' => '1.00', 'totals' => ['ILS' => '2.00', 'non_cash' => '0.00'], 'rows' => [['last_payment_days' => 3]], 'by_branch' => null, 30 => 'x', 'name' => 'nonCash'],
            SnakeKeys::of(['chargesTotal' => '1.00', 'totals' => ['ILS' => '2.00', 'nonCash' => '0.00'], 'rows' => [['lastPaymentDays' => 3]], 'byBranch' => null, 30 => 'x', 'name' => 'nonCash']),
        );
    }
}
