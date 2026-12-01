<?php

use App\Http\Controllers\Auth\RegisteredTenantController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Panel\DashboardController;
use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\PageController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('site.index');
Route::get('/sobre-nos', [PageController::class, 'about'])->name('site.sobre-nos');

Route::get('/contato', [ContactController::class, 'create'])->name('site.contato');
Route::post('/contato', [ContactController::class, 'store'])
    ->middleware('throttle:contact-form')
    ->name('site.contato.store');

Route::middleware('guest')->group(function () {
    Route::get('/cadastro', [RegisteredTenantController::class, 'create'])->name('register');
    Route::post('/cadastro', [RegisteredTenantController::class, 'store'])
        ->middleware('throttle:registration')
        ->name('register.store');

    Route::get('/entrar', [SessionController::class, 'create'])->name('login');
    Route::post('/entrar', [SessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/sair', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/painel', DashboardController::class)->name('dashboard');
});
