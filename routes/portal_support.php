<?php

use App\Http\Controllers\Subscriber\SubscriberSupportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::prefix('app/soporte')->name('app.support.')->group(function (): void {
        Route::get('/', [SubscriberSupportController::class, 'index'])->name('index');
        Route::get('/tickets/{ticket}', [SubscriberSupportController::class, 'showTicket'])->whereNumber('ticket')->name('tickets.show');
        Route::post('/tickets', [SubscriberSupportController::class, 'storeTicket'])->name('tickets.store');
        Route::post('/tickets/{ticket}/messages', [SubscriberSupportController::class, 'storeMessage'])->whereNumber('ticket')->name('tickets.messages.store');
        Route::post('/faq/{faqItem}/vote', [SubscriberSupportController::class, 'voteFaq'])->whereNumber('faqItem')->name('faq.vote');
    });

    foreach (['erp', 'subscriber'] as $entry) {
        Route::prefix($entry.'/support')->name($entry.'.support.')->group(function (): void {
            Route::get('/', fn () => redirect()->route('app.support.index'))->name('index');
            Route::get('/tickets/{ticket}', fn (string $ticket) => redirect()->route('app.support.tickets.show', $ticket))
                ->whereNumber('ticket')->name('tickets.show');

            // Keep pre-existing forms functional when a client still has an old page open.
            Route::post('/tickets', [SubscriberSupportController::class, 'storeTicket'])->name('tickets.store');
            Route::post('/tickets/{ticket}/messages', [SubscriberSupportController::class, 'storeMessage'])->whereNumber('ticket')->name('tickets.messages.store');
            Route::post('/faq/{faqItem}/vote', [SubscriberSupportController::class, 'voteFaq'])->whereNumber('faqItem')->name('faq.vote');
        });
    }
});
