<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Notifications\Services\NotificationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * GET /api/v1/{role}/notifications
     * Paginated list of notifications for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Notification::where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->orderByDesc('created_at');

        // Optional: filter unread only
        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $notifications = $query->paginate(30);

        return response()->json([
            'data' => $notifications->map(fn (Notification $n) => [
                'id'           => $n->id,
                'uuid'         => $n->uuid,
                'type'         => $n->type,
                'title'        => $n->title,
                'body'         => $n->body,
                'data'         => $n->data,
                'channel'      => $n->channel,
                'status'       => $n->status,
                'read_at'      => $n->read_at?->toIso8601String(),
                'sent_at'      => $n->sent_at?->toIso8601String(),
                'created_at'   => $n->created_at?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page'    => $notifications->lastPage(),
                'total'        => $notifications->total(),
                'per_page'     => $notifications->perPage(),
            ],
            'unread_count' => Notification::where('notifiable_type', User::class)
                ->where('notifiable_id', $user->id)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    /**
     * POST /api/v1/{role}/notifications/{id}/read
     * Mark a single notification as read.
     */
    public function markRead(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $notification = Notification::where('id', $id)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->firstOrFail();

        $notification->markRead();

        return response()->json(['message' => 'Notification marked as read.']);
    }

    /**
     * POST /api/v1/{role}/notifications/read-all
     * Mark all notifications for the user as read.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $count = $this->notifications->markAllRead($request->user());

        return response()->json(['message' => "Marked {$count} notification(s) as read."]);
    }

    /**
     * POST /api/v1/auth/fcm-token
     * Register or refresh an FCM device token.
     */
    public function registerToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token'       => ['required', 'string', 'max:500'],
            'platform'    => ['required', Rule::in(['android', 'ios'])],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $this->notifications->registerToken(
            $request->user(),
            $validated['token'],
            $validated['platform'],
            $validated['device_name'] ?? null,
        );

        return response()->json(['message' => 'FCM token registered.']);
    }
}
