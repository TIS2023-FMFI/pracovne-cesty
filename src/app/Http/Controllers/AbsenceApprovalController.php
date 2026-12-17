<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApproveAbsencesRequest;
use App\Services\AbsenceApproval;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** The page where the head of the department approves the absences of trips; the daily mail leads to it. */
class AbsenceApprovalController extends Controller
{
    public function __construct(private readonly AbsenceApproval $approval) {}

    public function index(): View
    {
        return view('absences.index', ['trips' => $this->approval->waiting()]);
    }

    public function approve(ApproveAbsencesRequest $request): RedirectResponse
    {
        $seen = count($request->trips());
        $approved = $this->approval->approve($request->trips(), $request->user());

        return redirect()->route('absences.index')->with('message', self::outcome($approved, $seen));
    }

    /** A trip changed since the page was loaded stays unapproved; the approver has to know to look at it again. */
    private static function outcome(int $approved, int $seen): string
    {
        return match (true) {
            $approved === 0 => __('Tieto cesty už na schválenie nečakajú alebo sa medzitým zmenili.'),
            $approved < $seen => __('Schválené cesty: :approved z :seen. Ostatné sa medzitým zmenili alebo už nečakajú, pozrite si ich znova.', ['approved' => $approved, 'seen' => $seen]),
            default => __('Neprítomnosť bola schválená. Počet ciest: :count.', ['count' => $approved]),
        };
    }
}
