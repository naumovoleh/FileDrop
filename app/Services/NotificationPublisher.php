<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Carbon;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;
use stdClass;

final class NotificationPublisher
{
    public const string QUEUE = 'filedrop.email.requests';

    public function __construct(private readonly AMQPChannel $channel)
    {
        $channel->queue_declare(self::QUEUE, false, true, false, false);
        $channel->confirm_select();
    }

    public function publish(stdClass $event): void
    {
        $message = new AMQPMessage(json_encode([
            'schema_version' => 1,
            'event_id' => $event->event_id,
            'type' => 'document.deleted',
            'recipient' => $event->recipient,
            'document_id' => $event->document_id,
            'reason' => $event->reason,
            'deleted_at' => Carbon::parse($event->deleted_at, 'UTC')->toIso8601ZuluString(),
        ], JSON_THROW_ON_ERROR), [
            'content_type' => 'application/json',
            'message_id' => $event->event_id,
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
        ]);

        // Only one message is in flight. A mandatory return can precede an ack.
        $confirmed = false;
        $failed = false;
        $this->channel->set_ack_handler(function () use (&$confirmed): void {
            $confirmed = true;
        });
        $reject = function () use (&$failed): void {
            $failed = true;
        };
        $this->channel->set_nack_handler($reject);
        $this->channel->set_return_listener($reject);
        $this->channel->basic_publish($message, '', self::QUEUE, true);
        $this->channel->wait_for_pending_acks_returns(5);

        if (! $confirmed || $failed) {
            throw new RuntimeException('Notification was not confirmed and routed.');
        }
    }
}
