<?php

use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminAlertController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\DigestController;
use App\Support\Digest;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BlockController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RatingController;
use App\Http\Controllers\SwapRequestController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\TypingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

// publiskie route'i
Route::get('/languages', [LanguageController::class, 'index']);
Route::get('/translations/{code}', [LanguageController::class, 'translations']);

Route::get('/browse', [BookController::class, 'browse']);
Route::get('/stats', [BookController::class, 'stats']);
Route::get('/books/{book}/suggestions', [BookController::class, 'suggestions']);
Route::get('/browse/copies', [BookController::class, 'copies']);
Route::get('/books/map', [BookController::class, 'map'])->middleware('throttle:60,1');
Route::get('/users', [UserController::class, 'search'])->middleware('throttle:30,1');
Route::get('/users/{user}', [UserController::class, 'show'])->middleware('throttle:60,1');

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/login/verify', [TwoFactorController::class, 'verifyLogin'])->middleware('throttle:10,1');
Route::post('/login/resend', [TwoFactorController::class, 'resendLogin'])->middleware('throttle:3,1');
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');

// gmail/outlook "unsubscribe" poga (one-click POST), saite parakstīta
Route::post('/email/unsubscribe/{user}/{type}', [DigestController::class, 'unsubscribeOneClick'])
    ->middleware(['signed', 'throttle:20,1'])
    ->whereIn('type', Digest::TYPES)
    ->name('digest.unsubscribe.oneclick');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/profile', [ProfileController::class, 'show']);
    Route::patch('/profile', [ProfileController::class, 'update']);
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('throttle:5,1');
    Route::patch('/profile/privacy', [ProfileController::class, 'updatePrivacy']);
    Route::patch('/profile/emails', [ProfileController::class, 'updateEmails']);
    Route::post('/profile/email-prompt/dismiss', [ProfileController::class, 'dismissEmailPrompt']);
    Route::post('/two-factor/send', [TwoFactorController::class, 'sendEnableCode'])->middleware('throttle:3,1');
    Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->middleware('throttle:10,1');
    Route::post('/two-factor/disable', [TwoFactorController::class, 'disable']);
    Route::post('/two-factor/dismiss', [TwoFactorController::class, 'dismissPrompt']);
    Route::put('/profile/location', [ProfileController::class, 'updateLocation']);
    Route::delete('/profile/location', [ProfileController::class, 'removeLocation']);
    Route::get('/profile/history', [ProfileController::class, 'history']);
    Route::get('/notifications', [ProfileController::class, 'notifications']);
    Route::post('/notifications/read-all', [ProfileController::class, 'markAllRead']);
    Route::delete('/notifications/read', [ProfileController::class, 'clearRead']);
    Route::patch('/notifications/{id}/read', [ProfileController::class, 'markRead']);

    Route::get('/books', [BookController::class, 'index']);
    Route::get('/books/autocomplete', [BookController::class, 'autocomplete']);
    Route::get('/books/authors', [BookController::class, 'authors']);
    Route::post('/books', [BookController::class, 'store']);
    Route::put('/books/{book}', [BookController::class, 'update']);
    Route::delete('/books/{book}', [BookController::class, 'destroy']);
    Route::post('/books/{book}/cover', [BookController::class, 'uploadCover']);
    Route::delete('/books/{book}/cover', [BookController::class, 'removeCover']);

    // unread-count jābūt pirms {user}, citādi Laravel to uztver kā id
    Route::get('/messages/unread-count', [MessageController::class, 'unreadCount']);

    // raksta... abiem čatiem
    Route::get('/typing', [TypingController::class, 'show']);
    Route::post('/typing', [TypingController::class, 'store'])->middleware('throttle:60,1');
    Route::get('/messages', [MessageController::class, 'index']);
    Route::get('/messages/{user}', [MessageController::class, 'show']);
    Route::post('/messages', [MessageController::class, 'store'])->middleware('throttle:30,1');
    Route::put('/messages/{message}', [MessageController::class, 'update']);
    Route::delete('/messages/{message}', [MessageController::class, 'destroy']);

    Route::post('/ratings', [RatingController::class, 'store']);

    Route::get('/wishlist', [WishlistController::class, 'index']);
    Route::post('/wishlist', [WishlistController::class, 'store'])->middleware('throttle:30,1');
    Route::delete('/wishlist/{wishlist}', [WishlistController::class, 'destroy']);

    Route::get('/blocks', [BlockController::class, 'index']);
    Route::post('/blocks/{user}', [BlockController::class, 'store']);
    Route::delete('/blocks/{user}', [BlockController::class, 'destroy']);

    Route::post('/swap-requests', [SwapRequestController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/swap-requests/incoming', [SwapRequestController::class, 'incoming']);
    Route::get('/swap-requests/outgoing', [SwapRequestController::class, 'outgoing']);
    Route::get('/swap-requests/{swap}/choices', [SwapRequestController::class, 'choices']);
    Route::patch('/swap-requests/{swap}/pick', [SwapRequestController::class, 'pick']);
    Route::patch('/swap-requests/{swap}/accept', [SwapRequestController::class, 'accept']);
    Route::patch('/swap-requests/{swap}/decline', [SwapRequestController::class, 'decline']);
    Route::delete('/swap-requests/{swap}', [SwapRequestController::class, 'destroy']);

    Route::get('/complaints', [ComplaintController::class, 'index']);
    Route::post('/complaints', [ComplaintController::class, 'store']);
    Route::get('/complaints/{complaint}', [ComplaintController::class, 'show']);
    Route::post('/complaints/{complaint}/messages', [ComplaintController::class, 'addMessage'])->middleware('throttle:30,1');

    // admin paroles ievade
    Route::get('/admin/status', [AdminAuthController::class, 'status']);
    Route::post('/admin/unlock', [AdminAuthController::class, 'unlock']);
    Route::post('/admin/lock', [AdminAuthController::class, 'lock']);
    Route::patch('/admin/password', [AdminAuthController::class, 'changePassword'])->middleware('admin:setup');

    Route::middleware('admin')->group(function () {
        Route::get('/admin/complaints', [ComplaintController::class, 'adminIndex']);
        Route::get('/admin/complaints/unread-count', [ComplaintController::class, 'adminUnreadCount']);
        Route::get('/admin/complaints/{complaint}', [ComplaintController::class, 'adminShow']);
        Route::post('/admin/complaints/{complaint}/messages', [ComplaintController::class, 'adminReply']);
        Route::patch('/admin/complaints/{complaint}/close', [ComplaintController::class, 'close']);
        Route::get('/admin/logs', [AdminController::class, 'logs']);
        Route::get('/admin/languages', [LanguageController::class, 'all']);
        Route::post('/admin/languages', [LanguageController::class, 'store']);
        Route::patch('/admin/languages/{code}', [LanguageController::class, 'update']);
        Route::patch('/admin/languages/{code}/deactivate', [LanguageController::class, 'deactivate']);
        Route::patch('/admin/languages/{code}/reactivate', [LanguageController::class, 'reactivate']);
        Route::get('/admin/translations/{code}', [LanguageController::class, 'getTranslations']);
        Route::post('/admin/translations/{code}', [LanguageController::class, 'saveTranslations']);
        Route::get('/admin/users', [AdminController::class, 'users']);
        Route::get('/admin/books', [AdminController::class, 'books']);
        Route::get('/admin/swaps', [AdminController::class, 'swaps']);
        Route::get('/admin/ratings', [AdminController::class, 'ratings']);
        Route::get('/admin/stats', [AdminController::class, 'stats']);
        Route::patch('/admin/users/{user}/block', [AdminController::class, 'blockUser']);
        Route::patch('/admin/users/{user}/unblock', [AdminController::class, 'unblockUser']);
        Route::patch('/admin/users/{user}/make-admin', [AdminController::class, 'makeAdmin']);
        Route::patch('/admin/users/{user}/remove-admin', [AdminController::class, 'removeAdmin']);
        Route::delete('/admin/books/{book}', [AdminController::class, 'deleteBook']);
        Route::patch('/admin/books/{book}/review', [AdminController::class, 'reviewBook']);
        Route::patch('/admin/books/{book}/unreview', [AdminController::class, 'unreviewBook']);
        Route::post('/admin/books/merge', [AdminController::class, 'mergeBooks']);
        Route::get('/admin/alerts', [AdminAlertController::class, 'index']);
        Route::get('/admin/alerts/count', [AdminAlertController::class, 'count']);
        Route::patch('/admin/alerts/{alert}/resolve', [AdminAlertController::class, 'resolve']);
        Route::patch('/admin/alerts/{alert}/dismiss', [AdminAlertController::class, 'dismiss']);
        Route::patch('/admin/alerts/{alert}/reopen', [AdminAlertController::class, 'reopen']);
        Route::put('/admin/books/{book}', [AdminController::class, 'updateBook']);
        Route::patch('/admin/books/{book}/split', [AdminController::class, 'splitBook']);
        Route::patch('/admin/swaps/{swap}/accept', [AdminController::class, 'acceptSwap']);
        Route::patch('/admin/swaps/{swap}/decline', [AdminController::class, 'declineSwap']);
        Route::delete('/admin/swaps/{swap}', [AdminController::class, 'deleteSwap']);
    });
});
