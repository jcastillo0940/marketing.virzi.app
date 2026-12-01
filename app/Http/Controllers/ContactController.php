<?php

namespace App\Http\Controllers;

use App\Domain\Audience\TagKey;
use App\Domain\Automations\AutomationEngine;
use App\Domain\Identity\Role;
use App\Models\Branch;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $search = $request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '';
        $canManage = $user->allows('contacts.manage');
        $query = Contact::query()
            ->select([
                'id', 'email', 'first_name', 'last_name', 'phone', 'date_of_birth', 'province',
                'contact_type', 'company', 'origin', 'gender', 'archived', 'preferred_branch_id',
            ]);

        if ($canManage) {
            $query->with('tags:id,name,tag_key,archived_at');
        }

        if ($user->role === Role::Branch) {
            $query->whereIn('id', DB::table('contact_branches')->select('contact_id')
                ->whereIn('branch_id', DB::table('user_branch_scopes')->select('branch_id')->where('user_id', $user->id)));
        } else {
            $query->with('branches:id,name');
        }

        if ($search !== '') {
            $query->where(function ($matches) use ($search): void {
                $matches->whereLike('email', '%'.$search.'%')
                    ->orWhereLike('first_name', '%'.$search.'%')
                    ->orWhereLike('last_name', '%'.$search.'%')
                    ->orWhereLike('phone', '%'.$search.'%')
                    ->orWhereLike('province', '%'.$search.'%')
                    ->orWhereLike('company', '%'.$search.'%');
            });
        }

        return Inertia::render('Contacts', [
            'contacts' => $query->orderByDesc('id')->paginate(25)->withQueryString(),
            'branches' => $canManage ? Branch::query()->orderBy('name')->get(['id', 'name']) : [],
            'canManage' => $canManage,
            'search' => $search,
            'tagOptions' => $canManage ? DB::table('tags')->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'tag_key']) : [],
        ]);
    }

    public function store(Request $request, AutomationEngine $automations): RedirectResponse
    {
        return $this->save($request, new Contact, $automations);
    }

    public function update(Request $request, Contact $contact, AutomationEngine $automations): RedirectResponse
    {
        return $this->save($request, $contact, $automations);
    }

    private function save(Request $request, Contact $contact, AutomationEngine $automations): RedirectResponse
    {
        $values = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'first_name' => ['nullable', 'string', 'max:120'],
            'last_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'province' => ['nullable', 'string', 'max:120'],
            'contact_type' => ['nullable', Rule::in(['individual', 'company'])],
            'company' => ['nullable', 'string', 'max:120'],
            'origin' => ['nullable', 'string', 'max:120'],
            'tags' => ['sometimes', 'array', 'list', 'max:20'],
            'tags.*' => ['required', 'string', 'max:80', 'not_regex:/,/'],
            'gender' => ['sometimes', Rule::in(['male', 'female', 'other', 'unspecified'])],
            'archived' => ['sometimes', 'boolean'],
            'branch_ids' => ['sometimes', 'array', 'max:100'],
            'branch_ids.*' => ['integer', 'distinct', 'exists:branches,id'],
            'preferred_branch_id' => ['nullable', 'integer'],
        ]);

        $branchIds = array_map('intval', $values['branch_ids'] ?? []);
        $preferred = $values['preferred_branch_id'] ?? null;
        if ($preferred !== null && ! in_array((int) $preferred, $branchIds, true)) {
            throw ValidationException::withMessages(['preferred_branch_id' => 'Selecciona una sucursal asignada al contacto.']);
        }

        try {
            $addedTags = [];
            DB::transaction(function () use ($request, $contact, $values, $branchIds, $preferred, &$addedTags): void {
                $tagNames = [];
                if (array_key_exists('tags', $values)) {
                    foreach ($values['tags'] as $name) {
                        $name = TagKey::name($name);
                        if ($name !== '') {
                            $tagNames[TagKey::fromName($name)] ??= $name;
                        }
                    }
                    $existingTagIds = $contact->exists ? $contact->tags()->pluck('tags.id')->map(fn ($id) => (int) $id)->all() : [];
                    $archivedTags = DB::table('tags')->whereIn('tag_key', array_keys($tagNames))
                        ->whereNotNull('archived_at')->lockForUpdate()->get(['id']);
                    foreach ($archivedTags as $archivedTag) {
                        if (! in_array((int) $archivedTag->id, $existingTagIds, true)) {
                            throw ValidationException::withMessages([
                                'tags' => 'Una etiqueta archivada solo se puede conservar en los contactos que ya la tienen.',
                            ]);
                        }
                    }
                }
                $action = $contact->exists ? 'contact.updated' : 'contact.created';
                $contact->fill([
                    ...$values,
                    'email_key' => Str::lower($values['email']),
                    'preferred_branch_id' => $preferred,
                ])->save();

                $contact->branches()->sync($branchIds);

                if (array_key_exists('tags', $values)) {
                    $tagIds = [];
                    foreach ($tagNames as $key => $name) {
                        DB::table('tags')->insertOrIgnore([
                            'name' => $name,
                            'tag_key' => $key,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $tagIds[] = (int) DB::table('tags')->where('tag_key', $key)->value('id');
                    }
                    $changes = $contact->tags()->sync($tagIds);
                    $addedTags = array_map('intval', $changes['attached']);
                }

                DB::table('audit_logs')->insert([
                    'actor_id' => $request->user()?->getAuthIdentifier(),
                    'contact_id' => $contact->id,
                    'action' => $action,
                    'created_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Ya existe un contacto con este correo.']);
        }

        foreach ($addedTags as $tagId) {
            $automations->trigger('tag_added', (int) $contact->id, 'tag-add:'.Str::uuid(), ['tag_id' => $tagId]);
        }

        return to_route('contacts.index');
    }
}
