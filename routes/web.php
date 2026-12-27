<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FeatureFlagController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\ListingController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('admin.dashboard'));

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::middleware('guest:admin')->group(function (): void {
        Route::get('login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('login', [AuthController::class, 'login'])->name('login.submit');
    });

    Route::post('logout', [AuthController::class, 'logout'])
        ->middleware('auth:admin')
        ->name('logout');

    Route::middleware(['auth:admin', 'admin.active'])->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('listings', [ListingController::class, 'index'])->name('listings.index');
        Route::get('listings/{listing}', [ListingController::class, 'show'])->name('listings.show');
        Route::post('listings/{listing}/approve', [ListingController::class, 'approve'])->name('listings.approve');
        Route::post('listings/{listing}/reject', [ListingController::class, 'reject'])->name('listings.reject');
        Route::post('listings/{listing}/suspend', [ListingController::class, 'suspend'])->name('listings.suspend');
        Route::post('listings/{listing}/restore', [ListingController::class, 'restore'])->name('listings.restore');
        Route::delete('listings/{listing}', [ListingController::class, 'destroy'])->name('listings.destroy');
        Route::post('listings/{listing}/reveal', [ListingController::class, 'reveal'])
            ->middleware('admin.role:super_admin')
            ->name('listings.reveal');

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/{listing}', [ReportController::class, 'show'])->name('reports.show');
        Route::post('reports/{report}/dismiss', [ReportController::class, 'dismiss'])->name('reports.dismiss');
        Route::post('reports/{report}/action', [ReportController::class, 'action'])->name('reports.action');

        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::post('users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
        Route::post('users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');

        Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');

        Route::get('catalog', fn () => redirect()->route('admin.catalog.index', ['type' => 'governorates']))->name('catalog');
        Route::get('catalog/options/{kind}', [CatalogController::class, 'options'])->whereIn('kind', CatalogController::OPTION_KINDS)->name('catalog.options');
        Route::post('catalog/options/{kind}', [CatalogController::class, 'store'])->whereIn('kind', CatalogController::OPTION_KINDS)->name('catalog.options.store');
        Route::put('catalog/options/{kind}/{id}', [CatalogController::class, 'update'])->whereIn('kind', CatalogController::OPTION_KINDS)->whereNumber('id')->name('catalog.options.update');
        Route::post('catalog/options/{kind}/{id}/toggle', [CatalogController::class, 'toggle'])->whereIn('kind', CatalogController::OPTION_KINDS)->whereNumber('id')->name('catalog.options.toggle');
        Route::delete('catalog/options/{kind}/{id}', [CatalogController::class, 'destroy'])->whereIn('kind', CatalogController::OPTION_KINDS)->whereNumber('id')->name('catalog.options.destroy');

        Route::get('catalog/{type}', [CatalogController::class, 'index'])->whereIn('type', CatalogController::TYPES)->name('catalog.index');
        Route::post('catalog/{type}', [CatalogController::class, 'store'])->whereIn('type', CatalogController::TYPES)->name('catalog.store');
        Route::put('catalog/{type}/{id}', [CatalogController::class, 'update'])->whereIn('type', CatalogController::TYPES)->whereNumber('id')->name('catalog.update');
        Route::post('catalog/{type}/{id}/toggle', [CatalogController::class, 'toggle'])->whereIn('type', CatalogController::TYPES)->whereNumber('id')->name('catalog.toggle');
        Route::delete('catalog/{type}/{id}', [CatalogController::class, 'destroy'])->whereIn('type', CatalogController::TYPES)->whereNumber('id')->name('catalog.destroy');

        Route::middleware('admin.role:super_admin')->group(function (): void {
            Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

            Route::get('feature-flags', [FeatureFlagController::class, 'index'])->name('feature-flags.index');
            Route::put('feature-flags/{key}', [FeatureFlagController::class, 'update'])->name('feature-flags.update');

            Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
            Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
            Route::get('imports/templates/{type}', [ImportController::class, 'template'])->whereIn('type', config('catalog.types'))->name('imports.template');
            Route::get('imports/export/{type}', [ImportController::class, 'export'])->whereIn('type', config('catalog.types'))->name('imports.export');
            Route::get('imports/{import}', [ImportController::class, 'show'])->whereNumber('import')->name('imports.show');
            Route::get('imports/{import}/errors', [ImportController::class, 'errors'])->whereNumber('import')->name('imports.errors');

            Route::get('audit-logs/export', [AuditLogController::class, 'export'])->name('audit-logs.export');
            Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

            Route::get('admins', [AdminController::class, 'index'])->name('admins.index');
            Route::post('admins', [AdminController::class, 'store'])->name('admins.store');
            Route::patch('admins/{admin}', [AdminController::class, 'update'])->whereNumber('admin')->name('admins.update');
            Route::post('admins/{admin}/toggle', [AdminController::class, 'toggle'])->whereNumber('admin')->name('admins.toggle');
            Route::put('admins/{admin}/role', [AdminController::class, 'updateRole'])->whereNumber('admin')->name('admins.update-role');
        });
    });
});
