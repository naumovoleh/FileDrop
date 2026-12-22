<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Models\Document;
use App\Services\NotificationPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpAmqpLib\Connection\AbstractConnection;
use Tests\Documents;
use Tests\TestCase;

final class RabbitMqTest extends TestCase
{
    use RefreshDatabase;

    public function test_lifecycle_recovers_after_an_unavailable_endpoint_on_an_isolated_vhost(): void
    {
        $vhost = 'filedrop-test-'.Str::uuid();
        $user = config('filedrop.rabbitmq.user');
        $api = Http::baseUrl('http://rabbitmq:15672/api')->withBasicAuth($user, config('filedrop.rabbitmq.password'));
        $api->put("vhosts/$vhost", ['description' => 'Disposable FileDrop test'])->throw();

        try {
            $api->put("permissions/$vhost/$user", ['configure' => '.*', 'write' => '.*', 'read' => '.*'])->throw();
            config([
                'filedrop.rabbitmq.host' => 'rabbitmq', 'filedrop.rabbitmq.vhost' => $vhost,
                'filedrop.rabbitmq.port' => 1, 'filedrop.recipient' => 'integration@example.test',
            ]);

            Storage::fake('local');
            $this->withSession(['owner_id' => (string) Str::uuid()]);
            foreach (['manual', 'expired'] as $reason) {
                $file = UploadedFile::fake()->createWithContent('same.pdf', Documents::pdf());
                $id = $this->postJson('/documents', ['file' => $file])->assertCreated()->json('id');
                if ($reason === 'manual') {
                    $this->deleteJson('/documents/'.$id)->assertNoContent();
                } else {
                    $this->travel(24)->hours();
                    $this->artisan('documents:cleanup')->assertSuccessful();
                }
            }

            $this->assertDatabaseCount(Document::class, 0);
            Storage::disk('local')->assertDirectoryEmpty('documents');
            $this->artisan('notifications:publish')->assertFailed();
            $events = DB::table('notification_outbox')->orderBy('deleted_at')->get();
            $this->assertSame(['manual', 'expired'], $events->pluck('reason')->all());

            config(['filedrop.rabbitmq.port' => 5672]);
            $this->artisan('notifications:publish')->assertSuccessful();
            $this->assertDatabaseCount('notification_outbox', 0);
            $queue = NotificationPublisher::QUEUE;
            $this->assertTrue($api->get("queues/$vhost/$queue")->throw()->json('durable'));
            $connection = app(AbstractConnection::class);
            $channel = $connection->channel();
            foreach ($events as $event) {
                $message = $channel->basic_get($queue, true);
                $this->assertNotNull($message);
                $this->assertSame(2, $message->get('delivery_mode'));
                $this->assertSame('application/json', $message->get('content_type'));
                $this->assertSame($event->event_id, $message->get('message_id'));
                $data = json_decode($message->body, true, flags: JSON_THROW_ON_ERROR);
                $this->assertSame($event->document_id, $data['document_id']);
                $this->assertSame($event->reason, $data['reason']);
                $this->assertSame('integration@example.test', $data['recipient']);
            }
            $this->assertNull($channel->basic_get($queue, true));
            $connection->close();
        } finally {
            $api->delete("vhosts/$vhost")->throw();
        }
    }
}
