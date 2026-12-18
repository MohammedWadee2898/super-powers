<?php

namespace App\Support\Readings;

use App\Models\Subscription;
use App\Models\User;
use App\Notifications\ActionCompleted;
use App\Support\Queries\ReadingSheetQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Approving weekly readings from the sheet, on the website and in the app
 * (ApproveMeterReadingsRequest): the ticked readings, or `all` pending
 * readings of the sheet's week matching its search and filters. An unusual
 * reading is only approved when ticked on its own and confirmed, never as
 * part of "all".
 */
class ApproveMeterReadings
{
    /**
     * @param  Builder<Subscription>|null  $sheet  the subscriptions "all" covers, when not the website sheet's search and filters
     * @return array{approved: int, held_back: int}
     *
     * @throws ValidationException when nothing could be approved
     */
    public static function handle(Request $request, User $actor, ?Builder $sheet = null): array
    {
        $week = fn (): string => ReadingWeeks::weekStartFor($request->date('week'), ReadingSheetQuery::sheetBranchId($request, $actor))->toDateString();
        $query = match (true) {
            ! $request->boolean('all') => ReadingSheetQuery::pendingReadings($actor)->whereKey($request->input('reading_ids')),
            $sheet !== null => ReadingSheetQuery::pendingReadings($actor)->whereWeek('=', $week())->whereIn('subscription_id', (clone $sheet)->reorder()->select('subscriptions.id')),
            default => ReadingSheetQuery::pendingInSheet($request, $actor, $week()),
        };

        $confirmUnusual = ! $request->boolean('all') && $request->boolean('confirm_unusual');
        $approved = $heldBack = 0;
        $query->with('subscription')->chunkById(200, function (Collection $readings) use ($actor, $confirmUnusual, &$approved, &$heldBack): void {
            foreach ($readings as $reading) {
                if (ApproveReading::handle($reading, $actor, $confirmUnusual)) {
                    $approved++;
                } elseif (ReadingConsumption::isUnusual($reading) && ! $confirmUnusual) {
                    $heldBack++;
                }
            }
        });

        if ($approved === 0) {
            throw ValidationException::withMessages(['reading_ids' => $heldBack > 0
                ? __('The chosen readings use far more than usual; check them, then tick and approve them once confirmed.')
                : __('No readings in your selection await approval.')]);
        }

        // After the save committed: a failing bell line is reported, never a 5xx that the app would send again.
        rescue(fn () => $actor->notify(new ActionCompleted('meter-readings-approved', __('Readings: :count', ['count' => $approved]))));

        return ['approved' => $approved, 'held_back' => $heldBack];
    }
}
