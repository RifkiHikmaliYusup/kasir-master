<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(Auth::check() ? 'pos.index' : 'login'));
Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'role:Super Admin,Admin'])->group(function () {
    Route::get('/dashboard', fn () => view('app'))->name('dashboard');
    Route::get('/products', fn () => view('app'))->name('products.index');
});

Route::middleware(['auth', 'role:Super Admin,Admin,Kasir'])->group(function () {
    Route::get('/pos', fn () => view('app'))->name('pos.index');
});
