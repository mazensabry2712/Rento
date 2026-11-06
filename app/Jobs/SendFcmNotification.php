<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\FcmSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendFcmNotification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{title: string, body: string, data: array<string, string>}  $payload
     */
    public function __construct(
        public readonly int $userId,
        public readonly array $payload,
    ) {}

    public int $tries = 3;

    /**
     * Deliver the notification to all devices currently registered to the user.
     */
    public function handle(FcmSender $sender): void
    {
        $user = User::query()->find($this->userId);

        if ($user !== null) {
            $sender->sendToUser($user, $this->payload);
        }
    }
}
