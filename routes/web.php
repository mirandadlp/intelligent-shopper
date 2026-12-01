<?php

use App\Http\Controllers\CashbackController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\DiscoverController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\PriceAlertController;
use App\Http\Controllers\PriceHistoryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromotionalCodeController;
use App\Http\Controllers\RetailerController;
use App\Http\Controllers\SaleCalendarController;
use App\Http\Controllers\SavedFilterController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WishlistController;
use App\Http\Controllers\WishlistItemController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Wishlist items
    Route::get('/wishlist', [WishlistItemController::class, 'index'])->name('wishlist.index');
    Route::get('/wishlist/add', [WishlistItemController::class, 'create'])->name('wishlist.create');
    Route::post('/wishlist', [WishlistItemController::class, 'store'])->middleware('throttle:mutations')->name('wishlist.store');
    Route::get('/wishlist/{item}', [WishlistItemController::class, 'show'])->name('wishlist.show');
    Route::get('/wishlist/{item}/edit', [WishlistItemController::class, 'edit'])->name('wishlist.edit');
    Route::patch('/wishlist/{item}', [WishlistItemController::class, 'update'])->name('wishlist.update');
    Route::delete('/wishlist/{item}', [WishlistItemController::class, 'destroy'])->name('wishlist.destroy');
    Route::post('/wishlist/{item}/refresh', [WishlistItemController::class, 'refresh'])->middleware('throttle:refresh')->name('wishlist.refresh');
    Route::post('/wishlist/{item}/purchase', [WishlistItemController::class, 'purchase'])->name('wishlist.purchase');
    Route::post('/wishlist/{item}/monitoring', [WishlistItemController::class, 'toggleMonitoring'])->name('wishlist.monitoring');
    Route::post('/wishlist/{item}/listings', [WishlistItemController::class, 'addListing'])->middleware('throttle:lookups')->name('wishlist.listings.store');
    Route::post('/wishlist/{item}/alerts', [PriceAlertController::class, 'store'])->name('alerts.store');
    Route::patch('/alerts/{alert}', [PriceAlertController::class, 'update'])->name('alerts.update');
    Route::delete('/alerts/{alert}', [PriceAlertController::class, 'destroy'])->name('alerts.destroy');

    // Collections
    Route::post('/collections', [WishlistController::class, 'store'])->name('collections.store');
    Route::patch('/collections/{wishlist}', [WishlistController::class, 'update'])->name('collections.update');
    Route::delete('/collections/{wishlist}', [WishlistController::class, 'destroy'])->name('collections.destroy');

    // Product lookups (JSON) — rate limited because they call external services
    Route::middleware('throttle:lookups')->group(function () {
        Route::post('/lookup/search', [LookupController::class, 'search'])->name('lookup.search');
        Route::post('/lookup/url', [LookupController::class, 'url'])->name('lookup.url');
    });

    Route::get('/discover', DiscoverController::class)->name('discover');
    Route::get('/offers', [OfferController::class, 'index'])->name('offers.index');
    Route::post('/offers/{offer}/report', [OfferController::class, 'report'])->name('offers.report');
    Route::get('/price-history', [PriceHistoryController::class, 'index'])->name('price-history.index');
    Route::get('/promotions', [PromotionalCodeController::class, 'index'])->name('promotions.index');
    Route::post('/promotions/{code}/report', [PromotionalCodeController::class, 'report'])->name('promotions.report');
    Route::get('/cashback', [CashbackController::class, 'index'])->name('cashback.index');

    Route::get('/calendar', [SaleCalendarController::class, 'index'])->name('calendar.index');
    Route::post('/calendar/deadlines', [SaleCalendarController::class, 'storeDeadline'])->name('calendar.deadlines.store');
    Route::delete('/calendar/deadlines/{event}', [SaleCalendarController::class, 'destroyDeadline'])->name('calendar.deadlines.destroy');
    Route::post('/calendar/subscriptions', [SaleCalendarController::class, 'subscribe'])->name('calendar.subscriptions.store');
    Route::delete('/calendar/subscriptions/{subscription}', [SaleCalendarController::class, 'unsubscribe'])->name('calendar.subscriptions.destroy');

    Route::get('/retailers', [RetailerController::class, 'index'])->name('retailers.index');
    Route::post('/retailers/{retailer}/preference', [RetailerController::class, 'preference'])->name('retailers.preference');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');

    Route::post('/saved-filters', [SavedFilterController::class, 'store'])->name('saved-filters.store');
    Route::delete('/saved-filters/{savedFilter}', [SavedFilterController::class, 'destroy'])->name('saved-filters.destroy');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::patch('/settings/preferences', [SettingsController::class, 'updatePreferences'])->name('settings.preferences');
    Route::get('/settings/notifications', [SettingsController::class, 'index'])->defaults('tab', 'notifications')->name('notifications.settings');
    Route::patch('/settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications');
    Route::get('/settings/export', DataExportController::class)->middleware('throttle:6,1')->name('settings.export');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
