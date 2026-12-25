<?php

use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Central\LoginController as CentralLoginController;
use App\Http\Controllers\Central\TenantController;
use App\Http\Controllers\ClanController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\NeedCheckController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TreeController;
use App\Http\Controllers\TribeController;
use App\Http\Controllers\VerifyController;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]+');

// The routes of a simple list-and-form screen; a deleted record is kept and can be restored.
$crud = function (string $uri, string $controller, string $name): void {
    Route::get($uri, [$controller, 'index'])->name("$name.index");
    Route::get("$uri/create", [$controller, 'create'])->name("$name.create");
    Route::post($uri, [$controller, 'store'])->name("$name.store");
    Route::get("$uri/{id}/edit", [$controller, 'edit'])->name("$name.edit");
    Route::put("$uri/{id}", [$controller, 'update'])->name("$name.update");
    Route::delete("$uri/{id}", [$controller, 'destroy'])->name("$name.destroy");
    Route::post("$uri/{id}/restore", [$controller, 'restore'])->name("$name.restore");
};

// the language can be chosen before and after signing in, on every address
Route::post('language', [PreferenceController::class, 'locale'])->name('preferences.locale');

// a register of people is never for search engines
Route::get('robots.txt', fn () => response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']))->name('robots');

/*
|--------------------------------------------------------------------------
| System administrator panel (the central addresses only)
|--------------------------------------------------------------------------
*/
Route::middleware('central')->prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [CentralLoginController::class, 'show'])->name('login');
    Route::post('login', [CentralLoginController::class, 'store'])->name('login.store');

    Route::middleware('auth:admin')->group(function () {
        Route::post('logout', [CentralLoginController::class, 'destroy'])->name('logout');
        Route::get('/', [TenantController::class, 'index'])->name('tenants.index');
        Route::get('communities/create', [TenantController::class, 'create'])->name('tenants.create');
        Route::post('communities', [TenantController::class, 'store'])->name('tenants.store');
        Route::get('communities/{id}/edit', [TenantController::class, 'edit'])->name('tenants.edit');
        Route::put('communities/{id}', [TenantController::class, 'update'])->name('tenants.update');
        Route::post('communities/{id}/status', [TenantController::class, 'status'])->name('tenants.status');
    });
});

/*
|--------------------------------------------------------------------------
| A community (every other address)
|--------------------------------------------------------------------------
*/
Route::middleware('tenant')->group(function () use ($crud) {
    Route::get('community-logo', [SettingsController::class, 'logo'])->name('settings.logo');

    Route::middleware('guest')->group(function () {
        Route::get('login', [LoginController::class, 'show'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->name('login.store');
    });

    Route::middleware('auth')->group(function () use ($crud) {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');

        // the user's own things
        Route::get('profile', [PreferenceController::class, 'profile'])->name('profile.edit');
        Route::put('profile', [PreferenceController::class, 'updateProfile'])->name('profile.update');
        Route::get('password', [PreferenceController::class, 'password'])->name('password.edit');
        Route::put('password', [PreferenceController::class, 'updatePassword'])->name('password.update');
        Route::get('messages', [PreferenceController::class, 'notices'])->name('notices.index');
        Route::get('messages/{id}', [PreferenceController::class, 'openNotice'])->name('notices.open');
        Route::post('messages/read', [PreferenceController::class, 'readNotices'])->name('notices.read');

        // the register
        Route::get('branches/many', [ClanController::class, 'many'])->name('clans.many');
        Route::post('branches/many', [ClanController::class, 'storeMany'])->name('clans.many.store');
        $crud('branches', ClanController::class, 'clans');

        Route::get('families', [FamilyController::class, 'index'])->name('families.index');
        Route::get('families/create', [FamilyController::class, 'create'])->name('families.create');
        Route::post('families', [FamilyController::class, 'store'])->name('families.store');
        Route::get('families/{id}', [FamilyController::class, 'show'])->name('families.show');
        Route::get('families/{id}/edit', [FamilyController::class, 'edit'])->name('families.edit');
        Route::put('families/{id}', [FamilyController::class, 'update'])->name('families.update');
        Route::delete('families/{id}', [FamilyController::class, 'destroy'])->name('families.destroy');
        Route::post('families/{id}/contacts', [FamilyController::class, 'contacts'])->name('families.contacts');
        Route::post('families/{id}/verify', [FamilyController::class, 'verify'])->name('families.verify');
        Route::post('families/{id}/checks', [NeedCheckController::class, 'store'])->name('checks.store');

        Route::get('people', [PersonController::class, 'index'])->name('people.index');
        Route::get('people/search', [PersonController::class, 'search'])->name('people.search');
        Route::get('people/create', [PersonController::class, 'create'])->name('people.create');
        Route::post('people', [PersonController::class, 'store'])->name('people.store');
        Route::get('people/{id}', [PersonController::class, 'show'])->name('people.show');
        Route::get('people/{id}/edit', [PersonController::class, 'edit'])->name('people.edit');
        Route::put('people/{id}', [PersonController::class, 'update'])->name('people.update');
        Route::delete('people/{id}', [PersonController::class, 'destroy'])->name('people.destroy');
        Route::post('people/{id}/contacts', [PersonController::class, 'contacts'])->name('people.contacts');
        Route::post('people/{id}/verify', [PersonController::class, 'verify'])->name('people.verify');
        Route::post('people/{id}/marriages', [PersonController::class, 'marry'])->name('people.marry');
        Route::post('people/{id}/marriages/{marriage}', [PersonController::class, 'endMarriage'])->name('people.marriage')->whereNumber('marriage');

        Route::get('tribe', [TribeController::class, 'index'])->name('tribe.index');
        Route::get('tribe/branch/{id}', [TribeController::class, 'families'])->name('tribe.families');
        Route::get('tribe/family/{id}', [TribeController::class, 'members'])->name('tribe.members');
        Route::get('tree', [TreeController::class, 'index'])->name('tree.index');
        Route::get('tree/{id}/data', [TreeController::class, 'data'])->name('tree.data');
        Route::get('verify', VerifyController::class)->name('verify.index');

        // the need of families
        Route::get('checks', [NeedCheckController::class, 'index'])->name('checks.index');
        Route::get('checks/{id}', [NeedCheckController::class, 'show'])->name('checks.show');
        Route::post('checks/{id}/decision', [NeedCheckController::class, 'decide'])->name('checks.decide');
        Route::post('checks/{id}/cancel', [NeedCheckController::class, 'cancel'])->name('checks.cancel');
        Route::get('visits', [NeedCheckController::class, 'visits'])->name('visits.index');
        Route::get('visits/{id}', [NeedCheckController::class, 'visitForm'])->name('visits.show');
        Route::post('visits/{id}/contacts', [NeedCheckController::class, 'visitContacts'])->name('visits.contacts');
        Route::post('visits/{id}', [NeedCheckController::class, 'visitStore'])->name('visits.store');

        // administration
        $crud('users', UserController::class, 'users');
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::get('roles/create', [RoleController::class, 'create'])->name('roles.create');
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
        Route::get('roles/{id}/edit', [RoleController::class, 'edit'])->name('roles.edit');
        Route::put('roles/{id}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('roles/{id}', [RoleController::class, 'destroy'])->name('roles.destroy');
        Route::get('permissions', [RoleController::class, 'permissions'])->name('permissions.index');
        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });
});
