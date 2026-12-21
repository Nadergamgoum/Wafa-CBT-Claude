<?php

use App\Http\Controllers\ContactController;
use App\Http\Controllers\EngagementController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\Portal\AccountController as PortalAccount;
use App\Http\Controllers\Portal\AuthController as PortalAuth;
use App\Http\Controllers\Portal\PolicyController as PortalPolicies;
use App\Http\Controllers\Portal\PortalController as Portal;
use App\Http\Controllers\Portal\RequestController as PortalRequests;
use App\Http\Controllers\Portal\SupportController as PortalSupport;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\TrackController;
use App\Http\Middleware\PortalRequestsLive;
use Illuminate\Support\Facades\Route;

Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [SeoController::class, 'robots'])->name('robots');

Route::post('enquiry', [ContactController::class, 'store'])->middleware('throttle:enquiries')->name('enquiry.store');
Route::post('t', [TrackController::class, 'store'])->middleware('throttle:tracking')->name('track');

Route::get('install', [InstallController::class, 'show'])->name('install');
Route::post('install', [InstallController::class, 'store'])->middleware('throttle:5,10');

/*
| Corporate client analytics portal (separate 'client' guard; 404 unless PORTAL_ENABLED=true).
| Consumption data is view-only: there is intentionally no consumption export or download route.
*/
Route::prefix('client')->name('client.')->middleware('portal')->group(function () {
    Route::get('/', fn () => redirect()->route('client.dashboard'));
    Route::get('login', [PortalAuth::class, 'show'])->name('login');
    Route::post('login', [PortalAuth::class, 'login'])->middleware('throttle:portal-login');
    Route::get('locale/{locale}', [PortalAuth::class, 'locale'])->whereIn('locale', ['en', 'ar'])->name('locale');
    // V5: invited colleagues choose their password; e-mail address changes are confirmed from the new mailbox.
    Route::get('setup/{token}', [PortalAccount::class, 'setupForm'])->where('token', '[A-Za-z0-9]{64}')->name('setup');
    Route::post('setup/{token}', [PortalAccount::class, 'setup'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:portal-login');
    Route::get('account/email/{token}', [PortalAccount::class, 'verifyEmail'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:portal-login')->name('account.email.verify');
    Route::middleware('auth:client')->group(function () {
        Route::post('logout', [PortalAuth::class, 'logout'])->name('logout');
        Route::get('dashboard', [Portal::class, 'dashboard'])->name('dashboard');
        Route::get('analysis', [Portal::class, 'analysis'])->name('analysis');
        Route::get('consumptions', fn () => redirect()->route('client.analysis'))->name('consumptions');
        // V4: the Zero-Value Transactions page was removed (a count stays on the Executive Dashboard); old links land there.
        Route::get('zero-value', fn () => redirect()->route('client.dashboard'));
        Route::get('active-members', [Portal::class, 'members'])->name('members');
        Route::post('active-members/export', [Portal::class, 'exportMembers'])->middleware('throttle:portal-export')->name('members.export');
        Route::get('employees', [Portal::class, 'employees'])->name('employees');
        // V5: service requests (cards, drafts, tracking, two-way messages, private documents).
        Route::get('requests', [PortalRequests::class, 'hub'])->name('requests.index');
        // V5.1: everything below is refused on the server until WAFA Admin switches client service requests on.
        Route::middleware(PortalRequestsLive::class)->group(function () {
            Route::get('requests/mine', [PortalRequests::class, 'index'])->name('requests.mine');
            Route::get('requests/new/{type}', [PortalRequests::class, 'create'])->where('type', '[a-z_]+')->name('requests.create');
            Route::post('requests/new/{type}', [PortalRequests::class, 'store'])->where('type', '[a-z_]+')->middleware('throttle:portal-requests')->name('requests.store');
            Route::get('requests/{reference}', [PortalRequests::class, 'show'])->name('requests.show');
            Route::post('requests/{reference}', [PortalRequests::class, 'update'])->middleware('throttle:portal-requests')->name('requests.update');
            Route::post('requests/{reference}/reply', [PortalRequests::class, 'reply'])->middleware('throttle:portal-requests')->name('requests.reply');
            Route::post('requests/{reference}/cancel', [PortalRequests::class, 'cancel'])->name('requests.cancel');
            Route::get('requests/{reference}/files/{file}', [PortalRequests::class, 'file'])->whereNumber('file')->name('requests.file');
            Route::get('notifications', [PortalRequests::class, 'notifications'])->name('notifications');
            Route::post('notifications/read', [PortalRequests::class, 'readAll'])->name('notifications.read');
        });
        // V5.2: Support Center. The landing page is always reachable (preview); everything else is refused on the server
        // until WAFA Admin switches Support Center Tickets on.
        Route::get('support', [PortalSupport::class, 'index'])->name('support.index');
        Route::middleware('portal.feature:support')->group(function () {
            Route::get('support/tickets', [PortalSupport::class, 'mine'])->name('support.mine');
            Route::get('support/new', [PortalSupport::class, 'create'])->name('support.create');
            Route::post('support/new', [PortalSupport::class, 'store'])->middleware('throttle:portal-requests')->name('support.store');
            Route::get('support/tickets/{reference}', [PortalSupport::class, 'show'])->name('support.show');
            Route::post('support/tickets/{reference}/reply', [PortalSupport::class, 'reply'])->middleware('throttle:portal-requests')->name('support.reply');
            Route::get('support/tickets/{reference}/files/{file}', [PortalSupport::class, 'file'])->whereNumber('file')->name('support.file');
        });
        // V5.2: Policies & Benefits. The page is always reachable; published documents only once WAFA switches the content on.
        Route::get('policies', [PortalPolicies::class, 'index'])->name('policies');
        Route::get('policies/documents/{document}', [PortalPolicies::class, 'document'])->whereNumber('document')
            ->middleware('portal.feature:policies')->name('policies.document');
        // V5: My profile & security; Client Administrators manage their organisation's portal users.
        Route::get('account', [PortalAccount::class, 'show'])->name('account');
        Route::post('account/profile', [PortalAccount::class, 'profile'])->name('account.profile');
        Route::post('account/password', [PortalAccount::class, 'password'])->middleware('throttle:portal-login')->name('account.password');
        Route::post('account/email', [PortalAccount::class, 'email'])->middleware('throttle:portal-login')->name('account.email');
        Route::get('account/users', [PortalAccount::class, 'users'])->name('account.users');
        Route::post('account/users', [PortalAccount::class, 'invite'])->middleware('throttle:portal-requests')->name('account.users.invite');
        Route::post('account/users/{id}', [PortalAccount::class, 'toggle'])->whereNumber('id')->name('account.users.toggle');
        Route::prefix('api')->name('api.')->middleware('throttle:portal-api')->group(function () {
            Route::post('request-members', [PortalRequests::class, 'memberSearch'])->middleware(PortalRequestsLive::class)->name('request.members');
            // POST (CSRF-protected): filter values, names and numbers never appear in URLs or access logs.
            Route::post('overview', [Portal::class, 'overview'])->name('overview');
            Route::post('summary', [Portal::class, 'summary'])->name('summary');
            Route::get('options', [Portal::class, 'options'])->name('options');
            Route::post('lookup', [Portal::class, 'lookup'])->name('lookup');
            Route::post('people', [Portal::class, 'people'])->name('people');
            Route::post('person', [Portal::class, 'person'])->name('person');
            Route::post('person/claims', [Portal::class, 'personClaims'])->name('person.claims');
            Route::post('families', [Portal::class, 'families'])->name('families');
            Route::post('family', [Portal::class, 'family'])->name('family');
            Route::post('members', [Portal::class, 'memberList'])->name('members');
        });
    });
});

/*
| Public pages are registered twice: English at the root and Arabic under /ar.
| Arabic route names are prefixed with "ar." — use lroute() to build URLs.
*/
$reserved = '(?!(?:admin|client|livewire|filament|install|up|ar|sitemap|robots|storage|uploads|build|images|fonts|t|enquiry)(?:/|$))';

foreach (['ar' => 'ar', 'en' => ''] as $locale => $prefix) {
    Route::prefix($prefix)
        ->name($locale === 'en' ? '' : 'ar.')
        ->middleware('locale:'.$locale)
        ->group(function () use ($reserved) {
            Route::get('/', [HomeController::class, 'show'])->name('home');
            Route::get('about', [PageController::class, 'about'])->name('about');
            Route::get('contact', [PageController::class, 'contact'])->name('contact');
            Route::get('insights', [InsightController::class, 'index'])->name('insights.index');
            Route::get('insights/category/{category:slug}', [InsightController::class, 'category'])->name('insights.category');
            Route::get('insights/{post:slug}', [InsightController::class, 'show'])->name('insights.show');
            Route::get('training-programs', [ProgramController::class, 'index'])->name('programs.index');
            Route::get('training-programs/{program:slug}', [ProgramController::class, 'show'])->name('programs.show');
            Route::get('corporate-engagements', [EngagementController::class, 'index'])->name('engagements.index');
            Route::get('corporate-engagements/{engagement:slug}', [EngagementController::class, 'show'])->name('engagements.show');
            Route::get('{category}/{service}', [ServiceController::class, 'show'])
                ->where(['category' => $reserved.'[a-z0-9-]+', 'service' => '[a-z0-9-]+'])->name('service');
            // Single-segment URLs serve both service-category landing pages and CMS pages.
            Route::get('{slug}', [PageController::class, 'resolve'])
                ->where('slug', $reserved.'[a-z0-9-]+')->name('page');
        });
}
