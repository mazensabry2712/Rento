<?php

namespace App\Jobs;

use App\Models\FirebaseBroadcast;
use App\Models\User;
use App\Enums\UserRole;
use App\Services\FcmSender;
use App\Services\NotificationDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SendFirebaseBroadcast implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly int $broadcastId,
    ) {}

    public function handle(FcmSender $sender, NotificationDispatcher $dispatcher): void
    {
        $broadcast = FirebaseBroadcast::query()->find($this->broadcastId);

        if ($broadcast === null) {
            return;
        }

        if (! $sender->isConfigured()) {
            $broadcast->update(['status' => 'failed']);

            return;
        }

        $broadcast->update([
            'status' => 'processing',
            'started_at' => now(),
        ]);

        $recipients = User::query()
            ->whereIn('role', ['student', 'tenant', ...UserRole::propertyManagerValues()])
            ->where('status', 'approved')
            ->when($broadcast->audience !== 'all', function ($query) use ($broadcast): void {
                $roles = $broadcast->audience === 'owner'
                    ? UserRole::propertyManagerValues()
                    : [$broadcast->audience];

                $query->whereIn('role', $roles);
            })
            ->select(['id'])
            ->orderBy('id');

        $recipients->chunkById(100, function ($users) use ($broadcast, $dispatcher): void {
            foreach ($users as $user) {
                $dispatcher->send(
                    $user,
                    'admin_broadcast',
                    $broadcast->title,
                    $broadcast->body,
                    ['broadcast_id' => (string) $broadcast->id],
                );
            }

            $broadcast->increment('processed_count', $users->count());
        });

        $broadcast->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        FirebaseBroadcast::query()
            ->whereKey($this->broadcastId)
            ->update(['status' => 'failed']);
    }
}
