<?php

use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

// There is deliberately no route for deleting one's own account or changing
// one's own password: an administrator does both (Admin panel for staff and
// students, Lumix panel for everyone).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});
