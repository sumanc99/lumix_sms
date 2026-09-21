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
Route::middleware(['auth:student', EnsureStudentAccountIsActive::class])->prefix('cbt')->name('student.cbt.')->group(function () {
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
    Route::post('{cbt}/start', [CbtController::class, 'start'])->whereNumber('cbt')->middleware('throttle:cbt-start')->name('start');
});
