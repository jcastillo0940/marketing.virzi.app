<?php

namespace App\Jobs;

use App\Domain\Audience\ArchivedTagException;
use App\Domain\Audience\TagKey;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ImportContacts implements ShouldQueue
{
    use Queueable;

    public const CHUNK_SIZE = 100;

    public int $tries = 3;

    public function __construct(public int $importId)
    {
        $this->onQueue('imports');
    }

    public function handle(): void
    {
        $hasMore = DB::transaction(function (): bool {
            $import = DB::table('imports')->where('id', $this->importId)->lockForUpdate()->first();
            if ($import === null || ! in_array($import->status, ['queued', 'processing'], true) || $import->rows === null) {
                return false;
            }

            /** @var list<array<string, mixed>> $rows */
            $rows = json_decode($import->rows, true, flags: JSON_THROW_ON_ERROR);
            $offset = (int) $import->processed_count;
            $chunk = array_slice($rows, $offset, self::CHUNK_SIZE);
            if ($chunk === []) {
                DB::table('imports')->where('id', $this->importId)->update([
                    'status' => 'completed', 'rows' => null, 'headers' => null, 'mapping' => null,
                    'updated_at' => now(),
                ]);

                return false;
            }

            $time = now();
            $created = 0;
            foreach ($chunk as $row) {
                $tagNames = $row['tags'] ?? [];
                unset($row['tags']);
                $inserted = DB::table('contacts')->insertOrIgnore([...$row, 'created_at' => $time, 'updated_at' => $time]);
                $created += $inserted;
                if ($inserted !== 1 || ! is_array($tagNames) || $tagNames === []) {
                    continue;
                }

                $tagNames = array_values(array_unique(array_filter(array_map(
                    static fn (mixed $name): string => is_string($name) ? TagKey::name($name) : '',
                    $tagNames,
                ))));
                $tagKeys = array_map(TagKey::fromName(...), $tagNames);
                $existingTags = DB::table('tags')->whereIn('tag_key', $tagKeys)->lockForUpdate()->get(['id', 'tag_key', 'archived_at']);
                if ($existingTags->contains(static fn (object $tag): bool => $tag->archived_at !== null)) {
                    throw new ArchivedTagException;
                }

                $contactId = (int) DB::table('contacts')->where('email_key', $row['email_key'])->value('id');
                $tagIds = [];
                foreach ($tagNames as $index => $name) {
                    $key = $tagKeys[$index];
                    DB::table('tags')->insertOrIgnore([
                        'name' => $name, 'tag_key' => $key,
                        'created_at' => $time, 'updated_at' => $time,
                    ]);
                    $tagIds[] = (int) DB::table('tags')->where('tag_key', $key)->value('id');
                }
                DB::table('contact_tags')->insertOrIgnore(array_map(
                    fn (int $tagId) => ['contact_id' => $contactId, 'tag_id' => $tagId],
                    array_unique($tagIds),
                ));
            }
            $processed = $offset + count($chunk);
            $done = $processed >= count($rows);

            DB::table('imports')->where('id', $this->importId)->update([
                'status' => $done ? 'completed' : 'processing',
                'processed_count' => $processed,
                'created_count' => (int) $import->created_count + $created,
                'skipped_count' => (int) $import->skipped_count + count($chunk) - $created,
                'rows' => $done ? null : $import->rows,
                'headers' => $done ? null : $import->headers,
                'mapping' => $done ? null : $import->mapping,
                'updated_at' => $time,
            ]);

            return ! $done;
        });

        if ($hasMore) {
            self::dispatch($this->importId)->afterCommit();
        }
    }

    public function failed(): void
    {
        DB::table('imports')->where('id', $this->importId)->whereIn('status', ['queued', 'processing'])
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
