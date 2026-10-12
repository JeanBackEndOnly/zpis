<?php

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

// Notifications for the signed-in user. Open to every role (admin, hr, head, payroll, employee);
// each person only ever sees their own. Registered in bootstrap/app.php under the /api prefix.
Route::middleware(['auth:sanctum', 'throttle:notifications'])
    ->prefix('notifications')
    ->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
        Route::post('read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::post('{notification}/read', [NotificationController::class, 'markRead'])
            ->whereUuid('notification')
            ->name('notifications.read');
    });