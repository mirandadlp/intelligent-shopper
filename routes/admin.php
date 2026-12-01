<?php

/*
| Administrator routes. Loaded from bootstrap/app.php with the
| ['web', 'auth', 'verified', 'admin'] middleware, "/admin" prefix and "admin." name prefix.
*/

use App\Http\Controllers\Admin;
use Illuminate\Support\Facades\Route;

Route::get('/', Admin\DashboardController::class)->name('dashboard');

Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
Route::patch('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
Route::delete('/users/{user}', [Admin\UserController::class, 'destroy'])->name('users.destroy');

Route::get('/products', [Admin\ProductController::class, 'index'])->name('products.index');
Route::patch('/products/{product}', [Admin\ProductController::class, 'update'])->name('products.update');
Route::delete('/products/{product}', [Admin\ProductController::class, 'destroy'])->name('products.destroy');

Route::resource('categories', Admin\CategoryController::class)->except(['show', 'create', 'edit']);
Route::resource('retailers', Admin\RetailerController::class)->except(['show', 'create', 'edit']);
Route::resource('promo-codes', Admin\PromotionalCodeController::class)->except(['show', 'create', 'edit'])->parameters(['promo-codes' => 'code']);
Route::resource('cashback', Admin\CashbackController::class)->except(['show', 'create', 'edit'])->parameters(['cashback' => 'offer']);
Route::post('/cashback-providers', [Admin\CashbackController::class, 'storeProvider'])->name('cashback-providers.store');
Route::resource('sale-events', Admin\SaleEventController::class)->except(['show', 'create', 'edit'])->parameters(['sale-events' => 'event']);

Route::get('/providers', [Admin\ProviderController::class, 'index'])->name('providers.index');
Route::patch('/providers/{provider}', [Admin\ProviderController::class, 'update'])->name('providers.update');
Route::post('/providers/sync', [Admin\ProviderController::class, 'sync'])->name('providers.sync');

Route::get('/monitoring', [Admin\MonitoringController::class, 'index'])->name('monitoring.index');
Route::post('/monitoring/products/{product}/run', [Admin\MonitoringController::class, 'run'])->name('monitoring.run');
Route::post('/monitoring/failed/{uuid}/retry', [Admin\MonitoringController::class, 'retryFailed'])->name('monitoring.retry-failed');
Route::delete('/monitoring/failed/{uuid}', [Admin\MonitoringController::class, 'forgetFailed'])->name('monitoring.forget-failed');

Route::get('/reports', [Admin\ReportController::class, 'index'])->name('reports.index');
Route::patch('/reports/{report}', [Admin\ReportController::class, 'update'])->name('reports.update');
Route::get('/matching', [Admin\MatchingController::class, 'index'])->name('matching.index');
Route::patch('/matching/{listing}', [Admin\MatchingController::class, 'update'])->name('matching.update');
