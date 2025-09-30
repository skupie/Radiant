<?php

namespace App\Livewire\Deposits;

use App\Models\Deposit;
use App\Models\Member;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class DepositManager extends Component
{
    use WithPagination;

    public $depositId = null;
    public $memberId = null;
    public $filterYear = null;
    public $year = null;
    public $month = null;
    public string $type = 'cash';
    public ?string $notes = null;
    public ?string $deposited_at = null;
    public $base_amount;

    public bool $showDeleteModal = false;
    public $depositIdBeingDeleted = null;

    public array $types = ['cash', 'bkash', 'bank', 'due'];

    public function mount(): void
    {
        if (! auth()->user()->isAdmin()) {
            throw new AuthorizationException();
        }

        $now = Carbon::now();
        $this->year = $this->year ?? $now->year;
        $this->month = $this->month ?? $now->month;
        $this->deposited_at = $now->format('Y-m-d\TH:i');
    }

    public function updatedMemberId($value): void
    {
        $this->memberId = $value !== '' ? (int) $value : null;

        if ($this->memberId) {
            $now = Carbon::now();
            $this->year = $this->filterYear ?? $now->year;
            if ($this->depositId === null) {
                $this->month = null;
            }
        }

        $this->resetPageState($this->memberId === null);
        $this->resetPage();
    }

    public function updatedFilterYear($value): void
    {
        $this->filterYear = $value !== '' ? (int) $value : null;

        if ($this->filterYear) {
            $this->year = $this->filterYear;
        }

        $this->resetErrorBag();
        $this->resetPage();
    }


    public function saveDeposit(): void
    {
        $this->validate($this->rules());

        $member = Member::findOrFail($this->memberId);

        DB::transaction(function () use ($member) {
            $payload = [
                'member_id' => $member->id,
                'year' => (int) $this->year,
                'month' => (int) $this->month,
                'base_amount' => (float) $this->base_amount,
                'total_amount' => $this->calculateTotalAmount($member),
                'type' => $this->type,
                'deposited_at' => Carbon::parse($this->deposited_at ?? now()),
                'notes' => $this->notes,
            ];

            if ($this->depositId) {
                $deposit = Deposit::lockForUpdate()->findOrFail($this->depositId);
                $deposit->update($payload);
            } else {
                $deposit = Deposit::create($payload);
                $this->depositId = $deposit->id;
            }
        });

        $this->dispatch('deposit-saved');
        $this->resetForm();
    }

    public function editDeposit(int $depositId): void
    {
        $deposit = Deposit::with('member')->findOrFail($depositId);

        $this->depositId = $deposit->id;
        $this->memberId = $deposit->member_id;
        $this->year = $deposit->year;
        $this->month = $deposit->month;
        $this->type = $deposit->type;
        $this->notes = $deposit->notes;
        $this->base_amount = $deposit->base_amount;
        $this->deposited_at = optional($deposit->deposited_at)->format('Y-m-d\TH:i');
    }

    public function confirmDeletion(int $depositId): void
    {
        $this->depositIdBeingDeleted = $depositId;
        $this->showDeleteModal = true;
    }

    public function deleteDeposit(): void
    {
        if (! $this->depositIdBeingDeleted) {
            return;
        }

        Deposit::findOrFail($this->depositIdBeingDeleted)->delete();

        if ($this->depositId === $this->depositIdBeingDeleted) {
            $this->resetForm();
        }

        $this->resetPage();

        $this->depositIdBeingDeleted = null;
        $this->showDeleteModal = false;
        $this->dispatch('deposit-deleted');
    }

    public function resetForm(): void
    {
        $now = Carbon::now();

        $this->depositId = null;
        $this->base_amount = null;
        $this->notes = null;
        $this->depositIdBeingDeleted = null;
        $this->showDeleteModal = false;

        $this->type = 'cash';
        $this->deposited_at = $now->format('Y-m-d\TH:i');
        $this->year = $this->filterYear ?? $now->year;
        $this->month = null;

        $this->resetErrorBag();
    }

    public function render()
    {
        $members = Member::orderBy('full_name')->get(['id', 'full_name', 'share']);

        $depositsQuery = Deposit::with('member')
            ->when($this->memberId, fn ($query) => $query->where('member_id', $this->memberId))
            ->when($this->filterYear, fn ($query) => $query->where('year', $this->filterYear))
            ->orderByDesc('year')
            ->orderByDesc('month');

        $deposits = $depositsQuery->paginate(12);

        $availableYears = Deposit::query()
            ->when($this->memberId, fn ($query) => $query->where('member_id', $this->memberId))
            ->select('year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->all();

        return view('livewire.deposits.deposit-manager', [
            'members' => $members,
            'deposits' => $deposits,
            'availableYears' => $availableYears,
        ])->layout('layouts.app');
    }

    protected function rules(): array
    {
        $uniqueRule = Rule::unique('deposits')
            ->where('member_id', $this->memberId)
            ->where('year', $this->year)
            ->where('month', $this->month);

        if ($this->depositId) {
            $uniqueRule = $uniqueRule->ignore($this->depositId);
        }

        return [
            'memberId' => ['required', 'exists:members,id'],
            'year' => ['required', 'integer', 'min:2000', 'max:' . (int) Carbon::now()->addYears(1)->year],
            'month' => ['required', 'integer', 'min:1', 'max:14', $uniqueRule],
            'base_amount' => ['required', 'numeric', 'min:0.01'],
            'type' => ['required', Rule::in($this->types)],
            'deposited_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function resetPageState(bool $resetFilterYear = true): void
    {
        if ($resetFilterYear) {
            $this->filterYear = null;
        }

        $this->resetErrorBag();
    }

    public function monthLabel($month): string
    {
        $month = (int) $month;

        return match ($month) {
            13 => __('Yearly Premium 1'),
            14 => __('Yearly Premium 2'),
            default => Carbon::create(null, max(1, min(12, $month)), 1)->format('F'),
        };
    }

    protected function calculateTotalAmount(Member $member): float
    {
        $base = (float) $this->base_amount;
        $multiplier = max(1, (int) $member->share);

        return $base * $multiplier;
    }
}
