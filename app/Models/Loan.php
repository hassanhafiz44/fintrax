<?php

namespace App\Models;

use App\Observers\LoanObserver;
use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $status
 * @property Carbon|null $loaned_at
 * @property Carbon|null $due_date
 * @property string $amount
 * @property string $remaining
 * @property-read int $progressPercent
 */
#[ObservedBy(LoanObserver::class)]
class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'loaned_at' => 'date',
            'due_date' => 'date',
            'amount' => 'decimal:2',
            'remaining' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<LoanPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class);
    }

    /** @return HasMany<LoanDateExtension, $this> */
    public function dateExtensions(): HasMany
    {
        return $this->hasMany(LoanDateExtension::class)->latest('extended_at');
    }

    public function isOverdue(): bool
    {
        return $this->status === 'active' && $this->due_date !== null && $this->due_date->isPast();
    }

    /**
     * Percentage of the loan that has been paid back, clamped to 0–100.
     *
     * @return Attribute<int<0, 100>, never>
     */
    protected function progressPercent(): Attribute
    {
        return Attribute::get(function (): int {
            $amount = (float) $this->amount;

            if ($amount <= 0) {
                return 0;
            }

            $paid = $amount - (float) $this->remaining;

            return max(0, min(100, (int) (($paid / $amount) * 100)));
        });
    }

    /**
     * The most recent payment by paid_at, breaking ties by id (matching the
     * app's stable-sort convention). Uses the loaded payments relation when
     * available to avoid an extra query.
     */
    public function lastPayment(): ?LoanPayment
    {
        $this->loadMissing('payments');

        return $this->payments
            ->sortBy([['paid_at', 'asc'], ['id', 'asc']])
            ->last();
    }
}
