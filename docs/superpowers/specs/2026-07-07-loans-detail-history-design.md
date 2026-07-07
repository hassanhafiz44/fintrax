# Loans Page Enhancement — Payment History & Richer Cards

**Date:** 2026-07-07
**Branch:** `feature/loans-detail-history`

## Problem

The loans page (`pages::loans.index`) shows only the loan amount and remaining
balance per card. Users cannot see payment history — how much was returned, when,
with what note, or from which account. There is no way to review a loan's timeline.

## Goal

- Enrich each loan card with a progress bar and last-payment summary.
- Add a detail modal (slide-over) that shows the full payment timeline with a
  running balance, plus the loan's date-extension history and quick actions.

## Scope

In scope:
- Loan card enhancements on the existing index component.
- A new `pages::loans.detail` single-file component (slide-over modal).
- Two computed helpers on the `Loan` model.
- Feature/unit tests for all of the above.

Out of scope:
- New routes or a dedicated detail page (modal only).
- Changes to how payments/extensions are created (existing form components stay).
- Multi-currency, exports, or charts.

## Card Enhancements — `resources/views/pages/loans/⚡index.blade.php`

Each loan card gains:

1. **Progress bar** — paid ÷ total amount, expressed as a percent. Loans read
   "more paid = better", so the bar is green-forward. Show the `% paid` label.
2. **Last payment line** — most recent payment as "Last: 2,000 on 12 Jun"
   (amount + `paid_at`). Hidden when the loan has no payments.
3. **Clickable card** — clicking the card body dispatches
   `open-loan-detail` with `{ loanId }`. Existing action buttons
   (Log payment / Extend / Edit / Delete) use `wire:click.stop` so they do not
   also trigger the detail modal.
4. **Extensions block moves out** of the card into the detail modal to declutter
   the grid.

The `payments` relation is already eager-loaded in the index computed query, so
last-payment and progress are derived from the loaded collection — no extra query.

## New Component — `pages::loans.detail`

Native Livewire 4 SFC (`--sfc --emoji=true`), rendered as a `flux:modal` in
slide-over variant, embedded once in the index view via
`<livewire:pages::loans.detail />`. Follows the existing loan modal pattern
(form, payment, extend).

### State & lifecycle
- `#[Locked] public ?int $loanId = null;`
- `public bool $showing = false;`
- `#[On('open-loan-detail')] open(int $loanId)` — sets `loanId`, `showing = true`.
- `#[On('loan-payment-saved')]` and `#[On('loan-extended')]` — bust the computed
  cache so the timeline reflects new payments/extensions while the modal stays open.
  (If the actual event name for extensions differs in the codebase, use that name;
  verify against the extend form component during implementation.)

### Data loading — `#[Computed] loan()`
- `auth()->user()->loans()->with(['payments', 'dateExtensions', 'account'])->findOrFail($this->loanId)`
  when `loanId` is set; returns null otherwise.
- User-scoping via `auth()->user()->loans()` provides authorization implicitly
  (a non-owner gets a 404 from `findOrFail`); also call `$this->authorize('view', $loan)`
  to match the app's explicit-authorize convention.
- Payments sorted **oldest → newest** by `paid_at` then `id` (stable tie-break,
  matching the transactions-sort convention) for running-balance computation.

### Running balance
- Computed in PHP from the loaded payments collection (no query).
- Iterate oldest → newest, cumulative sum of payment amounts; running balance
  after payment N = `loan.amount − cumulative_paid_through_N`.
- Displayed newest → oldest (reverse), so the most recent payment sits on top.

### Modal contents
1. **Header** — contact name, direction badge (lent/borrowed), status badge.
2. **Progress** — the same progress bar as the card + `remaining of amount` text.
3. **Payment timeline** — one row per payment (newest first): amount, `paid_at`
   date, note, account paid from, and running balance after that payment. Empty
   state ("No payments yet") when none.
4. **Extensions history** — moved from the card: `previous_due_date → new_due_date`
   with reason, one row per extension. Hidden when none.
5. **Footer actions** (active loans only) — Log payment
   (`$dispatch('open-loan-payment-form', { loanId })`) and Extend
   (`$dispatch('open-loan-extend-form', { loanId })`).

## Model Helpers — `app/Models/Loan.php`

Add two accessors (modern `Attribute` style, matching house convention) so Blade
stays logic-light:

- `progressPercent(): Attribute<int, never>` — `0` when `amount <= 0`; otherwise
  `min(100, (int) ((paid / amount) * 100))` where `paid = amount − remaining`.
  Clamps overpayment to 100.
- `lastPayment(): Attribute<?LoanPayment, never>` — the latest payment by
  `paid_at` then `id`, or `null`. Derived from the loaded `payments` relation
  when present to avoid an extra query.

## Testing — `tests/Feature/Livewire/` and `tests/Unit/`

**Index (`LoansIndexTest` additions):**
- Card renders progress percent and last-payment amount + date when payments exist.
- Card hides the last-payment line when there are no payments.
- Extensions no longer render on the card (moved to modal).

**Detail (`LoansDetailTest`, new):**
- Opens for the loan owner; timeline lists all payments.
- Non-owner is forbidden / gets 404 (authorization).
- Payments render newest → oldest.
- Running balance is correct across multiple payments (including a tie on
  `paid_at` broken by `id`).
- Empty-payments loan shows the empty state.
- Extensions render inside the modal.

**Model (`LoanTest` / unit):**
- `progressPercent`: 0 amount → 0; half paid → 50; fully paid → 100; overpaid → 100.
- `lastPayment`: returns the newest by `paid_at`/`id`; null when none.

## Non-Goals / Guardrails

- Free/OSS only — plain Tailwind + Flux Free (`flux:modal`, `flux:card`,
  `flux:badge`, progress bar via plain markup). No Flux Pro, no charts lib needed.
- All queries user-scoped via `auth()->user()->loans()`.
