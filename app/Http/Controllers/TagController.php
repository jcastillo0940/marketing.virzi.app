<?php

namespace App\Http\Controllers;

use App\Domain\Audience\TagKey;
use App\Models\Tag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TagController extends Controller
{
    public function index(Request $request): Response
    {
        $input = $request->validate(['filter' => ['sometimes', Rule::in(['active', 'archived'])]]);
        $filter = $input['filter'] ?? 'active';
        $query = Tag::query()->withCount('contacts')->orderBy('name');
        $filter === 'archived' ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');
        $tags = $query->paginate(20, ['id', 'name', 'tag_key', 'archived_at'])->withQueryString();
        $tagIds = [];
        foreach ($tags->getCollection() as $tag) {
            $tagIds[] = (int) $tag->id;
        }
        $usage = $this->segmentVersionUsage($tagIds);
        $tags->getCollection()->transform(function (Tag $tag) use ($usage): Tag {
            $tag->setAttribute('segment_versions_count', $usage[(int) $tag->id] ?? 0);

            return $tag;
        });

        return Inertia::render('Tags', [
            'tags' => $tags,
            'filter' => $filter,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $name = $this->validatedName($request);
        $key = $this->key($name);

        try {
            $id = DB::transaction(function () use ($request, $name, $key): int {
                $time = now();
                $id = DB::table('tags')->insertGetId([
                    'name' => $name, 'tag_key' => $key, 'created_at' => $time, 'updated_at' => $time,
                ]);
                $this->audit($request, 'tag.created', $id);

                return $id;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Ya existe una etiqueta con ese nombre.']);
        }

        return to_route('tags.index')->with('status', 'Etiqueta creada.');
    }

    public function update(Request $request, Tag $tag): RedirectResponse
    {
        $name = $this->validatedName($request);
        $key = $this->key($name);

        try {
            DB::transaction(function () use ($request, $tag, $name, $key): void {
                $locked = DB::table('tags')->where('id', $tag->id)->lockForUpdate()->first();
                abort_if($locked === null, 404);
                DB::table('tags')->where('id', $tag->id)->update([
                    'name' => $name, 'tag_key' => $key, 'updated_at' => now(),
                ]);
                $this->audit($request, 'tag.updated', (int) $tag->id);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Ya existe una etiqueta con ese nombre.']);
        }

        return to_route('tags.index')->with('status', 'Etiqueta actualizada.');
    }

    public function archive(Request $request, Tag $tag): RedirectResponse
    {
        DB::transaction(function () use ($request, $tag): void {
            $locked = DB::table('tags')->where('id', $tag->id)->lockForUpdate()->first();
            abort_if($locked === null, 404);
            if ($locked->archived_at !== null) {
                return;
            }
            DB::table('tags')->where('id', $tag->id)->update(['archived_at' => now(), 'updated_at' => now()]);
            $this->audit($request, 'tag.archived', (int) $tag->id);
        });

        return to_route('tags.index', ['filter' => 'archived'])->with('status', 'Etiqueta archivada. Puedes restaurarla.');
    }

    public function restore(Request $request, Tag $tag): RedirectResponse
    {
        DB::transaction(function () use ($request, $tag): void {
            $locked = DB::table('tags')->where('id', $tag->id)->lockForUpdate()->first();
            abort_if($locked === null, 404);
            if ($locked->archived_at === null) {
                return;
            }
            DB::table('tags')->where('id', $tag->id)->update(['archived_at' => null, 'updated_at' => now()]);
            $this->audit($request, 'tag.restored', (int) $tag->id);
        });

        return to_route('tags.index')->with('status', 'Etiqueta restaurada.');
    }

    /** @return array<int, int> */
    /** @param list<int> $tagIds
     * @return array<int, int>
     */
    private function segmentVersionUsage(array $tagIds): array
    {
        if ($tagIds === []) {
            return [];
        }
        $wanted = array_fill_keys($tagIds, true);
        $counts = array_fill_keys($tagIds, 0);
        foreach (DB::table('segment_versions')->pluck('rules') as $rulesJson) {
            $rules = json_decode((string) $rulesJson, true);
            if (! is_array($rules)) {
                continue;
            }
            foreach ($this->tagRuleIds($rules) as $id) {
                if (isset($wanted[$id])) {
                    $counts[$id]++;
                }
            }
        }

        return $counts;
    }

    /** @param array<array-key, mixed> $node
     * @return list<int>
     */
    private function tagRuleIds(array $node): array
    {
        if (($node['type'] ?? null) === 'rule' && ($node['field'] ?? null) === 'tag') {
            $value = $node['value'] ?? null;
            $ids = is_array($value) ? $value : [$value];

            return array_values(array_unique(array_filter(array_map(
                static fn ($id): int => is_numeric($id) ? (int) $id : 0,
                $ids,
            ), static fn (int $id): bool => $id > 0)));
        }
        $found = [];
        foreach ($node['children'] ?? [] as $child) {
            if (is_array($child)) {
                array_push($found, ...$this->tagRuleIds($child));
            }
        }

        return array_values(array_unique($found));
    }

    private function validatedName(Request $request): string
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:160']]);
        $name = Str::of($input['name'])->squish()->toString();
        if ($name === '' || mb_strlen($name) > 80) {
            throw ValidationException::withMessages(['name' => 'Usa un nombre de etiqueta de 1 a 80 caracteres.']);
        }

        return $name;
    }

    private function key(string $name): string
    {
        return TagKey::fromName($name);
    }

    private function audit(Request $request, string $action, int $id): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()?->getAuthIdentifier(),
            'action' => $action,
            'subject_type' => 'tag',
            'subject_id' => $id,
            'created_at' => now(),
        ]);
    }
}
