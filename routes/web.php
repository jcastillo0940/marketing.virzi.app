<?php

use App\Http\Controllers\BranchController;
use App\Http\Middleware\RequireTotpEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified', RequireTotpEnrollment::class])->group(function (): void {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

Route::middleware(['auth', 'verified', 'can:identity.manage', RequireTotpEnrollment::class])
    ->get('users', fn () => Inertia::render('Users', [
        'users' => User::query()->orderBy('id')->paginate(25, ['id', 'name', 'email', 'role']),
    ]))->name('users.index');

Route::middleware(['auth', 'verified', 'can:identity.manage', RequireTotpEnrollment::class])
    ->resource('branches', BranchController::class)->only(['index', 'store', 'update']);

require __DIR__.'/settings.php';
