<?php

use App\Http\Controllers\Auth\PanelSelectionController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// where a person who may enter more than one panel picks one, and signing out of any
Route::middleware('auth:web,student')->group(function () {
    Route::get('choose-panel', [PanelSelectionController::class, 'show'])->name('panel.choose');
    Route::post('choose-panel', [PanelSelectionController::class, 'store'])->name('panel.select');
    Route::post('sign-out', [PanelSelectionController::class, 'logout'])->name('panel.logout');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/student.php';
