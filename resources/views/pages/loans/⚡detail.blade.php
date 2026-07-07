<?php

use App\Models\Loan;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public ?int $loanId = null;

    public bool $showing = false;

    #[On('open-loan-detail')]
    public function open(int $loanId): void
    {
        // Scoping to the current user's loans is the authorization guard here:
        // a non-owner hits ModelNotFoundException rather than seeing the loan.
        auth()->user()->loans()->findOrFail($loanId);

        $this->loanId = $loanId;
        $this->showing = true;

        $this->dispatch('loan-detail-opened');
    }

    #[Computed]
    public function loan(): ?Loan
    {
        if ($this->loanId === null) {
            return null;
        }

        // Return null (not throw) if the loan vanished while the flyout was
        // open — a subsequent refresh() re-render then empties gracefully
        // instead of surfacing a 500.
        return auth()->user()->loans()
            ->with(['payments', 'dateExtensions', 'account'])
            ->find($this->loanId);
    }

    /**
     * Payment rows for display, newest → oldest, each carrying the loan's
     * running balance after that payment was applied.
     *
     * @return Collection<int, array{id: int, amount: float, paid_at: \Illuminate\Support\Carbon, note: ?string, account: ?string, balance: float}>
     */
    #[Computed]
    public function paymentRows(): Collection
    {
        $loan = $this->loan;

        if ($loan === null) {
            return collect();
        }

        $running = (float) $loan->amount;

        return $loan->payments
            ->sortBy([['paid_at', 'asc'], ['id', 'asc']])
            ->values()
            ->map(function ($payment) use (&$running): array {
                $running -= (float) $payment->amount;

                return [
                    'id' => $payment->id,
                    'amount' => (float) $payment->amount,
                    'paid_at' => $payment->paid_at,
                    'note' => $payment->note,
                    'account' => $payment->account?->name,
                    'balance' => round($running, 2),
                ];
            })
            ->reverse()
            ->values();
    }

    #[On('loan-saved')]
    #[On('loan-payment-saved')]
    public function refresh(): void
    {
        unset($this->loan, $this->paymentRows);
    }
}; ?>

<flux:modal name="loan-detail-modal" wire:model.self="showing" variant="flyout" class="max-w-lg" x-on:close="$dispatch('loan-detail-closed')">
    @if ($this->loan)
        <div class="space-y-6">
            <div class="flex items-center justify-between pr-8">
                <flux:heading size="lg">{{ $this->loan->contact_name }}</flux:heading>
                <flux:badge size="sm" :color="$this->loan->direction === 'lent' ? 'blue' : 'amber'">
                    {{ __(ucfirst($this->loan->direction)) }}
                </flux:badge>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <flux:text class="text-sm">
                        {{ number_format($this->loan->remaining, 2) }}
                        {{ __('of :amount', ['amount' => number_format($this->loan->amount, 2)]) }}
                    </flux:text>
                    <flux:text class="text-sm font-medium">{{ $this->loan->progressPercent }}%</flux:text>
                </div>
                <flux:progress :value="$this->loan->progressPercent" />
            </div>

            <div class="space-y-2">
                <flux:heading size="sm">{{ __('Payments') }}</flux:heading>

                @forelse ($this->paymentRows as $row)
                    <div class="flex items-start justify-between border-t border-zinc-200 pt-2 dark:border-zinc-700" wire:key="payment-{{ $row['id'] }}">
                        <div>
                            <flux:text class="font-medium">{{ number_format($row['amount'], 2) }}</flux:text>
                            <flux:text class="text-xs">
                                {{ $row['paid_at']->format('d M Y') }}
                                @if ($row['account'])
                                    · {{ $row['account'] }}
                                @endif
                            </flux:text>
                            @if ($row['note'])
                                <flux:text class="text-xs">{{ $row['note'] }}</flux:text>
                            @endif
                        </div>
                        <flux:text class="text-xs">
                            {{ __('Balance: :balance', ['balance' => number_format($row['balance'], 2)]) }}
                        </flux:text>
                    </div>
                @empty
                    <flux:text class="text-sm">{{ __('No payments yet') }}</flux:text>
                @endforelse
            </div>

            @if ($this->loan->dateExtensions->isNotEmpty())
                <div class="space-y-2">
                    <flux:heading size="sm">{{ __('Date extensions') }}</flux:heading>
                    @foreach ($this->loan->dateExtensions as $extension)
                        <flux:text class="text-xs" wire:key="detail-extension-{{ $extension->id }}">
                            {{ $extension->previous_due_date?->format('d M') ?? __('No date') }}
                            →
                            {{ $extension->new_due_date->format('d M Y') }}
                            @if ($extension->reason)
                                — "{{ $extension->reason }}"
                            @else
                                ({{ __('no reason given') }})
                            @endif
                        </flux:text>
                    @endforeach
                </div>
            @endif

            @if ($this->loan->status === 'active')
                <div class="flex gap-2">
                    <flux:button size="sm" variant="primary" wire:click="$dispatch('open-loan-payment-form', { loanId: {{ $this->loan->id }} })">
                        {{ __('Log payment') }}
                    </flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="$dispatch('open-loan-extend-form', { loanId: {{ $this->loan->id }} })">
                        {{ __('Extend') }}
                    </flux:button>
                </div>
            @endif
        </div>
    @endif
</flux:modal>
