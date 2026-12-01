<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SubscriptionFormController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Forms', [
            'forms' => DB::table('subscription_forms')->orderByDesc('id')->get([
                'id', 'name', 'slug', 'list_ids', 'privacy_notice', 'notice_version', 'double_opt_in', 'active', 'updated_at',
            ])->map(function (object $form): object {
                $form->list_ids = json_decode($form->list_ids, true, flags: JSON_THROW_ON_ERROR);

                return $form;
            }),
            'lists' => DB::table('lists')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validated($request);
        DB::table('subscription_forms')->insert([
            ...$input,
            'created_by' => $request->user()?->getAuthIdentifier(),
            'slug' => Str::lower(Str::random(32)),
            'double_opt_in' => (bool) ($input['double_opt_in'] ?? true),
            'active' => (bool) ($input['active'] ?? true),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return to_route('forms.index');
    }

    public function update(Request $request, int $form): RedirectResponse
    {
        abort_unless(DB::table('subscription_forms')->where('id', $form)->exists(), 404);
        DB::table('subscription_forms')->where('id', $form)->update([
            ...$this->validated($request), 'updated_at' => now(),
        ]);

        return to_route('forms.index');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'list_ids' => ['required', 'array', 'min:1', 'max:20'],
            'list_ids.*' => ['required', 'integer', 'distinct', 'exists:lists,id'],
            'privacy_notice' => ['required', 'string', 'max:2000'],
            'notice_version' => ['required', 'string', 'max:40'],
            'double_opt_in' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $values['list_ids'] = json_encode(array_map('intval', $values['list_ids']), JSON_THROW_ON_ERROR);
        $values['double_opt_in'] = (bool) ($values['double_opt_in'] ?? true);
        $values['active'] = (bool) ($values['active'] ?? true);

        return $values;
    }
}
