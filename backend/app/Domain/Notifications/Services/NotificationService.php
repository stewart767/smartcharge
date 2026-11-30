<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Notifications\Models\FcmToken;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * Create a new Notification record (queued for dispatch by the scheduler).
     */
    public function send(
        User   $user,
        string $type,
        string $title,
        string $body,
        array  $data = [],
        string $channel = 'push',
    ): Notification {
        return Notification::create([
            'notifiable_type' => User::class,
            'notifiable_id'   => $user->id,
            'type'            => $type,
            'title'           => $title,
            'body'            => $body,
            'data'            => $data,
            'channel'         => $channel,
            'status'          => 'pending',
            'scheduled_at'    => now(),
        ]);
    }

    /**
     * Actually dispatch a pending notification via FCM (or log if no key).
     */
    public function dispatch(Notification $notification): void
    {
        try {
            if ($notification->channel === 'push') {
                $this->sendPush($notification);
            } else {
                // in_app / sms channels: simply mark as sent (delivery handled client-side)
                $notification->markSent();
            }
        } catch (\Throwable $e) {
            Log::error('NotificationService: dispatch failed', [
                'notification_uuid' => $notification->uuid,
                'error'             => $e->getMessage(),
            ]);
            $notification->markFailed($e->getMessage());
        }
    }

    /**
     * Send all pending (scheduled_at <= now) notifications.
     * Called by the scheduler every minute.
     */
    public function dispatchPending(): int
    {
        $dispatched = 0;
        Notification::pending()->cursor()->each(function (Notification $n) use (&$dispatched): void {
            $this->dispatch($n);
            $dispatched++;
        });

        return $dispatched;
    }

    /**
     * Mark all unread notifications for a user as read.
     */
    public function markAllRead(User $user): int
    {
        return Notification::where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'status' => 'read']);
    }

    /**
     * Register or refresh an FCM device token for a user.
     */
    public function registerToken(User $user, string $token, string $platform = 'android', ?string $deviceName = null): FcmToken
    {
        return FcmToken::updateOrCreate(
            ['token' => $token],
            [
                'user_id'     => $user->id,
                'platform'    => $platform,
                'device_name' => $deviceName,
                'last_used_at'=> now(),
            ]
        );
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    private function sendPush(Notification $notification): void
    {
        $serverKey = config('services.fcm.server_key');

        // Resolve user (the morph may store any notifiable; we only support User now)
        $user = User::find($notification->notifiable_id);
        if (! $user) {
            $notification->markFailed('User not found');
            return;
        }

        $tokens = FcmToken::where('user_id', $user->id)->pluck('token')->all();

        if (empty($tokens)) {
            // No device tokens — mark sent so we don't retry endlessly
            Log::info('NotificationService: no FCM tokens for user', ['user_id' => $user->id]);
            $notification->markSent();
            return;
        }

        if (! $serverKey) {
            // FCM not configured — log and mark sent (pilot: rely on in-app polling)
            Log::warning('NotificationService: FCM server key not configured. Notification logged only.', [
                'notification_uuid' => $notification->uuid,
                'title'             => $notification->title,
            ]);
            $notification->markSent();
            return;
        }

        // FCM v1 HTTP payload (legacy HTTP API for simplicity; upgrade to v1 OAuth2 for production)
        $payload = [
            'registration_ids' => $tokens,
            'notification'     => [
                'title' => $notification->title,
                'body'  => $notification->body,
            ],
            'data' => array_merge($notification->data ?? [], [
                'type'              => $notification->type,
                'notification_uuid' => $notification->uuid,
            ]),
        ];

        $response = Http::withHeaders([
            'Authorization' => 'key=' . $serverKey,
            'Content-Type'  => 'application/json',
        ])->post('https://fcm.googleapis.com/fcm/send', $payload);

        if ($response->successful()) {
            $notification->markSent();
            Log::info('NotificationService: push sent', ['uuid' => $notification->uuid]);
        } else {
            throw new \RuntimeException('FCM error: ' . $response->body());
        }
    }
}
