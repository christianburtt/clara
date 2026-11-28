<?php

use App\Http\Controllers\FileUploadController;
use Illuminate\Support\Facades\Route;

Route::get('/', [FileUploadController::class, 'index'])->name('home');
Route::post('/upload', [FileUploadController::class, 'store'])->name('upload.store');
