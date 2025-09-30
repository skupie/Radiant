<?php

namespace App\Exports;

use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class MemberDepositsExport implements FromCollection, WithHeadings, ShouldAutoSize
{
    public function __construct(
        protected Member $member,
        protected ?int $year = null,
    ) {}

    public function collection(): Collection
    {
        return $this->member
            ->deposits()
            ->when($this->year, fn ($query) => $query->where('year', $this->year))
            ->orderBy('year')
            ->orderBy('month')
            ->get()
            ->map(function ($deposit) {
                $monthName = Carbon::create()->month($deposit->month)->format('F');

                return collect([
                    'Member' => $this->member->full_name,
                    'Year' => $deposit->year,
                    'Month' => $monthName,
                    'Share Count' => $this->member->share,
                    'Base Amount' => number_format((float) $deposit->base_amount, 2, '.', ''),
                    'Total Amount' => number_format((float) $deposit->total_amount, 2, '.', ''),
                    'Deposit Type' => ucfirst($deposit->type),
                    'Deposited At' => optional($deposit->deposited_at)->format('Y-m-d H:i:s'),
                ]);
            });
    }

    public function headings(): array
    {
        return [
            'Member',
            'Year',
            'Month',
            'Share Count',
            'Base Amount',
            'Total Amount',
            'Deposit Type',
            'Deposited At',
        ];
    }
}
