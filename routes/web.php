<?php

use App\Http\Controllers\AudienceController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CampaignReportController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactImportController;
use App\Http\Controllers\ContactPreferenceController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\NewsletterMediaController;
use App\Http\Controllers\NewsletterRunController;
use App\Http\Controllers\NewsletterTemplateController;
use App\Http\Controllers\OrganizationMailSettingsController;
use App\Http\Controllers\PublicSubscriptionController;
use App\Http\Controllers\SegmentController;
use App\Http\Controllers\SubscriptionFormController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\UnsubscribeController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

Route::middleware(['auth', 'verified', 'can:reports.view'])->group(function (): void {
    Route::get('reports', [CampaignReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export.csv', [CampaignReportController::class, 'export'])->name('reports.export');
});

Route::middleware(['auth', 'verified', 'can:identity.manage'])->group(function (): void {
    Route::get('users', [UserManagementController::class, 'index'])->name('users.index');
    Route::post('users', [UserManagementController::class, 'store'])->name('users.store');
    Route::patch('users/{user}', [UserManagementController::class, 'update'])->whereNumber('user')->name('users.update');
    Route::patch('users/{user}/status', [UserManagementController::class, 'setStatus'])->whereNumber('user')->name('users.status');
    Route::post('users/{user}/invitation', [UserManagementController::class, 'resendInvitation'])
        ->whereNumber('user')->middleware('throttle:5,1')->name('users.invitation');
    Route::post('users/{user}/revoke-sessions', [UserManagementController::class, 'revokeSessions'])
        ->whereNumber('user')->middleware('throttle:10,1')->name('users.revoke-sessions');
});

Route::middleware(['auth', 'verified', 'can:identity.manage'])
    ->resource('branches', BranchController::class)->only(['index', 'store', 'update']);

Route::middleware(['auth', 'verified', 'can:identity.manage'])->group(function (): void {
    Route::get('settings/mail-identity', [OrganizationMailSettingsController::class, 'edit'])
        ->name('settings.mail-identity.edit');
    Route::patch('settings/mail-identity', [OrganizationMailSettingsController::class, 'update'])
        ->name('settings.mail-identity.update');
});

Route::get('contacts', [ContactController::class, 'index'])
    ->middleware(['auth', 'verified', 'can:contacts.view'])->name('contacts.index');

Route::middleware(['auth', 'verified', 'can:contacts.manage'])
    ->resource('contacts', ContactController::class)->only(['store', 'update']);

Route::middleware(['auth', 'verified', 'can:contacts.manage'])->prefix('tags')->group(function (): void {
    Route::get('/', [TagController::class, 'index'])->name('tags.index');
    Route::post('/', [TagController::class, 'store'])->name('tags.store');
    Route::patch('{tag}', [TagController::class, 'update'])->whereNumber('tag')->name('tags.update');
    Route::post('{tag}/archive', [TagController::class, 'archive'])->whereNumber('tag')->name('tags.archive');
    Route::post('{tag}/restore', [TagController::class, 'restore'])->whereNumber('tag')->name('tags.restore');
});

Route::middleware(['auth', 'verified', 'can:contacts.manage'])->prefix('audience')->group(function (): void {
    Route::get('/', [AudienceController::class, 'index'])->name('audience.index');
    Route::post('lists', [AudienceController::class, 'storeList']);
    Route::post('consents', [AudienceController::class, 'storeConsent']);
    Route::post('suppressions', [AudienceController::class, 'storeSuppression']);
});

Route::middleware(['auth', 'verified', 'can:contacts.manage'])->prefix('imports')->group(function (): void {
    Route::get('/', [ContactImportController::class, 'index'])->name('imports.index');
    Route::get('template/{format}', [ContactImportController::class, 'template'])->whereIn('format', ['csv', 'xlsx']);
    Route::post('/', [ContactImportController::class, 'store']);
    Route::get('{import}', [ContactImportController::class, 'show'])->whereNumber('import')->name('imports.show');
    Route::get('{import}/errors.csv', [ContactImportController::class, 'exportErrors'])->whereNumber('import');
    Route::post('{import}/map', [ContactImportController::class, 'map'])->whereNumber('import');
    Route::post('{import}/confirm', [ContactImportController::class, 'confirm'])->whereNumber('import');
    Route::post('{import}/cancel', [ContactImportController::class, 'cancel'])->whereNumber('import')->middleware('throttle:10,1');
});

Route::middleware(['auth', 'verified', 'can:contacts.manage'])->prefix('segments')->group(function (): void {
    Route::get('/', [SegmentController::class, 'index'])->name('segments.index');
    Route::post('/', [SegmentController::class, 'store']);
    Route::get('{segment}', [SegmentController::class, 'show'])->whereNumber('segment')->name('segments.show');
    Route::patch('{segment}', [SegmentController::class, 'update'])->whereNumber('segment');
});

Route::middleware(['auth', 'verified', 'can:newsletter.view'])->prefix('newsletters')->group(function (): void {
    Route::get('/', [NewsletterController::class, 'index'])->name('newsletters.index');
    Route::post('/', [NewsletterController::class, 'store'])->middleware('can:newsletter.edit');
    Route::get('{newsletter}', [NewsletterController::class, 'show'])->whereNumber('newsletter')->name('newsletters.show');
    Route::patch('{newsletter}', [NewsletterController::class, 'update'])->whereNumber('newsletter')->middleware('can:newsletter.edit');
    Route::post('{newsletter}/schedule', [NewsletterRunController::class, 'schedule'])
        ->whereNumber('newsletter')->middleware('can:campaign.send');
    Route::post('{newsletter}/test', [NewsletterController::class, 'test'])->whereNumber('newsletter')->middleware(['can:newsletter.edit', 'throttle:5,1']);
});

Route::middleware(['auth', 'verified', 'can:newsletter.edit'])->group(function (): void {
    Route::get('forms', [SubscriptionFormController::class, 'index'])->name('forms.index');
    Route::post('forms', [SubscriptionFormController::class, 'store'])->middleware('throttle:10,1');
    Route::patch('forms/{form}', [SubscriptionFormController::class, 'update'])->whereNumber('form')->middleware('throttle:10,1');
});

Route::middleware(['auth', 'verified', 'can:newsletter.view'])->prefix('automations')->group(function (): void {
    Route::get('/', [AutomationController::class, 'index'])->name('automations.index');
});

Route::middleware(['auth', 'verified', 'can:newsletter.edit'])->prefix('automations')->group(function (): void {
    Route::post('/', [AutomationController::class, 'store'])->middleware('throttle:10,1')->name('automations.store');
    Route::patch('{automation}', [AutomationController::class, 'update'])->whereNumber('automation')->name('automations.update');
});

Route::middleware(['auth', 'verified', 'can:campaign.send'])->prefix('automations')->group(function (): void {
    Route::post('{automation}/publish', [AutomationController::class, 'publish'])->whereNumber('automation')->name('automations.publish');
    Route::post('{automation}/pause', [AutomationController::class, 'pause'])->whereNumber('automation')->name('automations.pause');
    Route::post('{automation}/resume', [AutomationController::class, 'resume'])->whereNumber('automation')->name('automations.resume');
    Route::post('{automation}/archive', [AutomationController::class, 'archive'])->whereNumber('automation')->name('automations.archive');
    Route::post('{automation}/test', [AutomationController::class, 'test'])->whereNumber('automation')->middleware('throttle:5,1')->name('automations.test');
});

Route::get('subscribe/received', [PublicSubscriptionController::class, 'received'])->name('subscribe.received');
Route::get('subscribe/confirmed', [PublicSubscriptionController::class, 'confirmed'])->name('subscribe.confirmed');
Route::get('subscribe/confirm/{token}', [PublicSubscriptionController::class, 'confirmation'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('subscribe.confirm.show');
Route::post('subscribe/confirm/{token}', [PublicSubscriptionController::class, 'confirm'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('subscribe.confirm');
Route::get('subscribe/{slug}', [PublicSubscriptionController::class, 'show'])
    ->where('slug', '[a-z0-9]{32}')->middleware('throttle:60,1')->name('subscribe.show');
Route::post('subscribe/{slug}', [PublicSubscriptionController::class, 'submit'])
    ->where('slug', '[a-z0-9]{32}')->middleware('throttle:5,1')->name('subscribe.submit');
Route::get('preferences/{token}', [ContactPreferenceController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('preferences.show');
Route::post('preferences/{token}', [ContactPreferenceController::class, 'update'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('preferences.update');

Route::post('newsletter-media', [NewsletterMediaController::class, 'store'])
    ->middleware(['auth', 'verified', 'can:newsletter.edit', 'throttle:10,1'])->name('newsletter-media.store');
Route::get('newsletter-media/{id}', [NewsletterMediaController::class, 'show'])
    ->where('id', '[0-9a-fA-F-]{36}')->name('newsletter-media.show');

Route::middleware(['auth', 'verified', 'can:newsletter.edit'])->prefix('templates')->group(function (): void {
    Route::post('/', [NewsletterTemplateController::class, 'store'])->name('templates.store');
    Route::patch('{template}', [NewsletterTemplateController::class, 'update'])->whereNumber('template');
    Route::delete('{template}', [NewsletterTemplateController::class, 'destroy'])->whereNumber('template');
    Route::post('{template}/apply/{newsletter}', [NewsletterTemplateController::class, 'apply'])
        ->whereNumber('template')->whereNumber('newsletter');
});

Route::post('api/v1/campaigns/{newsletter}/preflight', [NewsletterController::class, 'preflight'])
    ->whereNumber('newsletter')->middleware(['auth', 'verified', 'can:newsletter.view', 'throttle:30,1']);
Route::post('api/v1/campaigns/{newsletter}/schedule', [NewsletterRunController::class, 'schedule'])
    ->whereNumber('newsletter')->middleware(['auth', 'verified', 'can:campaign.send', 'throttle:10,1']);

Route::post('newsletters/{newsletter}/approve', [NewsletterRunController::class, 'approve'])
    ->whereNumber('newsletter')->middleware(['auth', 'verified', 'can:campaign.approve']);
Route::post('newsletter-runs/{run}/send', [NewsletterRunController::class, 'send'])
    ->whereNumber('run')->middleware(['auth', 'verified', 'can:campaign.send', 'throttle:10,1']);
Route::post('newsletter-runs/{run}/pause', [NewsletterRunController::class, 'pause'])
    ->whereNumber('run')->middleware(['auth', 'verified', 'can:campaign.send', 'throttle:10,1']);
Route::post('newsletter-runs/{run}/resume', [NewsletterRunController::class, 'resume'])
    ->whereNumber('run')->middleware(['auth', 'verified', 'can:campaign.send', 'throttle:10,1']);
Route::post('newsletter-runs/{run}/cancel', [NewsletterRunController::class, 'cancel'])
    ->whereNumber('run')->middleware(['auth', 'verified', 'can:campaign.send', 'throttle:10,1']);
Route::post('newsletter-runs/{run}/winner', [NewsletterRunController::class, 'chooseWinner'])
    ->whereNumber('run')->middleware(['auth', 'verified', 'can:campaign.approve', 'throttle:10,1']);
Route::post('newsletter-runs/{run}/recurrence', [NewsletterRunController::class, 'recur'])
    ->whereNumber('run')->middleware(['auth', 'verified', 'can:campaign.approve', 'throttle:5,1']);
Route::post('newsletter-recurrences/{recurrence}/pause', [NewsletterRunController::class, 'pauseRecurrence'])
    ->whereNumber('recurrence')->middleware(['auth', 'verified', 'can:campaign.approve', 'throttle:5,1']);
Route::post('newsletter-recurrences/{recurrence}/resume', [NewsletterRunController::class, 'resumeRecurrence'])
    ->whereNumber('recurrence')->middleware(['auth', 'verified', 'can:campaign.approve', 'throttle:5,1']);

Route::get('u/{token}', [UnsubscribeController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('unsubscribe.show');
Route::post('u/{token}', [UnsubscribeController::class, 'store'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('unsubscribe.store');
Route::get('unsubscribed', [UnsubscribeController::class, 'done'])->name('unsubscribe.done');
Route::get('t/open/{token}.gif', [TrackingController::class, 'open'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:60,1')->name('tracking.open');
Route::get('t/click/{token}', [TrackingController::class, 'click'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('tracking.click');

require __DIR__.'/settings.php';
