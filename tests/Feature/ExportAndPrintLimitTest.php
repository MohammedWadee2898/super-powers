<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * The website's exports and print pages are limited per user, so one
 * account (or a stolen session) cannot loop them to load the database.
 */
class ExportAndPrintLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_reports_csv_is_limited_per_user(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $other = User::factory()->superAdmin()->create();

        foreach (range(1, 30) as $export) {
            $this->actingAs($superAdmin)->get(route('reports.export'))->assertOk();
        }

        $this->actingAs($superAdmin)->get(route('reports.export'))->assertTooManyRequests();
        $this->actingAs($other)->get(route('reports.export'))->assertOk();
    }

    #[TestWith(['reading-cycles.print'])]
    #[TestWith(['subscriptions.statement.print'])]
    #[TestWith(['meter-boxes.subscriptions.print'])]
    public function test_print_pages_are_limited(string $name): void
    {
        $this->assertContains('throttle:60,1,prints', Route::getRoutes()->getByName($name)->gatherMiddleware());
    }
}
