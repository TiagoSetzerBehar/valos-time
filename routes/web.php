<?php

declare(strict_types=1);

use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\OrganizationController;
use App\Http\Controllers\Web\OrganizationInvitationController;
use App\Http\Controllers\Web\OtherBrowserSessionsController;
use App\Http\Controllers\Web\UserController;
use App\Http\Controllers\Web\UserProfileController;
use App\Http\Controllers\Web\ValoCronController;
use App\Http\Controllers\Web\ValoLongEntryController;
use App\Http\Controllers\Web\ValoMeetingController;
use App\Http\Controllers\Web\ValoPasswordLinkController;
use App\Http\Controllers\Web\ValoReminderSettingsController;
use App\Http\Controllers\Web\ValoWeeklyRankingController;
use App\Http\Controllers\Web\ValoWeeklySummaryController;
use App\Service\PermissionStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', [HomeController::class, 'index']);

Route::get('/valo/cron/{token}', ValoCronController::class)
    // Generated tokens are base64 and may contain '/'
    ->where('token', '.+')
    ->middleware('throttle:30,1')
    ->name('valo.cron');

Route::get('/shared-report', function () {
    return Inertia::render('SharedReport');
})->name('shared-report');

Route::middleware([
    'auth:web',
    'auth.session',
    'verified',
])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'dashboard'])->name('dashboard');

    // VALO's Time: "Tiempo" lives inside the Panel now
    Route::get('/time', function () {
        return redirect()->route('dashboard');
    })->name('time');

    Route::get('/calendar', function () {
        return Inertia::render('Calendar');
    })->name('calendar');

    Route::get('/timesheet', function () {
        return Inertia::render('Timesheet');
    })->name('timesheet');

    Route::get('/reporting', function () {
        return Inertia::render('Reporting');
    })->name('reporting');

    Route::get('/reporting/detailed', function () {
        return Inertia::render('ReportingDetailed');
    })->name('reporting.detailed');

    Route::get('/reporting/weekly', function () {
        return Inertia::render('ReportingWeekly');
    })->name('reporting.weekly');

    Route::get('/reporting/shared', function () {
        return Inertia::render('ReportingShared');
    })->name('reporting.shared');

    Route::get('/goals', function () {
        return Inertia::render('Goals');
    })->name('goals');

    Route::get('/projects', function () {
        return Inertia::render('Projects');
    })->name('projects');

    Route::get('/projects/{project}', function () {
        return Inertia::render('ProjectShow');
    })->name('projects.show');

    Route::get('/clients', function () {
        return Inertia::render('Clients');
    })->name('clients');

    Route::get('/members', function () {
        return Inertia::render('Members', [
            'availableRoles' => collect(PermissionStore::roleDefinitions())
                ->map(fn (array $definition, string $key): array => [
                    'key' => $key,
                    'name' => __($definition['name']),
                    'description' => __($definition['description']),
                ])
                ->values()
                ->all(),
        ]);
    })->name('members');

    Route::get('/tags', function () {
        return Inertia::render('Tags');
    })->name('tags');

    Route::get('/import', function () {
        return Inertia::render('Import');
    })->name('import');

    Route::get('/organizations/create', [OrganizationController::class, 'create'])->name('organizations.create');
    Route::get('/organizations/{organizationId}', [OrganizationController::class, 'show'])->name('organizations.show');
    Route::get('/organizations/{organizationId}/valo-reminders', [ValoReminderSettingsController::class, 'show'])->name('valo.reminders.show');
    Route::put('/organizations/{organizationId}/valo-reminders', [ValoReminderSettingsController::class, 'update'])->name('valo.reminders.update');
    // VALO's Time: weekly meetings (prepared in the calendar, counted after OK)
    // VALO's Time: forgotten timers (entries of more than 16 h in a row) shown apart in the weekly report
    Route::get('/organizations/{organizationId}/valo-long-entries', [ValoLongEntryController::class, 'index'])->name('valo.long-entries.index');
    Route::put('/organizations/{organizationId}/valo-long-entries/{timeEntryId}', [ValoLongEntryController::class, 'update'])->name('valo.long-entries.update');
    Route::get('/organizations/{organizationId}/valo-weekly-summary', [ValoWeeklySummaryController::class, 'show'])->name('valo.weekly-summary');
    // VALO's Time: Monday ranking card (place in last week's hours, shown once per week)
    Route::get('/organizations/{organizationId}/valo-weekly-ranking', [ValoWeeklyRankingController::class, 'show'])->name('valo.weekly-ranking.show');
    Route::get('/organizations/{organizationId}/valo-weekly-ranking/wins/{userId}', [ValoWeeklyRankingController::class, 'wins'])->name('valo.weekly-ranking.wins');
    Route::get('/organizations/{organizationId}/valo-weekly-ranking/champions', [ValoWeeklyRankingController::class, 'champions'])->name('valo.weekly-ranking.champions');
    Route::get('/organizations/{organizationId}/valo-weekly-ranking/medals', [ValoWeeklyRankingController::class, 'myMedals'])->name('valo.weekly-ranking.medals');
    Route::post('/organizations/{organizationId}/valo-weekly-ranking/seen', [ValoWeeklyRankingController::class, 'seen'])->name('valo.weekly-ranking.seen');
    Route::get('/organizations/{organizationId}/valo-meetings/occurrences', [ValoMeetingController::class, 'occurrences'])->name('valo.meetings.occurrences');
    Route::post('/organizations/{organizationId}/valo-meetings/{meetingId}/confirm', [ValoMeetingController::class, 'confirm'])->name('valo.meetings.confirm');
    Route::get('/organizations/{organizationId}/valo-routines', [ValoMeetingController::class, 'routines'])->name('valo.routines.index');
    Route::post('/organizations/{organizationId}/valo-routines', [ValoMeetingController::class, 'storeRoutine'])->name('valo.routines.store');
    Route::put('/organizations/{organizationId}/valo-routines/{meetingId}', [ValoMeetingController::class, 'updateRoutine'])->name('valo.routines.update');
    Route::delete('/organizations/{organizationId}/valo-routines/{meetingId}', [ValoMeetingController::class, 'destroyRoutine'])->name('valo.routines.destroy');
    Route::get('/organizations/{organizationId}/valo-meetings', [ValoMeetingController::class, 'index'])->name('valo.meetings.index');
    Route::post('/organizations/{organizationId}/valo-meetings', [ValoMeetingController::class, 'store'])->name('valo.meetings.store');
    Route::put('/organizations/{organizationId}/valo-meetings/{meetingId}', [ValoMeetingController::class, 'update'])->name('valo.meetings.update');
    Route::delete('/organizations/{organizationId}/valo-meetings/{meetingId}', [ValoMeetingController::class, 'destroy'])->name('valo.meetings.destroy');
    Route::get('/teams/create', function (): RedirectResponse {
        return to_route('organizations.create');
    })->name('teams.create');
    Route::get('/teams/{organizationId}', function (string $organizationId): RedirectResponse {
        return to_route('organizations.show', [$organizationId]);
    })->name('teams.show');
    Route::get('/user/profile', [UserProfileController::class, 'show'])->name('profile.show');
    // VALO's Time: "I do not remember my current password" -> email with the reset link
    Route::post('/user/password-link', [ValoPasswordLinkController::class, 'send'])->name('valo.password.link');
    Route::delete('/user/other-browser-sessions', [OtherBrowserSessionsController::class, 'destroy'])
        ->name('other-browser-sessions.destroy');
});

Route::get('/team-invitations/{invitation}', [OrganizationInvitationController::class, 'accept'])
    ->middleware(['signed'])
    ->name('team-invitations.accept'); // Note: legacy naming
Route::get('/organization-invitations/{invitation}', [OrganizationInvitationController::class, 'accept'])
    ->middleware(['signed:relative'])
    ->name('organization-invitations.accept');

Route::get('/users/{user}/verify-email-change', [UserController::class, 'verifyEmailChange'])
    ->middleware(['auth:web', 'signed:relative'])
    ->name('users.verify-email-change');
