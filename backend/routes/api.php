<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReceiptExportController;
use App\Http\Controllers\AdministrationChatController;

// Public account routes. Rate limits are per IP and protect against password guessing and mail abuse.
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->whereNumber('id')->middleware(['signed', 'throttle:10,1'])->name('verification.verify');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::patch('/user', [ProfileController::class, 'update']);
    // Deleting the account asks for the password; the limit stops password guessing from an open session.
    Route::delete('/user', [ProfileController::class, 'destroy'])->middleware('throttle:5,1');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])->middleware('throttle:3,1');
    Route::get('/receipts', [ReceiptController::class, 'index']);
    Route::get('/receipts/export', ReceiptExportController::class)->middleware('throttle:10,1');
    Route::post('/receipts', [ReceiptController::class, 'store'])->middleware('throttle:30,1');
    Route::post('/receipts/{receipt}/extract', [ReceiptController::class, 'extract'])->whereNumber('receipt')->middleware('throttle:10,1');
    // Polled by the frontend while a receipt is read in the background.
    Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->whereNumber('receipt')->middleware('throttle:120,1');
    Route::patch('/receipts/{receipt}', [ReceiptController::class, 'update'])->whereNumber('receipt');
    Route::get('/receipts/{receipt}/file', [ReceiptController::class, 'file'])->whereNumber('receipt');
    Route::get('/administration/chat', [AdministrationChatController::class, 'index']);
    Route::post('/administration/chat', [AdministrationChatController::class, 'store'])->middleware('throttle:10,1');
});
