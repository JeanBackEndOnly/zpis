<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The signed-in user's own notifications. Every role (admin, hr, head, payroll, employee)
 * uses these endpoints, and every query is limited to the logged-in user.
 */
class NotificationController extends Controller
{
    /**
     * GET /notifications?per_page=20&unread=1
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $perPage = max(1, min(50, $request->integer('per_page', 15)));

            $query = $request->boolean('unread')
                ? $user->unreadNotifications()
                : $user->notifications();

            $page = $query->paginate($perPage)->through(fn (DatabaseNotification $n) => $this->present($n));

            return response()->json([
                'status'       => 1,
                'message'      => 'Notifications retrieved successfully.',
                'data'         => $page,
                'unread_count' => $user->unreadNotifications()->count(),
            ]);
        } catch (Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /notifications/unread-count
     */
    public function unreadCount(Request $request): JsonResponse
    {
        try {
            return response()->json([
                'status'  => 1,
                'message' => 'Unread count retrieved successfully.',
                'data'    => ['count' => $request->user()->unreadNotifications()->count()],
            ]);
        } catch (Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /notifications/{notification}/read
     */
    public function markRead(Request $request, string $notification): JsonResponse
    {
        try {
            $user = $request->user();

            // Only the owner's notifications can be found here
            $item = $user->notifications()->whereKey($notification)->first();

            if ($item === null) {
                return response()->json(['status' => 0, 'message' => 'Notification not found.'], 404);
            }

            $item->markAsRead();

            return response()->json([
                'status'  => 1,
                'message' => 'Notification marked as read.',
                'data'    => ['unread_count' => $user->unreadNotifications()->count()],
            ]);
        } catch (Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /notifications/read-all
     */
    public function markAllRead(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $user->unreadNotifications()->update(['read_at' => now()]);

            return response()->json([
                'status'  => 1,
                'message' => 'All notifications marked as read.',
                'data'    => ['unread_count' => 0],
            ]);
        } catch (Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Only the fields the screen needs (nothing else from the stored data is sent).
     *
     * @return array<string, mixed>
     */
    private function present(DatabaseNotification $notification): array
    {
        $data = (array) $notification->data;

        return [
            'id'            => $notification->id,
            'type'          => $data['type'] ?? null,
            'title'         => $data['title'] ?? 'Notification',
            'message'       => $data['message'] ?? '',
            'severity'      => $data['severity'] ?? 'info',
            'employee_name' => $data['employee_name'] ?? null,
            'alert_date'    => $data['alert_date'] ?? null,
            'for_self'      => (bool) ($data['for_self'] ?? false),
            'payroll_period_id' => isset($data['payroll_period_id']) ? (int) $data['payroll_period_id'] : null,
            'read_at'       => $notification->read_at?->toIso8601String(),
            'created_at'    => $notification->created_at?->toIso8601String(),
        ];
    }

    private function serverError(Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status'  => 0,
            'message' => 'Something went wrong. Please try again.',
        ], 500);
    }
}