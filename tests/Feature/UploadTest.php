<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Documents;
use Tests\TestCase;

final class UploadTest extends TestCase
{
    use RefreshDatabase;

    private string $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = (string) Str::uuid();
        $this->withSession(['owner_id' => $this->owner]);
    }

    public function test_private_uploads_use_actual_bytes_and_fixed_lifetime(): void
    {
        $this->travelTo(now()->startOfSecond());
        foreach (['PDF', 'DOCX'] as $extension) {
            $bytes = $extension === 'PDF' ? Documents::pdf(10_000_000) : Documents::docx(size: 10_000_000);
            $file = UploadedFile::fake()->createWithContent("Plan.$extension", $bytes)->mimeType('text/plain');
            $result = $this->postJson('/documents', ['file' => $file, 'owner_id' => 'fake'])->assertCreated();
            $document = Document::findOrFail($result->json('id'));
            $result->assertExactJson(['id' => $document->id]);
            $this->assertTrue(Str::isUuid($document->id));
            $this->assertSame("Plan.$extension", $document->original_name);
            $this->assertSame(10_000_000, $document->size_bytes);
            $this->assertSame($this->owner, $document->owner_id);
            $this->assertTrue($document->uploaded_at->equalTo(now()));
            $this->assertTrue($document->expires_at->equalTo(now()->addHours(24)));
            $this->assertSame($bytes, Storage::disk('local')->get("documents/{$document->id}.".strtolower($extension)));
        }
        $this->get('/my-files')->assertOk()->assertSee('10 MB')->assertSee('20 MB');
        $this->assertDatabaseCount('notification_outbox', 0);
    }

    public static function invalidFiles(): iterable
    {
        yield 'empty' => ['a.pdf', ''];
        yield 'oversized PDF' => ['a.pdf', fn () => Documents::pdf(10_000_001)];
        yield 'oversized DOCX' => ['a.docx', fn () => Documents::docx(size: 10_000_001)];
        yield 'wrong suffix' => ['a.docx', Documents::pdf()];
        yield 'wrong signature' => ['a.pdf', 'text'];
        yield 'path' => ['../a.pdf', Documents::pdf()];
        yield 'blank Unicode stem' => ["\u{00a0}.\u{2003}.pdf", Documents::pdf()];
        yield 'control' => ["x\n.pdf", Documents::pdf()];
        yield 'unsupported' => ['a.exe', Documents::pdf()];
        yield 'ordinary zip' => ['a.docx', fn () => Documents::docx([
            '[Content_Types].xml' => null, '_rels/.rels' => null, 'word/document.xml' => null, 'a.txt' => 'text',
        ])];
        yield 'encrypted' => ['a.docx', fn () => Documents::docx(encrypt: true)];
        foreach ([
            'missing' => ['_rels/.rels' => null],
            'traversal' => ['../x' => 'text'],
            'duplicate' => ['Word/Document.xml' => 'text'],
            'macro' => ['word/vbaProject.bin' => 'bin'],
            'bad root' => ['word/document.xml' => '<doc/>'],
            'bad type' => ['[Content_Types].xml' => '<Types/>'],
            'override outside content types namespace' => [
                '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                    <Override xmlns="" PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
                </Types>',
            ],
            'malformed' => ['word/document.xml' => '<document>'],
            'doctype' => ['_rels/.rels' => '<!DOCTYPE Relationships><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>'],
        ] as $label => $parts) {
            yield $label => ['a.docx', fn () => Documents::docx($parts)];
        }
        yield 'large XML' => ['a.docx', fn () => Documents::docx(['word/document.xml' => str_repeat('a', 8388609)])];
        yield 'expanded total' => ['a.docx', function (): string {
            $part = tmpfile();
            ftruncate($part, 50 * 1024 * 1024);

            return Documents::docx(['media.bin' => $part]);
        }];
        yield 'too many parts' => ['a.docx', fn () => Documents::docx(array_fill_keys(
            array_map(fn (int $i): string => "p$i", range(1, 998)), 'x'
        ))];
    }

    #[DataProvider('invalidFiles')]
    public function test_rejects_bad_files(string $name, string|callable $bytes): void
    {
        $file = UploadedFile::fake()->createWithContent($name, value($bytes));
        $this->postJson('/documents', ['file' => $file])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('documents', 0);
        Storage::disk('local')->assertDirectoryEmpty('/');
    }

    public function test_session_and_single_file_are_required(): void
    {
        $file = UploadedFile::fake()->createWithContent('a.pdf', Documents::pdf());
        $this->postJson('/documents', ['file' => [$file]])->assertUnprocessable();
        $this->postJson('/documents', ['file' => $file, 'more' => $file])->assertUnprocessable();
        $this->flushSession();
        $this->postJson('/documents', ['file' => $file])->assertStatus(419);
        $this->get('/')->assertSessionHas('owner_id')->assertDontSee($this->owner)
            ->assertSee('data-max-bytes="10000000"', false)->assertSee('up to 10 MB');
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_failed_insert_removes_only_the_new_upload(): void
    {
        $file = UploadedFile::fake()->createWithContent('same.pdf', Documents::pdf());
        $this->postJson('/documents', ['file' => $file])->assertCreated();
        $first = Document::sole();
        Document::creating(fn () => throw new RuntimeException('Insert failed'));
        $this->postJson('/documents', ['file' => $file])->assertStatus(503);
        $this->assertSame([$first->path()], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseCount('notification_outbox', 0);
    }

    public function test_lost_commit_acknowledgement_preserves_a_recorded_object(): void
    {
        Event::listen(TransactionCommitted::class, fn () => throw new RuntimeException('Lost reply'));
        $file = UploadedFile::fake()->createWithContent('saved.pdf', Documents::pdf());
        $this->postJson('/documents', ['file' => $file])->assertStatus(503);
        Storage::disk('local')->assertExists(Document::sole()->path());
        $this->assertDatabaseCount('notification_outbox', 0);
    }

    public function test_missing_csrf_token_is_rejected_outside_the_testing_bypass(): void
    {
        $this->app['env'] = 'local';
        $this->postJson('/documents')->assertStatus(419);
    }

    public function test_partial_write_is_compensated(): void
    {
        $disk = Storage::disk('local');
        $mock = \Mockery::mock($disk)->makePartial();
        $mock->shouldReceive('putFileAs')->once()->andReturnUsing(function ($dir, $file, $name) use ($disk): bool {
            $disk->put("$dir/$name", 'partial');

            return false;
        });
        Storage::set('local', $mock);
        $file = UploadedFile::fake()->createWithContent('a.pdf', Documents::pdf());
        $this->postJson('/documents', ['file' => $file])->assertStatus(503);
        $disk->assertDirectoryEmpty('/');
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('notification_outbox', 0);
    }

    public function test_list_and_totals_only_cover_visible_session_documents_across_pages(): void
    {
        $now = now()->startOfSecond();
        $this->travelTo($now);
        $row = [
            'owner_id' => $this->owner, 'disk' => 'local', 'original_name' => 'original.pdf',
            'extension' => 'pdf', 'uploaded_at' => $now, 'expires_at' => $now->copy()->addDay(), 'size_bytes' => 100,
        ];
        foreach (range(0, 20) as $i) {
            DB::table('documents')->insert([
                'id' => Str::uuid(), 'display_name' => "File <$i>", 'uploaded_at' => $now->copy()->subSeconds($i),
                'expires_at' => $now->copy()->addDay()->subSeconds($i),
            ] + $row);
        }
        foreach ([['owner_id' => Str::uuid()], ['expires_at' => $now], ['deletion_reason' => 'manual']] as $hidden) {
            DB::table('documents')->insert($hidden + ['id' => Str::uuid(), 'display_name' => 'hidden'] + $row);
        }
        $this->get('/my-files')->assertOk()->assertSee('21 files')->assertSee('2100 bytes')
            ->assertSee('data-next="'.$now->copy()->addDay()->subSeconds(20)->timestamp.'"', false)
            ->assertSee('File <0>.pdf')->assertDontSee('File <20>.pdf')->assertDontSee('hidden.pdf')
            ->assertDontSee($this->owner)->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/my-files?page=2')->assertSee('File <20>.pdf')->assertSee('2100 bytes');
        $this->get('/my-files?page=500')->assertSee('Page 2 of 2')->assertSee('File <20>.pdf');
        $this->flushSession();
        $this->get('/my-files')->assertSee('0 files')->assertSee('0 bytes')->assertDontSee('File <0>.pdf');
    }
}
