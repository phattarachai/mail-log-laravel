<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Phattarachai\MailLogLaravel\Http\Controllers\TrackingController;

Route::prefix((string) config('mail-log.tracking.path', 'mail-log/t'))
    ->middleware(config('mail-log.tracking.middleware', ['throttle:120,1']))
    ->name('mail-log.track.')
    ->group(function (): void {
        Route::get('/{token}/open.gif', [TrackingController::class, 'open'])->name('open');
        Route::get('/{token}/click', [TrackingController::class, 'click'])->name('click');
    });
