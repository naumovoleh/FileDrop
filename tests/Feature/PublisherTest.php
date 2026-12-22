<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublisherTest extends TestCase
{
    use RefreshDatabase;

    public function test_competing_publisher_skips_the_outbox_until_the_lock_expires(): void
    {
        $this->freezeTime();
        DB::table('notification_outbox')->insert([
            'event_id' => Str::uuid(), 'document_id' => Str::uuid(), 'reason' => 'manual',
            'recipient' => 'saved@example.test', 'deleted_at' => now(),
        ]);
        $connection = $this->mock(AbstractConnection::class);
        $connection->shouldReceive('channel')->once()->andThrow(new AMQPTimeoutException);
        $connection->shouldReceive('isConnected')->andReturn(false);

        $this->assertTrue(Cache::lock('notifications:publish', 60)->get());
        $this->artisan('notifications:publish')->expectsOutput('Another publisher is running.')->assertSuccessful();
        $this->assertDatabaseCount('notification_outbox', 1);

        $this->travel(61)->seconds();
        $this->artisan('notifications:publish')->assertFailed();
        $this->assertTrue(Cache::lock('notifications:publish', 60)->get());
    }

    public static function failures(): iterable
    {
        foreach (['nack', 'return then ack', 'timeout', 'no confirmation'] as $case) {
            yield $case => [$case];
        }
    }

    #[DataProvider('failures')]
    public function test_retry_reuses_payload_and_only_confirmed_routed_messages_are_removed(string $case): void
    {
        $event = [
            'event_id' => (string) Str::uuid(), 'document_id' => (string) Str::uuid(),
            'reason' => 'manual', 'recipient' => 'saved@example.test', 'deleted_at' => '2026-12-22 12:00:04',
        ];
        DB::table('notification_outbox')->insert($event);
        config(['filedrop.recipient' => 'changed@example.test']);

        $connection = $this->mock(AbstractConnection::class);
        $channel = Mockery::mock(AMQPChannel::class);
        $connection->shouldReceive('channel')->twice()->andReturn($channel);
        $connection->shouldReceive('isConnected')->andReturn(false);
        $channel->shouldReceive('queue_declare')->twice()->with('filedrop.email.requests', false, true, false, false);
        $channel->shouldReceive('confirm_select')->twice();
        $handlers = [];
        foreach (['set_ack_handler', 'set_nack_handler', 'set_return_listener'] as $handler) {
            $channel->shouldReceive($handler)->twice()->andReturnUsing(function (callable $fn) use (&$handlers, $handler): void {
                $handlers[$handler] = $fn;
            });
        }
        $messages = [];
        $channel->shouldReceive('basic_publish')->twice()
            ->with(Mockery::type(AMQPMessage::class), '', 'filedrop.email.requests', true)
            ->andReturnUsing(function (AMQPMessage $message) use (&$messages): void {
                $messages[] = $message;
            });
        $channel->shouldReceive('wait_for_pending_acks_returns')->twice()->with(5)
            ->andReturnUsing(function () use (&$handlers, &$messages, $case): void {
                if (count($messages) === 2) {
                    $handlers['set_ack_handler']();
                } elseif ($case === 'return then ack') {
                    $handlers['set_return_listener']();
                    $handlers['set_ack_handler']();
                } elseif ($case === 'nack') {
                    $handlers['set_nack_handler']();
                } elseif ($case === 'timeout') {
                    throw new AMQPTimeoutException;
                }
            });

        $this->artisan('notifications:publish')->assertFailed();
        $this->assertDatabaseHas('notification_outbox', $event);
        $this->artisan('notifications:publish')->assertSuccessful();
        $this->assertDatabaseCount('notification_outbox', 0);
        $this->assertSame($messages[0]->body, $messages[1]->body);
        $this->assertSame($event['event_id'], $messages[1]->get('message_id'));
        $this->assertEquals([
            'schema_version' => 1, 'type' => 'document.deleted', 'deleted_at' => '2026-12-22T12:00:04Z',
        ] + $event, json_decode($messages[0]->body, true, flags: JSON_THROW_ON_ERROR));
    }
}
