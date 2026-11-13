<?php

namespace App\Notifications;

use App\Support\RentoBrand;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class RentoNotification extends Notification
{
    use Queueable;

    public readonly string $title;

    public readonly string $body;

    /** @var array<string, mixed> */
    public readonly array $data;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $eventType,
        string $title,
        string $body,
        array $data = [],
    ) {
        $this->title = RentoBrand::text($title);
        $this->body = RentoBrand::text($body);
        $this->data = RentoBrand::values($data);
    }

    /**
     * Persist in-app notifications immediately. Push delivery is queued separately.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Keep Laravel's notification type aligned with the Flutter event type.
     */
    public function databaseType(object $notifiable): string
    {
        return $this->eventType;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return array_merge([
            'title' => $this->title,
            'body' => $this->body,
            'type' => $this->eventType,
        ], $this->data);
    }

    /**
     * @return array{title: string, body: string, data: array<string, string>}
     */
    public function toFcmPayload(): array
    {
        $data = ['type' => $this->eventType];

        foreach ($this->data as $key => $value) {
            if ($value !== null && is_scalar($value)) {
                $data[$key] = (string) $value;
            }
        }

        return [
            'title' => $this->title,
            'body' => $this->body,
            'data' => $data,
        ];
    }
}
