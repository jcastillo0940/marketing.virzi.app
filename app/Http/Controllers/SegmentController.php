<?php

namespace App\Http\Controllers;

use App\Domain\Audience\SegmentRecipients;
use App\Domain\Audience\SegmentRuleTreeValidator;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SegmentController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Segments', [
            'segments' => DB::table('segments')->orderBy('name')->paginate(20, ['id', 'name']),
            'lists' => DB::table('lists')->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'tags' => DB::table('tags')->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'selected' => null,
            'recipients' => null,
        ]);
    }

    public function show(int $segment, SegmentRecipients $recipients): Response
    {
        $definition = DB::table('segments')->where('id', $segment)->first(['id', 'name']);
        abort_if($definition === null, 404);

        $version = DB::table('segment_versions')->where('segment_id', $segment)->orderByDesc('version')->first();
        abort_if($version === null, 404);
        $rules = json_decode($version->rules, true, flags: JSON_THROW_ON_ERROR);
        if (array_is_list($rules)) {
            $rules = [
                'type' => 'group', 'operator' => $version->operator === 'any' ? 'any' : 'all',
                'children' => array_map(static fn (array $rule): array => [
                    'type' => 'rule', 'field' => $rule['field'], 'operator' => 'is', 'value' => $rule['value'],
                ], $rules),
            ];
        }

        return Inertia::render('Segments', [
            'segments' => null,
            'lists' => DB::table('lists')->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'tags' => DB::table('tags')->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'selected' => [
                'id' => $definition->id, 'name' => $definition->name,
                'version' => $version->version, 'list_id' => $version->list_id,
                'rules' => $rules,
            ],
            'recipients' => $recipients->forRules((int) $version->list_id, $version->operator, $rules)
                ->orderBy('contacts.id')->paginate(20, ['contacts.id', 'contacts.email', 'contacts.first_name', 'contacts.last_name']),
        ]);
    }

    public function store(Request $request, SegmentRuleTreeValidator $treeValidator): RedirectResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:segments,name'],
            'list_id' => ['required', 'integer', 'exists:lists,id'],
            'rules' => ['required', 'array'],
            'operator' => ['sometimes', Rule::in(['all', 'any'])],
        ]);
        if (array_is_list($input['rules'])) {
            Validator::make($input, [
                'rules' => ['present', 'array', 'list', 'max:12'],
                'rules.*' => ['required', 'array:field,value'],
                'rules.*.field' => ['required', Rule::in(['gender', 'branch', 'preferred_branch'])],
                'rules.*.value' => ['required'],
            ])->validate();
            foreach ($input['rules'] as $index => $legacyRule) {
                Validator::make($input, [
                    "rules.{$index}.value" => $legacyRule['field'] === 'gender'
                        ? ['string', Rule::in(['male', 'female', 'other', 'unspecified'])]
                        : ['integer', 'exists:branches,id'],
                ])->validate();
            }
            $rules = [
                'type' => 'group',
                'operator' => $input['operator'] ?? 'all',
                'children' => array_map(fn (array $rule): array => [
                    'type' => 'rule', 'field' => $rule['field'], 'operator' => 'is', 'value' => $rule['value'],
                ], $input['rules']),
            ];
        } else {
            $rules = $treeValidator->validate($input['rules']);
        }

        $id = DB::transaction(function () use ($input, $request, $rules): int {
            $time = now();
            $id = DB::table('segments')->insertGetId([
                'name' => $input['name'], 'created_at' => $time, 'updated_at' => $time,
            ]);
            DB::table('segment_versions')->insert([
                'segment_id' => $id,
                'list_id' => $input['list_id'],
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'version' => 1,
                'operator' => $rules['operator'],
                'rules' => json_encode($rules, JSON_THROW_ON_ERROR),
                'created_at' => $time,
            ]);

            return $id;
        });

        return to_route('segments.show', $id);
    }

    public function update(Request $request, int $segment, SegmentRuleTreeValidator $treeValidator): RedirectResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('segments', 'name')->ignore($segment)],
            'list_id' => ['required', 'integer', 'exists:lists,id'],
            'rules' => ['required', 'array'],
        ]);
        $rules = $treeValidator->validate($input['rules']);

        DB::transaction(function () use ($input, $request, $segment, $rules): void {
            $definition = DB::table('segments')->where('id', $segment)->lockForUpdate()->first();
            abort_if($definition === null, 404);
            $currentVersion = DB::table('segment_versions')->where('segment_id', $segment)
                ->orderByDesc('version')->lockForUpdate()->first();
            abort_if($currentVersion === null, 404);
            $nextVersion = (int) $currentVersion->version + 1;
            $time = now();
            DB::table('segments')->where('id', $segment)->update([
                'name' => $input['name'], 'updated_at' => $time,
            ]);
            DB::table('segment_versions')->insert([
                'segment_id' => $segment,
                'list_id' => $input['list_id'],
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'version' => $nextVersion,
                'operator' => $rules['operator'],
                'rules' => json_encode($rules, JSON_THROW_ON_ERROR),
                'created_at' => $time,
            ]);
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'action' => 'segment.version_created',
                'subject_type' => 'segment',
                'subject_id' => $segment,
                'created_at' => $time,
            ]);
        });

        return to_route('segments.show', $segment);
    }
}
