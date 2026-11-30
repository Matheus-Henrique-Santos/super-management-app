<?php

use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\PageController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('site.index');
Route::get('/sobre-nos', [PageController::class, 'about'])->name('site.sobre-nos');

Route::get('/contato', [ContactController::class, 'create'])->name('site.contato');
Route::post('/contato', [ContactController::class, 'store'])
    ->middleware('throttle:contact-form')
    ->name('site.contato.store');
