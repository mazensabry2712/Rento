<?php

namespace App\Services;

use App\Jobs\SendFcmNotification;
use App\Models\User;
use App\Notifications\RentoNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationDispatcher
{
    /**
     * Store an in-app notification and queue push delivery without making the
     * underlying booking/property operation fail if a notification subsystem
     * is temporarily unavailable.
     *
     * @param  array<string, scalar|null>  $data
     */
    public function send(
        User $recipient,
        string $eventType,
        string $title,
        string $body,
        array $data = [],
    ): void {
        $notification = new RentoNotification($eventType, $title, $body, $data);

        try {
            $recipient->notify($notification);
        } catch (Throwable $exception) {
            Log::error('Rento database notification could not be stored.', [
                'user_id' => $recipient->id,
                'notification_type' => $eventType,
                'exception' => $exception::class,
            ]);
        }

        try {
            if (app(FcmSender::class)->isConfigured()) {
                SendFcmNotification::dispatch($recipient->id, $notification->toFcmPayload());
            }
        } catch (Throwable $exception) {
            Log::warning('Rento FCM notification could not be queued.', [
                'user_id' => $recipient->id,
                'notification_type' => $eventType,
                'exception' => $exception::class,
            ]);
        }
    }
}
