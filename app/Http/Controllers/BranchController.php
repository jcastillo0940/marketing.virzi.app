<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Branches', [
            'branches' => Branch::query()->orderBy('code')->paginate(25, ['id', 'code', 'name', 'active']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Branch);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        return $this->save($request, $branch);
    }

    private function save(Request $request, Branch $branch): RedirectResponse
    {
        $code = $request->input('code');
        if (is_string($code)) {
            $request->merge(['code' => Str::upper(trim($code))]);
        }
        $unique = Rule::unique('branches', 'code');
        if ($branch->exists) {
            $unique->ignore($branch);
        }

        $values = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/\A[A-Z0-9][A-Z0-9_-]*\z/', $unique],
            'name' => ['required', 'string', 'max:150'],
            'active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($branch, $values, $request): void {
            $action = $branch->exists ? 'branch.updated' : 'branch.created';

            $branch->fill($values)->save();

            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'branch_id' => $branch->id,
                'action' => $action,
                'created_at' => now(),
            ]);
        });

        return to_route('branches.index');
    }
}
