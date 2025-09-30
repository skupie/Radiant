<?php

namespace App\Http\Controllers;

use App\Exports\AllMembersExport;
use App\Exports\MemberDepositsExport;
use App\Models\Member;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class MemberReportController extends Controller
{
    public function exportPdf(Request $request, Member $member)
    {
        $this->authorize('viewReports', $member);

        $year = $request->integer('year');

        $deposits = $member->deposits()
            ->when($year, fn ($query) => $query->where('year', $year))
            ->orderBy('year')
            ->orderBy('month')
            ->get();

        $total = $deposits->sum('total_amount');

        $pdf = Pdf::loadView('reports.member-deposits', [
            'member' => $member,
            'deposits' => $deposits,
            'year' => $year,
            'total' => $total,
        ]);

        $fileName = Str::slug($member->full_name.'-deposits') . '.pdf';

        return $pdf->download($fileName);
    }

    public function exportExcel(Request $request, Member $member)
    {
        $this->authorize('viewReports', $member);

        $year = $request->integer('year');
        $fileName = Str::slug($member->full_name.'-deposits') . '.xlsx';

        return Excel::download(new MemberDepositsExport($member, $year), $fileName);
    }

    public function exportAllPdf(Request $request)
    {
        $this->authorize('viewAny', Member::class);

        $members = Member::withCount('deposits')
            ->withSum('deposits as total_deposited', 'total_amount')
            ->orderBy('full_name')
            ->get();

        $pdf = Pdf::loadView('reports.members-summary', [
            'members' => $members,
        ]);

        return $pdf->download('members-summary.pdf');
    }

    public function exportAllExcel(Request $request)
    {
        $this->authorize('viewAny', Member::class);

        return Excel::download(new AllMembersExport(), 'members-summary.xlsx');
    }
}
