<?php

use App\Http\Controllers\Student\CbtAttemptController;
use App\Http\Controllers\Student\CbtController;
use App\Http\Middleware\EnsureStudentAccountIsActive;
use Illuminate\Support\Facades\Route;

/*
| The student's CBT screens (React + Inertia). They live under /cbt, outside
| the Student panel's /student paths, and use the student guard, so a student
| signs in through the Student panel as usual.
*/
Route::prefix('cbt')->name('student.cbt.')->group(function () {
    // Public on purpose: a fixed, fake-data walkthrough of the taking screen,
    // so anyone - not just a signed-in student - can see how it works before
    // ever needing an account.
    Route::get('demo', [CbtController::class, 'demo'])->name('demo');

    Route::middleware(['auth:student', EnsureStudentAccountIsActive::class])->group(function () {
        Route::get('/', [CbtController::class, 'index'])->name('index');

        Route::prefix('attempts/{attempt}')->whereNumber('attempt')->name('attempts.')->group(function () {
            Route::get('/', [CbtAttemptController::class, 'take'])->name('take');
            Route::get('complete', [CbtAttemptController::class, 'complete'])->name('complete');
            Route::post('claim', [CbtAttemptController::class, 'claim'])->middleware('throttle:cbt-start')->name('claim');

            Route::middleware('throttle:cbt-sync')->group(function () {
                Route::post('heartbeat', [CbtAttemptController::class, 'heartbeat'])->name('heartbeat');
                Route::post('answers', [CbtAttemptController::class, 'answers'])->name('answers');
                Route::post('events', [CbtAttemptController::class, 'events'])->name('events');
                Route::post('release', [CbtAttemptController::class, 'release'])->name('release');
                Route::post('submit', [CbtAttemptController::class, 'submit'])->name('submit');
            });
        });

        Route::get('{cbt}', [CbtController::class, 'show'])->whereNumber('cbt')->name('show');
        Route::post('{cbt}/start', [CbtController::class, 'start'])->whereNumber('cbt')->middleware(['throttle:cbt-start', 'throttle:cbt-code'])->name('start');
    });
});
