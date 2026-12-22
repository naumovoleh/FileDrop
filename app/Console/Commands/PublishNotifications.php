<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\NotificationPublisher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AbstractConnection;
use Throwable;

final class PublishNotifications extends Command
{
    protected $signature = 'notifications:publish';

    protected $description = 'Publish pending deletion notifications to RabbitMQ';

    public function handle(AbstractConnection $connection): int
    {
        // Direct Artisan calls bypass the scheduler's overlap protection.
        $result = Cache::lock('notifications:publish', 60)->get(fn () => $this->publish($connection));
        if ($result === false) {
            $this->info('Another publisher is running.');

            return self::SUCCESS;
        }

        return $result;
    }

    private function publish(AbstractConnection $connection): int
    {
        // Leave time for the last broker confirmation before the lock expires.
        $deadline = hrtime(true) + 35_000_000_000;
        $publisher = null;
        $sent = 0;
        try {
            do {
                $batch = DB::table('notification_outbox')->orderBy('deleted_at')->orderBy('event_id')->limit(100)->get();
                foreach ($batch as $event) {
                    $publisher ??= new NotificationPublisher($connection->channel());
                    if (hrtime(true) >= $deadline) {
                        break 2;
                    }
                    $publisher->publish($event);
                    DB::table('notification_outbox')->where('event_id', $event->event_id)->delete();
                    $sent++;
                }
            } while ($batch->count() === 100);
        } catch (Throwable $error) {
            Log::warning('Notification publishing interrupted.', [
                'event_id' => $event->event_id ?? null,
                'error' => $error::class,
            ]);
            $this->error('Publish failed. Unconfirmed events remain in the outbox.');

            return self::FAILURE;
        } finally {
            if ($connection->isConnected()) {
                $connection->close();
            }
        }

        $this->info("Published $sent notification(s).");

        return self::SUCCESS;
    }
}
