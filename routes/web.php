<?php

declare(strict_types=1);

use App\Http\Controllers\DocumentController;
use App\Http\Middleware\DocumentSession;
use Illuminate\Support\Facades\Route;

Route::middleware([DocumentSession::class, 'throttle:120,1'])->group(function (): void {
    Route::view('/', 'upload')->name('upload');
    Route::get('/my-files', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
});
