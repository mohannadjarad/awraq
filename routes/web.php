<?php

use App\Http\Controllers\App\BillingController;
use App\Http\Controllers\App\ClientController;
use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\DocumentFileController;
use App\Http\Controllers\App\DocumentRequestController;
use App\Http\Controllers\App\OfficeSettingsController;
use App\Http\Controllers\App\PreferencesController;
use App\Http\Controllers\App\ProfileController;
use App\Http\Controllers\App\ReminderController;
use App\Http\Controllers\App\RequestItemController;
use App\Http\Controllers\App\TemplateController;
use App\Http\Controllers\App\TemplateItemController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\Portal\PortalFileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public routes
|--------------------------------------------------------------------------
*/

Route::view('/', 'pages.landing')->name('home');
Route::view('/pricing', 'pages.pricing')->name('pricing');
Route::view('/privacy', 'pages.privacy')->name('legal.privacy');
Route::view('/terms', 'pages.terms')->name('legal.terms');
Route::view('/contact', 'pages.contact')->name('contact');

Route::get('/locale/{locale}', LocaleController::class)
    ->whereIn('locale', ['ar', 'en'])
    ->name('locale.switch');

Route::get('/branding/{office:slug}/logo', [BrandingController::class, 'logo'])
    ->name('branding.logo');

/*
|--------------------------------------------------------------------------
| Client portal (no login, token-scoped, rate-limited)
|--------------------------------------------------------------------------
*/

Route::prefix('p/{token}')
    ->name('portal.')
    ->middleware(['throttle:portal', 'portal'])
    ->group(function () {
        Route::get('/', [PortalController::class, 'show'])->name('show');
        Route::get('/files/{file}', [PortalFileController::class, 'download'])->name('files.download');
    });

/*
|--------------------------------------------------------------------------
| Authenticated office app (prefix: /app, name: app.*)
|--------------------------------------------------------------------------
*/

Route::prefix('app')->name('app.')->middleware(['auth', 'office'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::prefix('clients')->name('clients.')->group(function () {
        Route::get('/', [ClientController::class, 'index'])->name('index');
        Route::get('/create', [ClientController::class, 'create'])->name('create');
        Route::post('/', [ClientController::class, 'store'])->name('store');
        Route::get('/{client}', [ClientController::class, 'show'])->name('show');
        Route::get('/{client}/edit', [ClientController::class, 'edit'])->name('edit');
        Route::put('/{client}', [ClientController::class, 'update'])->name('update');
        Route::delete('/{client}', [ClientController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('templates')->name('templates.')->group(function () {
        Route::get('/', [TemplateController::class, 'index'])->name('index');
        Route::get('/create', [TemplateController::class, 'create'])->name('create');
        Route::post('/', [TemplateController::class, 'store'])->name('store');
        Route::get('/{template}', [TemplateController::class, 'show'])->name('show');
        Route::get('/{template}/edit', [TemplateController::class, 'edit'])->name('edit');
        Route::put('/{template}', [TemplateController::class, 'update'])->name('update');
        Route::delete('/{template}', [TemplateController::class, 'destroy'])->name('destroy');
        Route::post('/{template}/duplicate', [TemplateController::class, 'duplicate'])->name('duplicate');

        // Scoped bindings guarantee the item belongs to the template in the URL
        // (any other combination returns 404 before the controller runs).
        Route::scopeBindings()->group(function () {
            Route::post('/{template}/items', [TemplateItemController::class, 'store'])->name('items.store');
            Route::put('/{template}/items/{item}', [TemplateItemController::class, 'update'])->name('items.update');
            Route::delete('/{template}/items/{item}', [TemplateItemController::class, 'destroy'])->name('items.destroy');
            Route::post('/{template}/items/{item}/move', [TemplateItemController::class, 'move'])->name('items.move');
        });
    });

    Route::prefix('requests')->name('requests.')->group(function () {
        Route::get('/', [DocumentRequestController::class, 'index'])->name('index');
        Route::get('/create', [DocumentRequestController::class, 'create'])->name('create');
        Route::post('/', [DocumentRequestController::class, 'store'])->name('store');

        Route::get('/{request}', [DocumentRequestController::class, 'show'])->name('show');
        Route::get('/{request}/edit', [DocumentRequestController::class, 'edit'])->name('edit');
        Route::put('/{request}', [DocumentRequestController::class, 'update'])->name('update');
        Route::delete('/{request}', [DocumentRequestController::class, 'destroy'])->name('destroy');

        Route::post('/{request}/send', [DocumentRequestController::class, 'send'])->name('send');
        Route::post('/{request}/complete', [DocumentRequestController::class, 'complete'])->name('complete');
        Route::post('/{request}/reopen', [DocumentRequestController::class, 'reopen'])->name('reopen');
        Route::post('/{request}/archive', [DocumentRequestController::class, 'archive'])->name('archive');
        Route::post('/{request}/cancel', [DocumentRequestController::class, 'cancel'])->name('cancel');
        Route::post('/{request}/regenerate-link', [DocumentRequestController::class, 'regenerateLink'])->name('regenerate');
        Route::post('/{request}/remind', [DocumentRequestController::class, 'remind'])->name('remind');
        Route::get('/{request}/download', [DocumentRequestController::class, 'downloadZip'])->name('zip');

        // Scoped bindings guarantee the reminder belongs to the request in the URL.
        Route::scopeBindings()->group(function () {
            Route::post('/{request}/reminders', [ReminderController::class, 'store'])->name('reminders.store');
            Route::patch('/{request}/reminders/{reminder}', [ReminderController::class, 'update'])->name('reminders.update');
            Route::post('/{request}/reminders/{reminder}/skip', [ReminderController::class, 'skip'])->name('reminders.skip');
        });

        Route::post('/{request}/items', [RequestItemController::class, 'store'])->name('items.store');
        Route::delete('/{request}/items/{item}', [RequestItemController::class, 'destroy'])->name('items.destroy');
        Route::get('/{request}/files/{file}', [DocumentFileController::class, 'download'])->name('files.download');
        Route::get('/{request}/files/{file}/preview', [DocumentFileController::class, 'preview'])->name('files.preview');
    });

    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');

    Route::get('/settings/office', [OfficeSettingsController::class, 'edit'])->name('settings.office');
    Route::put('/settings/office', [OfficeSettingsController::class, 'update'])->name('settings.office.update');

    Route::get('/settings/profile', [ProfileController::class, 'edit'])->name('settings.profile');
    Route::put('/settings/preferences', [PreferencesController::class, 'update'])->name('settings.preferences.update');
});
