<?php

use App\Http\Controllers\AiVisibilityController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\LocalGridController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:8,1')->name('login.submit');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.submit');
});
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('invitations.show');
Route::post('/invitations/{token}', [InvitationController::class, 'accept'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('invitations.accept');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::middleware(['auth', 'workspace'])->group(function (): void {
    // Every member: view accessible projects and results, and download reports, exports, and evidence.
    Route::get('/dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::get('/sites', [WorkspaceController::class, 'sites'])->name('sites');
    Route::get('/projects/{siteId}', [ProjectController::class, 'show'])->whereNumber('siteId')->name('projects.show');
    Route::prefix('/projects/{siteId}/local-grids')->where(['siteId'=>'[0-9]+'])->controller(LocalGridController::class)->group(function () {
        Route::get('/', 'index')->name('grids.index');
        Route::post('/directory', 'remember')->middleware(['ability:tracking.edit','throttle:30,1,grid-remember-'])->name('grids.remember');
        Route::post('/profiles', 'profiles')->middleware(['ability:tracking.edit','throttle:10,1,grid-profiles-'])->name('grids.profiles');
        Route::get('/{grid}', 'read')->whereNumber('grid')->name('grids.read');
        Route::post('/', 'save')->middleware(['ability:tracking.edit','throttle:20,1,grid-save-'])->name('grids.save');
        Route::post('/{grid}/point', 'point')->whereNumber('grid')->middleware(['ability:tracking.edit','throttle:120,1,grid-point-'])->name('grids.point');
    });
    Route::get('/projects/{siteId}/logo', [WorkspaceController::class, 'siteLogo'])->whereNumber('siteId')->name('projects.logo');
    Route::get('/projects/{siteId}/keywords', [ProjectController::class, 'keywords'])->whereNumber('siteId')->name('projects.keywords');
    Route::get('/keywords', [WorkspaceController::class, 'keywords'])->name('keywords');
    Route::get('/keywords/{id}', [WorkspaceController::class, 'keywordDetail'])->whereNumber('id')->name('keywords.show');
    Route::get('/keywords/{id}/evidence/{checkId}', [WorkspaceController::class, 'downloadEvidence'])->whereNumber('id')->whereNumber('checkId')->name('keywords.evidence');
    Route::get('/exports/rankings.csv', [WorkspaceController::class, 'exportCsv'])->name('exports.csv');
    Route::get('/health', [WorkspaceController::class, 'health'])->name('health');
    Route::get('/ai-visibility', [AiVisibilityController::class, 'index'])->name('ai.index');
    Route::get('/exports/ai-visibility.csv', [AiVisibilityController::class, 'exportCsv'])->name('ai.export');
    Route::get('/ai-visibility/{id}', [AiVisibilityController::class, 'show'])->whereNumber('id')->name('ai.show');
    Route::get('/ai-visibility/{id}/evidence/{checkId}', [AiVisibilityController::class, 'evidence'])->whereNumber('id')->whereNumber('checkId')->name('ai.evidence');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports');
    Route::get('/reports/pdf', [ReportController::class, 'downloadPdf'])->name('reports.pdf');
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
    Route::patch('/settings/profile', [SettingsController::class, 'profile'])->name('settings.profile');
    Route::patch('/settings/password', [SettingsController::class, 'password'])->name('settings.password');

    // Owners, Administrators, and Editors: create projects.
    Route::middleware('ability:projects.create')->group(function (): void {
        Route::post('/sites', [WorkspaceController::class, 'addSite'])->name('sites.add');
    });

    // Owners, Administrators, and Editors: change tracking data and schedules in accessible projects.
    Route::middleware('ability:tracking.edit')->group(function (): void {
        Route::patch('/sites/{id}', [WorkspaceController::class, 'renameSite'])->whereNumber('id')->name('sites.rename');
        Route::post('/sites/{id}/logo', [WorkspaceController::class, 'uploadSiteLogo'])->whereNumber('id')->middleware('throttle:10,1')->name('sites.logo.upload');
        Route::delete('/sites/{id}/logo', [WorkspaceController::class, 'removeSiteLogo'])->whereNumber('id')->name('sites.logo.remove');
        Route::get('/projects/{siteId}/keywords/new', [ProjectController::class, 'addKeywords'])->whereNumber('siteId')->name('projects.keywords.create');
        Route::post('/projects/{siteId}/keywords', [ProjectController::class, 'storeKeywords'])->whereNumber('siteId')->middleware('throttle:20,1')->name('projects.keywords.store');
        Route::get('/projects/{siteId}/keywords/{id}/edit', [ProjectController::class, 'editKeyword'])->whereNumber('siteId')->whereNumber('id')->name('projects.keywords.edit');
        Route::patch('/projects/{siteId}/keywords/{id}', [ProjectController::class, 'updateKeyword'])->whereNumber('siteId')->whereNumber('id')->name('projects.keywords.update');
        Route::post('/projects/{siteId}/keywords/{id}/refresh', [ProjectController::class, 'refreshKeyword'])->whereNumber('siteId')->whereNumber('id')->middleware('throttle:30,1')->name('projects.keywords.refresh');
        Route::delete('/projects/{siteId}/keywords/{id}', [ProjectController::class, 'destroyKeyword'])->whereNumber('siteId')->whereNumber('id')->name('projects.keywords.destroy');
        Route::get('/projects/{siteId}/prompts/new', [ProjectController::class, 'addPrompts'])->whereNumber('siteId')->name('projects.prompts.create');
        Route::post('/keywords', [WorkspaceController::class, 'addKeywords'])->middleware('throttle:20,1')->name('keywords.add');
        Route::post('/keywords/import', [WorkspaceController::class, 'importKeywords'])->middleware('throttle:8,1')->name('keywords.import');
        Route::patch('/keywords/{id}/toggle', [WorkspaceController::class, 'toggleKeyword'])->whereNumber('id')->name('keywords.toggle');
        Route::patch('/keywords/{id}/frequency', [WorkspaceController::class, 'updateFrequency'])->whereNumber('id')->name('keywords.frequency');
        Route::patch('/keywords/{id}/archive', [WorkspaceController::class, 'archiveKeyword'])->whereNumber('id')->name('keywords.archive');
        Route::patch('/keywords/{id}/restore', [WorkspaceController::class, 'restoreKeyword'])->whereNumber('id')->name('keywords.restore');
        Route::post('/sites/{siteId}/competitors', [WorkspaceController::class, 'addCompetitor'])->whereNumber('siteId')->name('competitors.add');
        Route::delete('/sites/{siteId}/competitors/{id}', [WorkspaceController::class, 'removeCompetitor'])->whereNumber('siteId')->whereNumber('id')->name('competitors.remove');
        Route::post('/collection/run', [WorkspaceController::class, 'runCollection'])->middleware('throttle:30,1')->name('collection.run');
        Route::post('/ai-visibility', [AiVisibilityController::class, 'store'])->middleware('throttle:20,1')->name('ai.store');
        Route::patch('/ai-visibility/{id}', [AiVisibilityController::class, 'update'])->whereNumber('id')->name('ai.update');
        Route::patch('/ai-visibility/{id}/toggle', [AiVisibilityController::class, 'toggle'])->whereNumber('id')->name('ai.toggle');
        Route::patch('/ai-visibility/{id}/archive', [AiVisibilityController::class, 'archive'])->whereNumber('id')->name('ai.archive');
        Route::patch('/ai-visibility/{id}/restore', [AiVisibilityController::class, 'restore'])->whereNumber('id')->name('ai.restore');
        Route::post('/reports/schedules', [ReportController::class, 'schedule'])->name('reports.schedule');
        Route::patch('/reports/schedules/{id}/toggle', [ReportController::class, 'toggleSchedule'])->whereNumber('id')->name('reports.toggle');
        Route::patch('/reports/schedules/{id}', [ReportController::class, 'updateSchedule'])->whereNumber('id')->name('reports.update');
        Route::delete('/reports/schedules/{id}', [ReportController::class, 'archiveSchedule'])->whereNumber('id')->name('reports.archive');
    });

    // Owners and Administrators: manage team members and invitations.
    Route::middleware('ability:team.manage')->group(function (): void {
        Route::get('/settings/team', [TeamController::class, 'index'])->name('settings.team');
        Route::post('/settings/team/invitations', [TeamController::class, 'invite'])->middleware('throttle:20,1')->name('settings.team.invite');
        Route::post('/settings/team/invitations/{id}/resend', [TeamController::class, 'resendInvitation'])->whereNumber('id')->middleware('throttle:20,1')->name('settings.team.invitations.resend');
        Route::delete('/settings/team/invitations/{id}', [TeamController::class, 'revokeInvitation'])->whereNumber('id')->name('settings.team.invitations.revoke');
        Route::patch('/settings/team/members/{id}', [TeamController::class, 'update'])->whereNumber('id')->name('settings.team.members.update');
        Route::delete('/settings/team/members/{id}', [TeamController::class, 'destroy'])->whereNumber('id')->name('settings.team.members.destroy');
    });

    // Owners: workspace settings.
    Route::middleware('ability:workspace.manage')->group(function (): void {
        Route::patch('/settings/workspace', [SettingsController::class, 'workspace'])->name('settings.workspace');
    });
});
