<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Documents;
use Tests\TestCase;

final class LifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Document $document;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        config(['filedrop.recipient' => 'deletions@example.test']);
        Storage::fake('local');
        $this->withSession(['owner_id' => (string) Str::uuid()]);
        $this->document = $this->upload();
        $this->url = '/documents/'.$this->document->id;
    }

    private function upload(): Document
    {
        $file = UploadedFile::fake()->createWithContent('first.pdf', Documents::pdf());
        $response = $this->postJson('/documents', ['file' => $file])->assertCreated();

        return Document::findOrFail($response->json('id'));
    }

    private function assertInaccessible(): void
    {
        $this->get($this->url.'/download')->assertNotFound();
        $this->patchJson($this->url, ['display_name' => 'new'])->assertNotFound();
        $this->patchJson($this->url, [])->assertNotFound();
        $this->deleteJson($this->url)->assertNotFound();
        $this->get('/my-files')->assertDontSee('first.pdf')->assertSee('0 bytes');
    }

    public function test_rename_only_changes_stem_and_download_streams_original_bytes(): void
    {
        $old = $this->document->getAttributes();
        $this->patchJson($this->url, [
            'display_name' => " \u{00a0}Budget & costs\u{3000} ", 'extension' => 'docx', 'expires_at' => '2099-12-31',
        ])->assertNoContent();
        $old['display_name'] = 'Budget & costs';
        $this->assertSame($old, $this->document->refresh()->getAttributes());
        $response = $this->get($this->url.'/download')->assertOk()->assertDownload('Budget & costs.pdf')
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertSame(Documents::pdf(), $response->streamedContent());
        $this->get('/my-files')->assertSee('Budget & costs.pdf')->assertDontSee('first.pdf');
    }

    public function test_invalid_renames_do_not_touch_metadata(): void
    {
        foreach ([' ', "\u{00a0}\u{2003}", "x.pdf\u{00a0}", 'x.pdf', 'a.exe', 'other.docx', '../file', 'a\\b', "bad\n", str_repeat('x', 151)] as $stem) {
            $this->patchJson($this->url, ['display_name' => $stem])->assertUnprocessable();
        }
        $this->assertSame('first', $this->document->refresh()->display_name);
    }

    public function test_file_actions_identify_the_document_and_escape_its_name(): void
    {
        $stem = 'Notes "A" & <draft>';
        $this->patchJson($this->url, ['display_name' => $stem])->assertNoContent();

        $page = $this->get('/my-files')->assertOk()
            ->assertSeeText($stem.'.pdf')
            ->assertSee('data-name="'.e($stem).'"', false)
            ->assertDontSee('<draft>', false)
            ->assertSee('datetime="'.$this->document->expires_at->toIso8601ZuluString().'"', false);

        foreach (['Download', 'Rename', 'Delete'] as $action) {
            $page->assertSee('aria-label="'.$action.' '.e($stem).'.pdf"', false);
        }
    }

    public function test_foreign_lost_and_unknown_sessions_get_identical_denials(): void
    {
        $this->withSession(['owner_id' => (string) Str::uuid()]);
        $this->assertInaccessible();
        $this->flushSession();
        $this->assertInaccessible();
        $this->withSession(['owner_id' => $this->document->owner_id]);
        $this->url = '/documents/'.Str::uuid();
        $this->get($this->url.'/download')->assertNotFound();
        $this->deleteJson($this->url)->assertNotFound();
        $this->assertModelExists($this->document);
        Storage::disk('local')->assertExists($this->document->path());
        $this->assertDatabaseCount('notification_outbox', 0);
    }

    public function test_deadline_is_enforced_before_cleanup_and_expiry_is_idempotent(): void
    {
        $this->travelTo($this->document->expires_at->subSecond());
        $this->artisan('documents:cleanup')->assertSuccessful();
        $this->get($this->url.'/download')->assertOk();
        $this->get('/my-files')->assertSee('first.pdf');

        $this->travel(1)->seconds();
        $this->assertInaccessible();
        $this->travel(1)->seconds();
        $this->assertInaccessible();
        Storage::disk('local')->assertExists($this->document->path());
        $this->artisan('documents:cleanup')->assertSuccessful();
        $this->artisan('documents:cleanup')->assertSuccessful();
        $this->assertFinalized('expired');
    }

    public function test_download_from_an_unconfigured_disk_shows_recovery_guidance(): void
    {
        $this->document->disk = 'unavailable';
        $this->document->save();

        $this->get($this->url.'/download')->assertStatus(503)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Try again later')->assertSee('href="/my-files"', false);
        $this->getJson($this->url.'/download')->assertStatus(503)
            ->assertJsonPath('message', 'File unavailable. Try again later.');
    }

    public function test_removing_a_missing_file_and_repeating_delete_emits_one_event(): void
    {
        Storage::disk('local')->delete($this->document->path());
        $this->get($this->url.'/download')->assertStatus(503)
            ->assertSee('Try again later')->assertSee('href="/my-files"', false)
            ->assertHeader('Cache-Control', 'no-store, private')->assertDontSee($this->document->path());
        $this->getJson($this->url.'/download')->assertStatus(503)
            ->assertJsonPath('message', 'File unavailable. Try again later.');
        $this->deleteJson($this->url)->assertNoContent();
        $this->deleteJson($this->url)->assertNotFound();
        $this->assertFinalized('manual');
    }

    public function test_unavailable_disk_keeps_manual_claim_and_does_not_block_other_files(): void
    {
        $disk = Storage::disk('local');
        $this->document->disk = 'unavailable';
        $this->document->save();
        $this->deleteJson($this->url)->assertStatus(202);
        $this->assertInaccessible();
        $disk->assertExists($this->document->path());
        $this->assertDatabaseCount('notification_outbox', 0);

        $other = $this->upload();
        $this->travel(25)->hours();
        $this->artisan('documents:cleanup')->assertFailed();
        $this->assertModelMissing($other);
        $this->assertDatabaseHas('notification_outbox', ['document_id' => $other->id, 'reason' => 'expired']);
        $this->assertSame('manual', $this->document->refresh()->deletion_reason);
        Storage::set('unavailable', $disk);
        $this->artisan('documents:cleanup')->assertSuccessful();
        $this->assertFinalized('manual', 2);
    }

    public function test_failed_outbox_insert_is_retried_after_disk_deletion(): void
    {
        DB::table('notification_outbox')->insert([
            'event_id' => Str::uuid(), 'document_id' => $this->document->id, 'reason' => 'manual',
            'recipient' => 'conflict@example.test', 'deleted_at' => now(),
        ]);
        $this->deleteJson($this->url)->assertStatus(202);
        Storage::disk('local')->assertMissing($this->document->path());
        $this->assertSame('manual', $this->document->refresh()->deletion_reason);
        DB::table('notification_outbox')->where('document_id', $this->document->id)->delete();
        $this->artisan('documents:cleanup')->assertSuccessful();
        $this->assertFinalized('manual');
    }

    public function test_finalization_rolls_back_both_changes_and_retries_with_a_valid_recipient(): void
    {
        Document::deleting(fn () => throw new RuntimeException('Rollback after insert'));
        $this->deleteJson($this->url)->assertStatus(202);
        $this->assertDatabaseCount('notification_outbox', 0);
        $this->assertModelExists($this->document);
        Document::flushEventListeners();

        config(['filedrop.recipient' => 'invalid']);
        $this->artisan('documents:cleanup')->assertFailed();
        $this->assertDatabaseCount('notification_outbox', 0);
        config(['filedrop.recipient' => 'deletions@example.test']);
        $this->artisan('documents:cleanup')->assertSuccessful();
        $this->assertFinalized('manual');
    }

    private function assertFinalized(string $reason, int $count = 1): void
    {
        Storage::disk('local')->assertMissing($this->document->path());
        $this->assertModelMissing($this->document);
        $this->assertDatabaseCount('notification_outbox', $count);
        $this->assertDatabaseHas('notification_outbox', [
            'document_id' => $this->document->id, 'reason' => $reason,
            'recipient' => 'deletions@example.test', 'deleted_at' => now(),
        ]);
    }
}
