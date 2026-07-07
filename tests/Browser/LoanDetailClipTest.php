<?php

use App\Models\Loan;
use App\Models\User;

/**
 * The docked flyout is `position: fixed`; the loan grid gets a right-padding
 * (`lg:pr-[34rem]`) so its cards never sit underneath it. These tests guard
 * both halves of that contract: no overlap while open, padding gone once closed.
 */
function openLoanDetailFlyout(User $user, Loan $target)
{
    test()->actingAs($user);

    $page = visit('/loans');
    $page->resize(1280, 900);

    $page->assertSee('Clip Target')
        ->click("[wire\\:key=\"loan-{$target->id}\"]")
        ->assertSee('No payments yet')
        ->assertNoJavascriptErrors();

    return $page;
}

test('loan grid does not clip under the detail flyout at 1280px', function () {
    $user = User::factory()->create();
    // Enough loans to fill all three grid columns on the right edge.
    Loan::factory()->for($user)->count(6)->create();
    $target = Loan::factory()->for($user)->create(['contact_name' => 'Clip Target']);

    $page = openLoanDetailFlyout($user, $target);
    $page->screenshot();

    // The widest card's right edge must sit left of the flyout's left edge.
    $overlap = $page->script(<<<'JS'
        (() => {
            const flyout = document.querySelector('dialog[open], [role="dialog"]');
            const flyoutLeft = flyout.getBoundingClientRect().left;
            const cardRight = Math.max(...[...document.querySelectorAll('[wire\\:key^="loan-"]')]
                .map(el => el.getBoundingClientRect().right));
            return cardRight - flyoutLeft;
        })()
    JS);

    expect($overlap)->toBeLessThanOrEqual(1.0);
})->skip(fn () => ! function_exists('visit'), 'Browser testing not available.');

test('closing the flyout with Escape restores the grid to full width', function () {
    $user = User::factory()->create();
    $target = Loan::factory()->for($user)->create(['contact_name' => 'Clip Target']);

    $page = openLoanDetailFlyout($user, $target);

    // Close via the real user path (ESC), not the JS API, to prove Flux's
    // native `close` event resets the grid padding on every close path.
    $page->keys('dialog[open]', ['Escape'])
        ->assertDontSee('No payments yet');

    $stillPadded = $page->script(
        "document.querySelector('.space-y-4').className.includes('lg:pr-[34rem]')"
    );

    expect($stillPadded)->toBeFalse();
})->skip(fn () => ! function_exists('visit'), 'Browser testing not available.');
