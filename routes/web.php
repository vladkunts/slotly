<?php

use App\Http\Controllers\MockWebhookController;
use App\Livewire\Dashboard;
use App\Livewire\Login;
use App\Livewire\MyBookings;
use App\Livewire\PublicCalendar;
use App\Livewire\Register;
use App\Livewire\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::livewire('/register', Register::class)->name('register');
Route::livewire('/login', Login::class)->middleware('guest')->name('login');

Route::livewire('/b/{slug}', PublicCalendar::class)->name('calendar');

Route::middleware('auth')->group(function () {
    Route::livewire('/dashboard', Dashboard::class)->name('dashboard');
    Route::livewire('/schedule', Schedule::class)->name('schedule');
    Route::livewire('/my/bookings', MyBookings::class)->name('my-bookings');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    })->name('logout');
});

// Local stand-in for the external system. It has no session and no CSRF token.
Route::post('/mock/webhook', MockWebhookController::class)->withoutMiddleware('web')->name('mock-webhook');
