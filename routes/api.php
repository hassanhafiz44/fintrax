<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetLinkController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Api\V1\BudgetController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\LoanController;
use App\Http\Controllers\Api\V1\LoanExtensionController;
use App\Http\Controllers\Api\V1\LoanPaymentController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Middleware\EnsureApiEmailVerified;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('register', [RegisterController::class, 'store'])
            ->middleware('throttle:5,1')->name('register');
        Route::post('login', [LoginController::class, 'store'])
            ->middleware('throttle:5,1')->name('login');
        Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
            ->middleware('throttle:5,1')->name('forgot-password');

        Route::post('two-factor', [TwoFactorChallengeController::class, 'store'])
            ->middleware(['auth:sanctum', 'ability:two-factor-challenge', 'throttle:5,1'])
            ->name('two-factor');

        Route::middleware(['auth:sanctum', 'ability:access-api'])->group(function () {
            Route::get('me', MeController::class)->name('me');
            Route::post('logout', LogoutController::class)->name('logout');
            Route::post('verification/resend', [EmailVerificationNotificationController::class, 'store'])
                ->middleware('throttle:5,1')->name('verification.resend');
        });
    });

    Route::middleware(['auth:sanctum', 'ability:access-api', EnsureApiEmailVerified::class])->group(function () {
        Route::apiResource('accounts', AccountController::class);
        Route::apiResource('categories', CategoryController::class)->except(['show']);
        Route::apiResource('transactions', TransactionController::class);
        Route::apiResource('loans', LoanController::class);
        Route::post('loans/{loan}/payments', LoanPaymentController::class)->name('loans.payments.store');
        Route::post('loans/{loan}/extensions', LoanExtensionController::class)->name('loans.extensions.store');
        Route::apiResource('budgets', BudgetController::class);
        Route::get('dashboard', DashboardController::class)->name('dashboard');
    });
});
