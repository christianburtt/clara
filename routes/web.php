<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\FileUploadController;
use Illuminate\Support\Facades\Route;

Route::get('/', [FileUploadController::class, 'index'])->name('home');
Route::post('/upload', [FileUploadController::class, 'store'])->name('upload.store');

Route::get('/chat/{savedFile}', [ChatController::class, 'show'])->name('chat.show');
Route::post('/chat/{savedFile}/messages', [ChatController::class, 'store'])->name('chat.messages.store');
