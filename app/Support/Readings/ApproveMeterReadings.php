<?php

namespace App\Support\Readings;

use App\Models\User;
use App\Notifications\ActionCompleted;
use App\Support\Queries\ReadingSheetQuery;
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
     * @return array{approved: int, held_back: int}
     *
     * @throws ValidationException when nothing could be approved
     */
    public static function handle(Request $request, User $actor): array
    {
        $query = $request->boolean('all')
            ? ReadingSheetQuery::pendingInSheet($request, $actor, ReadingWeeks::weekStartFor($request->date('week'), ReadingSheetQuery::sheetBranchId($request, $actor))->toDateString())
            : ReadingSheetQuery::pendingReadings($actor)->whereKey($request->input('reading_ids'));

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
                ? 'القراءات المختارة استهلاكها أعلى بكثير من المعتاد؛ راجعها، ثم حدّدها واعتمدها بعد تأكيدها.'
                : 'لا توجد قراءات بانتظار الاعتماد ضمن اختيارك.']);
        }

        $actor->notify(new ActionCompleted('meter-readings-approved', "عدد القراءات: {$approved}"));

        return ['approved' => $approved, 'held_back' => $heldBack];
    }
}
