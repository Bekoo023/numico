<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AutopilotController;
use App\Http\Controllers\BankImportController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\MissingReceiptController;
use App\Http\Controllers\WeeklyMailController;
use App\Http\Controllers\WelcomeController;
use App\Http\Controllers\RuleController;
use App\Http\Controllers\InboundWebhookController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuarterController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReceiptExportController;
use App\Http\Controllers\ReviewItemController;
use App\Http\Controllers\AdministrationChatController;

// Public account routes. Rate limits are per IP and protect against password guessing and mail abuse.
// Every limit names its own counter (third argument): without it all limits of one user or IP share a
// single counter, so polling a receipt could block deleting the account or the chat.
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1,register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1,login');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1,forgot-password');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1,reset-password');
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->where('id', '[0-9]{1,18}')->middleware(['signed', 'throttle:10,1,verify-email'])->name('verification.verify');
// Switches the weekly mail off with the token from that mail; mail apps call it without a login.
Route::post('/weekly-mail/unsubscribe', [WeeklyMailController::class, 'unsubscribe'])->middleware('throttle:20,1,weekly-mail-unsubscribe');
// Resend's webhook for forwarded receipts; authenticated by its signature, not by a login.
Route::post('/inbound/resend', InboundWebhookController::class)->middleware('throttle:120,1,inbound-webhook');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::patch('/user', [ProfileController::class, 'update']);
    // Deleting the account asks for the password; the limit stops password guessing from an open session.
    Route::delete('/user', [ProfileController::class, 'destroy'])->middleware('throttle:5,1,delete-account');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])->middleware('throttle:3,1,resend-verification');
    // The first steps of a new user, shown on the overview.
    Route::get('/welcome', WelcomeController::class)->middleware('throttle:60,1,welcome');
    Route::get('/receipts', [ReceiptController::class, 'index']);
    Route::get('/receipts/export', ReceiptExportController::class)->middleware('throttle:10,1,export');
    Route::post('/receipts', [ReceiptController::class, 'store'])->middleware('throttle:30,1,upload');
    Route::post('/receipts/{receipt}/extract', [ReceiptController::class, 'extract'])->where('receipt', '[0-9]{1,18}')->middleware('throttle:10,1,extract');
    // Polled by the frontend while the receipts of an upload batch are read in the background.
    Route::get('/receipts/batches/{batch}', [ReceiptController::class, 'batch'])->whereUuid('batch')->middleware('throttle:60,1,batch-status');
    // Polled by the frontend while a receipt is read in the background.
    Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->where('receipt', '[0-9]{1,18}')->middleware('throttle:120,1,receipt-status');
    // The review list: open receipts grouped by why they need attention.
    Route::get('/review-items', [ReviewItemController::class, 'index'])->middleware('throttle:60,1,review-items');
    // One click for every receipt without points of attention; the user still decides.
    Route::post('/review-items/approve', [ReviewItemController::class, 'approve'])->middleware('throttle:30,1,review-approve');
    // Bank statements: preview first (nothing is imported), then commit.
    Route::get('/bank-imports', [BankImportController::class, 'index'])->middleware('throttle:60,1,bank-imports');
    Route::post('/bank-imports/preview', [BankImportController::class, 'preview'])->middleware('throttle:10,1,bank-preview');
    Route::post('/bank-imports/{import}/commit', [BankImportController::class, 'commit'])->where('import', '[0-9]{1,18}')->middleware('throttle:10,1,bank-commit');
    Route::get('/bank-transactions', [BankImportController::class, 'transactions'])->middleware('throttle:60,1,bank-transactions');
    // Payment matching: suggestions are computed on reading; every link is the user's decision.
    // Payments without a receipt, also listed in the weekly mail.
    Route::get('/missing-receipts', [MissingReceiptController::class, 'index'])->middleware('throttle:60,1,missing-receipts');
    Route::put('/bank-transactions/{transaction}/no-receipt', [MissingReceiptController::class, 'update'])->where('transaction', '[0-9]{1,18}')->middleware('throttle:60,1,no-receipt');
    Route::put('/weekly-mail', [WeeklyMailController::class, 'update'])->middleware('throttle:30,1,weekly-mail');
    Route::get('/matches', [MatchController::class, 'index'])->middleware('throttle:60,1,matches');
    Route::post('/matches/{match}/accept', [MatchController::class, 'accept'])->where('match', '[0-9]{1,18}')->middleware('throttle:60,1,match-accept');
    Route::post('/matches/{match}/reject', [MatchController::class, 'reject'])->where('match', '[0-9]{1,18}')->middleware('throttle:60,1,match-reject');
    Route::post('/matches/{match}/unlink', [MatchController::class, 'unlink'])->where('match', '[0-9]{1,18}')->middleware('throttle:60,1,match-unlink');
    // Vendor rules (phase 5): they suggest a category; confirming stays with the user.
    Route::get('/rules', [RuleController::class, 'index'])->middleware('throttle:60,1,rules');
    Route::post('/rules', [RuleController::class, 'store'])->middleware('throttle:30,1,rule-create');
    Route::post('/rules/decline-offer', [RuleController::class, 'decline'])->middleware('throttle:30,1,rule-decline');
    Route::patch('/rules/{rule}', [RuleController::class, 'update'])->where('rule', '[0-9]{1,18}')->middleware('throttle:60,1,rule-update');
    Route::post('/rules/{rule}/pause', [RuleController::class, 'pause'])->where('rule', '[0-9]{1,18}')->middleware('throttle:60,1,rule-pause');
    Route::post('/rules/{rule}/resume', [RuleController::class, 'resume'])->where('rule', '[0-9]{1,18}')->middleware('throttle:60,1,rule-resume');
    // Personal address for forwarding receipts by e-mail (phase 6).
    Route::get('/inbox', [InboxController::class, 'show'])->middleware('throttle:60,1,inbox');
    Route::post('/inbox', [InboxController::class, 'store'])->middleware('throttle:10,1,inbox-create');
    Route::delete('/inbox', [InboxController::class, 'destroy'])->middleware('throttle:10,1,inbox-revoke');
    Route::put('/inbox/senders', [InboxController::class, 'senders'])->middleware('throttle:30,1,inbox-senders');
    Route::post('/rules/{rule}/revoke', [RuleController::class, 'revoke'])->where('rule', '[0-9]{1,18}')->middleware('throttle:60,1,rule-revoke');
    Route::patch('/receipts/{receipt}', [ReceiptController::class, 'update'])->where('receipt', '[0-9]{1,18}');
    // Reopens a confirmed receipt, with a reason; exports that contain it are marked as outdated.
    Route::post('/receipts/{receipt}/undo', [ReceiptController::class, 'undo'])->where('receipt', '[0-9]{1,18}')->middleware('throttle:30,1,receipt-undo');
    Route::get('/exports', [ReceiptExportController::class, 'index'])->middleware('throttle:60,1,exports');
    // Everything the bookkeeper needs for one quarter, in one ZIP.
    Route::get('/quarters', [QuarterController::class, 'index'])->middleware('throttle:60,1,quarters');
    Route::get('/quarters/{year}/{quarter}/export', [QuarterController::class, 'export'])->where(['year' => '20[0-9]{2}', 'quarter' => '[1-4]'])->middleware('throttle:10,1,quarter-export');
    // Phase 7a: the switch for all automatic help, and how often proposals were right.
    Route::get('/autopilot', [AutopilotController::class, 'show'])->middleware('throttle:60,1,autopilot');
    Route::put('/autopilot', [AutopilotController::class, 'update'])->middleware('throttle:30,1,autopilot-update');
    Route::get('/receipts/{receipt}/file', [ReceiptController::class, 'file'])->where('receipt', '[0-9]{1,18}');
    Route::get('/administration/chat', [AdministrationChatController::class, 'index']);
    Route::post('/administration/chat', [AdministrationChatController::class, 'store'])->middleware('throttle:10,1,chat');
});
