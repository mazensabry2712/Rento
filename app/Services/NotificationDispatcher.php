<?php

namespace App\Services;

use App\Jobs\SendFcmNotification;
use App\Models\User;
use App\Notifications\SmsArkNotification;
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
        $notification = new SmsArkNotification($eventType, $title, $body, $data);

        try {
            $recipient->notify($notification);
        } catch (Throwable $exception) {
            Log::error('SMS Ark database notification could not be stored.', [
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
            Log::warning('SMS Ark FCM notification could not be queued.', [
                'user_id' => $recipient->id,
                'notification_type' => $eventType,
                'exception' => $exception::class,
            ]);
        }
    }
}
