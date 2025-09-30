<?php

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Member extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'user_id',
        'image',
        'full_name',
        'nid',
        'email',
        'mobile_number',
        'nominee_name',
        'nominee_nid',
        'nominee_photo',
        'share',
    ];

    /**
     * Member owner.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Deposits belonging to the member.
     */
    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class);
    }

    /**
     * Calculate due months and totals for the member.
     */
    public function dueSummary(?int $year = null, ?Collection $deposits = null): array
    {
        $now = Carbon::now();

        $depositsCollection = $deposits
            ? $deposits->filter(fn ($deposit) => $deposit->month >= 1 && $deposit->month <= 12 && ($year === null || $deposit->year === $year))
            : $this->deposits()
                ->whereBetween('month', [1, 12])
                ->when($year, fn ($query) => $query->where('year', $year))
                ->get();

        $grouped = $depositsCollection->groupBy(function ($deposit) {
            return sprintf('%d-%02d', $deposit->year, $deposit->month);
        });

        if ($year !== null) {
            $startYear = $endYear = $year;
        } else {
            $potentialStartYears = collect([
                $this->created_at?->year,
                $depositsCollection->min('year'),
            ])->filter();

            $startYear = $potentialStartYears->isNotEmpty() ? (int) $potentialStartYears->min() : (int) $now->year;
            $startYear = min($startYear, (int) $now->year);
            $endYear = (int) $now->year;
        }

        $dueMonths = [];
        $total = 0.0;

        for ($currentYear = $startYear; $currentYear <= $endYear; $currentYear++) {
            if ($currentYear > $now->year) {
                break;
            }

            $firstMonth = 1;
            if ($this->created_at && $currentYear === (int) $this->created_at->year) {
                $firstMonth = max($firstMonth, (int) $this->created_at->month);
            }

            $lastMonth = 12;
            if ($currentYear === (int) $now->year) {
                $lastMonth = min($lastMonth, (int) $now->month);
            }

            if ($lastMonth < $firstMonth) {
                continue;
            }

            for ($month = $firstMonth; $month <= $lastMonth; $month++) {
                if ($month === 13 || $month === 14) {
                    continue;
                }

                $key = sprintf('%d-%02d', $currentYear, $month);

                if ($grouped->has($key)) {
                    continue;
                }

                $baseAmount = $this->dueBaseAmountFor($currentYear, $month);
                $amount = $baseAmount * max(1, (int) $this->share);
                $dueMonths[] = [
                    'year' => $currentYear,
                    'month' => $month,
                    'base_amount' => (float) $baseAmount,
                    'amount' => (float) $amount,
                ];
                $total += $amount;
            }
        }

        return [
            'total' => $total,
            'months' => $dueMonths,
        ];
    }

    protected function dueBaseAmountFor(int $year, int $month): float
    {
        if ($year < 2025) {
            return 2000.0;
        }

        if ($year === 2025 && $month < 5) {
            return 2000.0;
        }

        return 3000.0;
    }
}
