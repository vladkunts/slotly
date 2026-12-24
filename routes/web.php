<?php

use App\Livewire\Login;
use App\Livewire\Register;
use App\Livewire\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::livewire('/register', Register::class)->name('register');
Route::livewire('/login', Login::class)->middleware('guest')->name('login');

Route::view('/b/{slug}', 'home')->name('calendar');

Route::middleware('auth')->group(function () {
    Route::view('/dashboard', 'home')->name('dashboard');
    Route::livewire('/schedule', Schedule::class)->name('schedule');
    Route::view('/my/bookings', 'home')->name('my-bookings');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    })->name('logout');
});
