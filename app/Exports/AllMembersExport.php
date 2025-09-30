<?php

namespace App\Exports;

use App\Models\Member;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class AllMembersExport implements FromCollection, WithHeadings, ShouldAutoSize
{
    public function collection(): Collection
    {
        return Member::withCount('deposits')
            ->withSum('deposits as total_deposited', 'total_amount')
            ->orderBy('full_name')
            ->get()
            ->map(function (Member $member) {
                return [
                    'Member Name' => $member->full_name,
                    'Member Email' => $member->email,
                    'Member NID' => $member->nid,
                    'Mobile Number' => $member->mobile_number,
                    'Share Count' => $member->share,
                    'Nominee Name' => $member->nominee_name,
                    'Nominee NID' => $member->nominee_nid,
                    'Total Deposits' => number_format((float) ($member->total_deposited ?? 0), 2, '.', ''),
                    'Deposit Entries' => $member->deposits_count,
                    'Created At' => optional($member->created_at)->format('Y-m-d H:i:s'),
                ];
            });
    }

    public function headings(): array
    {
        return [
            'Member Name',
            'Member Email',
            'Member NID',
            'Mobile Number',
            'Share Count',
            'Nominee Name',
            'Nominee NID',
            'Total Deposits',
            'Deposit Entries',
            'Created At',
        ];
    }
}
