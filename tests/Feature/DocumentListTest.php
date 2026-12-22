<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Documents;
use Tests\TestCase;

final class DocumentListTest extends TestCase
{
    // Both connections must see the committed upload, without an outer test transaction.
    use DatabaseTruncation;

    public function test_totals_and_rows_share_a_snapshot_during_deletion(): void
    {
        Storage::fake('local');
        $this->withSession(['owner_id' => (string) Str::uuid()]);
        $file = UploadedFile::fake()->createWithContent('snapshot.pdf', Documents::pdf());
        $id = $this->postJson('/documents', ['file' => $file])->assertCreated()->json('id');

        config(['database.connections.writer' => config('database.connections.mysql')]);
        DB::listen(function (QueryExecuted $query) use ($id): void {
            if (str_contains($query->sql, 'AS next_expiry')) {
                DB::connection('writer')->table('documents')->where('id', $id)->delete();
            }
        });

        $this->get('/my-files')->assertOk()->assertSee('1 file')->assertSee('snapshot.pdf');
        $this->assertDatabaseMissing('documents', ['id' => $id]);
        $this->get('/my-files')->assertOk()->assertSee('0 files')->assertDontSee('snapshot.pdf');
    }
}
