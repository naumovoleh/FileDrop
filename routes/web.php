<?php

declare(strict_types=1);

use App\Http\Controllers\DocumentController;
use App\Http\Middleware\DocumentSession;
use Illuminate\Support\Facades\Route;

Route::middleware([DocumentSession::class, 'throttle:120,1'])->group(function (): void {
    Route::view('/', 'upload')->name('upload');
    Route::get('/my-files', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
    Route::get('/documents/{id}/download', [DocumentController::class, 'download'])->whereUuid('id');
    Route::patch('/documents/{id}', [DocumentController::class, 'update'])->whereUuid('id');
    Route::delete('/documents/{id}', [DocumentController::class, 'destroy'])->whereUuid('id');
});
