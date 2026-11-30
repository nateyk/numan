<?php

use App\Http\Controllers\ActivityReactionController;
use App\Http\Controllers\Admin\AdminCargoTypeController;
use App\Http\Controllers\Admin\AdminFreightController;
use App\Http\Controllers\Admin\AdminLocationController;
use App\Http\Controllers\Admin\AdminNotificationController;
use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Admin\AdminSearchController;
use App\Http\Controllers\Admin\AdminTelegramAlertsController;
use App\Http\Controllers\Admin\AdminTruckTypeController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BroadcastController;
use App\Http\Controllers\Admin\ChapaPaymentSettingsController;
use App\Http\Controllers\Admin\CohortAnalysisController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FeatureFlagController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\ImpersonationLogController;
use App\Http\Controllers\Admin\LogViewerController;
use App\Http\Controllers\Admin\MailTemplateController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Admin\MarketplaceManualPaymentController;
use App\Http\Controllers\Admin\MarketplacePaymentController;
use App\Http\Controllers\Admin\MarketplacePaymentInstructionsController;
use App\Http\Controllers\Admin\MarketplacePaymentReviewController;
use App\Http\Controllers\Admin\MarketplacePlanController;
use App\Http\Controllers\Admin\MarketplaceRevealAnalyticsController;
use App\Http\Controllers\Admin\MarketplaceSettingController;
use App\Http\Controllers\Admin\NotificationAnalyticsController;
use App\Http\Controllers\Admin\OnboardingInsightsController;
use App\Http\Controllers\Admin\PermissionPresetController;
use App\Http\Controllers\Admin\RetentionController;
use App\Http\Controllers\Admin\RevenueAnalyticsController;
use App\Http\Controllers\Admin\ScheduledTaskController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\SeoMetadataController;
use App\Http\Controllers\Admin\StatusIncidentController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\TranslationController;
use App\Http\Controllers\Admin\UserAnalyticsController;
use App\Http\Controllers\Admin\UserApiTokenController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserNoteController;
use App\Http\Controllers\Admin\UserSessionController;
use App\Http\Controllers\Admin\WorkspaceActivityHeatmapController;
use App\Http\Controllers\ApiUsageController;
use App\Http\Controllers\Auth\MagicLinkController;
use App\Http\Controllers\Auth\SocialiteController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ChangelogController;
use App\Http\Controllers\ChangelogWidgetController;
use App\Http\Controllers\ExperienceFeedbackController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\Freight\FreightCargoController;
use App\Http\Controllers\Freight\FreightInterestAcceptanceController;
use App\Http\Controllers\Freight\FreightInterestController;
use App\Http\Controllers\Freight\FreightInterestStatusController;
use App\Http\Controllers\Freight\FreightPostController;
use App\Http\Controllers\Freight\FreightPostLifecycleController;
use App\Http\Controllers\Freight\FreightReportController;
use App\Http\Controllers\Freight\FreightReviewController;
use App\Http\Controllers\Freight\FreightRouteController;
use App\Http\Controllers\Freight\FreightScheduleController;
use App\Http\Controllers\Freight\MarketplaceConnectionController;
use App\Http\Controllers\Freight\MarketplaceConnectionOutcomeController;
use App\Http\Controllers\Freight\PublicFreightDiscoveryController;
use App\Http\Controllers\Freight\RoutePreviewController;
use App\Http\Controllers\Freight\TransporterMyInterestsController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LocationSearchController;
use App\Http\Controllers\Marketplace\ChapaCallbackController;
use App\Http\Controllers\Marketplace\ChapaPaymentStatusController;
use App\Http\Controllers\Marketplace\ChapaServerCallbackController;
use App\Http\Controllers\Marketplace\ChapaWebhookController;
use App\Http\Controllers\Marketplace\CheckoutController;
use App\Http\Controllers\Marketplace\ManualPaymentController;
use App\Http\Controllers\MemberActivityController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingChecklistController;
use App\Http\Controllers\PersonalDashboardController;
use App\Http\Controllers\PhoneNumberController;
use App\Http\Controllers\ProfileDocumentController;
use App\Http\Controllers\ProfileSetupController;
use App\Http\Controllers\ProfileVerificationController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\PublicProfileShowController;
use App\Http\Controllers\ResolveOsmLocationController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Settings\WorkspaceLogoController;
use App\Http\Controllers\Settings\WorkspaceSecurityController;
use App\Http\Controllers\StatusPageController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamImportController;
use App\Http\Controllers\TourController;
use App\Http\Controllers\UsageController;
use App\Http\Controllers\WebhookEndpointController;
use App\Http\Controllers\WebhookLogController;
use App\Http\Controllers\WorkspaceActivityController;
use App\Http\Controllers\WorkspaceAnalyticsController;
use App\Http\Controllers\WorkspaceAnnouncementController;
use App\Http\Controllers\WorkspaceApiKeyController;
use App\Http\Controllers\WorkspaceCommentController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceExportController;
use App\Http\Controllers\WorkspaceInviteLinkController;
use App\Http\Controllers\WorkspaceRetentionController;
use App\Http\Controllers\WorkspaceSearchController;
use App\Http\Controllers\WorkspaceTrashController;
use App\Http\Middleware\EnsureInterestsEnabled;
use App\Http\Middleware\EnsureWorkspaceUiEnabled;
use App\Http\Middleware\PreventFreightPageCaching;
use App\Http\Middleware\RequireAdminTwoFactor;
use App\Models\MarketplacePlan;
use App\Models\Profile;
use App\Models\ProfileDocument;
use App\Services\MarketplaceSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', function () {
    $marketplacePlans = [];
    if (Schema::hasTable('marketplace_plans')) {
        $dbPlans = MarketplacePlan::active()->ordered()->get();
        if ($dbPlans->isNotEmpty()) {
            $marketplacePlans = $dbPlans->map(fn ($p) => [
                'slug' => $p->slug,
                'name' => $p->name,
                'description' => $p->description,
                'price_weekly_etb' => (float) $p->price_weekly_etb,
                'price_monthly_etb' => (float) $p->price_monthly_etb,
                'price_yearly_etb' => (float) $p->price_yearly_etb,
                'is_popular' => (bool) $p->is_popular,
                'features' => $p->features ?? [],
                'limits' => $p->limits ?? [],
            ])->values()->all();
        }
    }
    if ($marketplacePlans === []) {
        $marketplacePlans = collect(config('marketplace.plans', []))->map(fn ($plan, $slug) => [
            'slug' => $slug,
            'name' => $plan['name'],
            'description' => $plan['description'] ?? null,
            'price_weekly_etb' => (float) ($plan['price_weekly_etb'] ?? 0),
            'price_monthly_etb' => (float) ($plan['price_monthly_etb'] ?? 0),
            'price_yearly_etb' => (float) ($plan['price_yearly_etb'] ?? 0),
            'is_popular' => (bool) ($plan['popular'] ?? false),
            'features' => $plan['features'] ?? [],
            'limits' => $plan['limits'] ?? [],
        ])->values()->all();
    }

    return Inertia::render('welcome', [
        'canRegister' => Features::enabled(Features::registration()),
        'appUrl' => rtrim((string) config('app.url'), '/'),
        'marketplacePlans' => $marketplacePlans,
        // Free limits come from admin-editable settings, never hardcoded text.
        'freeLimits' => app(MarketplaceSettingsService::class)->all(),
    ]);
})->name('home');

// Browsing is a member feature. Keep the familiar URLs, but never send
// listing payloads to unauthenticated visitors (including /discover and detail).
Route::middleware(['auth', PreventFreightPageCaching::class])->group(function () {
    Route::get('/freight', [PublicFreightDiscoveryController::class, 'index'])->name('freight.discovery');
    Route::get('/freight/{ulid}', [PublicFreightDiscoveryController::class, 'show'])->name('freight.public.show');
    Route::post('/freight/{ulid}/report', [FreightReportController::class, 'store'])->middleware('throttle:5,1')->name('freight.report');
    Route::get('/discover', [PublicFreightDiscoveryController::class, 'index'])->name('discover');
});

// The old directory URL now leads to freight discovery; public profile pages
// remain available through their own URLs.
Route::redirect('/transporters', '/freight')->name('transporters.index');
Route::get('/p/{profile}', [PublicProfileShowController::class, 'show'])->name('profiles.show');

// The old directory URL is linked from mail and search results. Redirect it
// permanently rather than deleting it, but only for a profile the viewer may
// actually see. A hidden consignor must 404 here exactly as it does on /p.
Route::get('/transporters/{slug}', function (string $slug) {
    $profile = Profile::query()->where('slug', $slug)->firstOrFail();

    if (! Gate::allows('view', $profile)) {
        abort(404);
    }

    return redirect(route('profiles.show', $profile), 301);
})->name('transporters.show');

// Magic Link Auth Routes
Route::middleware('guest')->group(function () {
    Route::get('/magic-login', [MagicLinkController::class, 'create'])->name('magic-link.create');
    Route::post('/magic-login', [MagicLinkController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('magic-link.store');
    Route::get('/magic-login/{user}', [MagicLinkController::class, 'authenticate'])
        ->middleware('signed')
        ->name('magic-link.authenticate');
});

// Public changelog
Route::get('/changelog', [ChangelogController::class, 'index'])->name('changelog');

// Public status page
Route::get('/status', [StatusPageController::class, 'index'])->name('status');

// Public invitation acceptance route
Route::get('/invitations/{token}', [InvitationController::class, 'show'])
    ->name('invitations.show');
Route::post('/invitations/{token}/accept', [InvitationController::class, 'accept'])
    ->middleware('auth')
    ->name('invitations.accept');

// Public invite link routes
Route::get('/join/{token}', [WorkspaceInviteLinkController::class, 'show'])->name('invite-links.show');
Route::post('/join/{token}', [WorkspaceInviteLinkController::class, 'join'])->middleware('auth')->name('invite-links.join');

// The public profile must be reachable before verification, onboarding, and 2FA.
// It is the surface a brand-new account lands on from the first-post dialog, so
// this group deliberately carries only `auth` and `workspace`.
Route::middleware(['auth', 'workspace'])->group(function () {
    Route::get('/public-profile', [PublicProfileController::class, 'edit'])->name('public-profile.edit');
    Route::patch('/public-profile', [PublicProfileController::class, 'update'])->name('public-profile.update');
    Route::put('/public-profile/transport', [PublicProfileController::class, 'updateTransport'])->name('public-profile.transport.update');
    Route::post('/public-profile/setup', [ProfileSetupController::class, 'store'])->name('public-profile.setup');
    Route::post('/public-profile/verification', [ProfileVerificationController::class, 'store'])->name('public-profile.verification.store');
    Route::post('/public-profile/documents', [ProfileDocumentController::class, 'store'])->name('public-profile.documents.store');
    Route::delete('/public-profile/documents/{document}', [ProfileDocumentController::class, 'destroy'])->name('public-profile.documents.destroy');
    Route::get('/public-profile/documents/{document}/download', [ProfileDocumentController::class, 'download'])->name('public-profile.documents.download');
});

Route::middleware(['auth', 'verified', 'workspace', 'require2fa', 'workspace.ip', 'workspace.suspended'])->group(function () {
    Route::get('dashboard', [PersonalDashboardController::class, 'index'])->name('dashboard');

    // Workspace routes
    Route::prefix('workspaces')->name('workspaces.')->middleware(EnsureWorkspaceUiEnabled::class)->group(function () {
        Route::get('/', [WorkspaceController::class, 'index'])->name('index');
        Route::get('/create', [WorkspaceController::class, 'create'])->name('create');
        Route::post('/', [WorkspaceController::class, 'store'])->name('store');
        Route::get('/settings', [WorkspaceController::class, 'settings'])->name('settings');
        Route::put('/settings', [WorkspaceController::class, 'update'])->name('update');
        Route::post('/settings/logo', [WorkspaceLogoController::class, 'update'])->name('logo.update');
        Route::delete('/settings/logo', [WorkspaceLogoController::class, 'destroy'])->name('logo.destroy');
        Route::get('/export', [WorkspaceExportController::class, 'export'])->name('export');
        Route::delete('/', [WorkspaceController::class, 'destroy'])->name('destroy');
        Route::post('/{workspace}/switch', [WorkspaceController::class, 'switch'])->name('switch');

        // Workspace Trash
        Route::get('/trash', [WorkspaceTrashController::class, 'index'])->name('trash');
        Route::post('/trash/{workspace}/restore', [WorkspaceTrashController::class, 'restore'])->name('trash.restore');
        Route::delete('/trash/{workspace}', [WorkspaceTrashController::class, 'forceDelete'])->name('trash.force-delete');

        Route::get('/{workspace}/activity', [WorkspaceActivityController::class, 'index'])->name('activity');
        Route::get('/{workspace}/activity/export', [WorkspaceActivityController::class, 'export'])->name('activity.export');
        Route::get('/analytics', [WorkspaceAnalyticsController::class, 'index'])->name('analytics');

        // Workspace API Keys
        Route::get('/api-keys', [WorkspaceApiKeyController::class, 'index'])->name('api-keys.index');
        Route::post('/api-keys', [WorkspaceApiKeyController::class, 'store'])->name('api-keys.store');
        Route::delete('/api-keys/{id}', [WorkspaceApiKeyController::class, 'destroy'])->name('api-keys.destroy');

        // API Usage Dashboard
        Route::get('/api-usage', [ApiUsageController::class, 'index'])->name('api-usage.index');
        Route::get('/api-usage/logs', [ApiUsageController::class, 'logs'])->name('api-usage.logs');

        // Webhook routes
        Route::prefix('{workspace}/webhooks')->name('webhooks.')->group(function () {
            Route::get('/', [WebhookEndpointController::class, 'index'])->name('index');
            Route::post('/', [WebhookEndpointController::class, 'store'])->name('store');
            Route::put('/{webhookEndpoint}', [WebhookEndpointController::class, 'update'])->name('update');
            Route::delete('/{webhookEndpoint}', [WebhookEndpointController::class, 'destroy'])->name('destroy');
            Route::post('/{webhookEndpoint}/ping', [WebhookEndpointController::class, 'ping'])->name('ping');

            Route::get('/logs', [WebhookLogController::class, 'index'])->name('logs.index');
            Route::post('/logs/{webhookLog}/retry', [WebhookLogController::class, 'retry'])->name('logs.retry');
            Route::get('/verification-guide', [WebhookEndpointController::class, 'verificationGuide'])->name('verification-guide');
        });
    });

    // Team routes
    Route::prefix('team')->name('team.')->middleware(EnsureWorkspaceUiEnabled::class)->group(function () {
        Route::get('/', [TeamController::class, 'index'])->name('index');
        Route::post('/invite', [TeamController::class, 'invite'])->middleware('throttle:invitations')->name('invite');
        Route::delete('/members/{user}', [TeamController::class, 'removeMember'])->name('remove');
        Route::put('/members/{user}/role', [TeamController::class, 'updateRole'])->name('update-role');
        Route::put('/members/{user}/permissions', [TeamController::class, 'updatePermissions'])->name('update-permissions');
        Route::post('/transfer-ownership/{user}', [TeamController::class, 'transferOwnership'])->name('transfer-ownership');
        Route::delete('/invitations/{invitation}', [TeamController::class, 'cancelInvitation'])->name('cancel-invitation');
        Route::post('/invitations/{invitation}/resend', [TeamController::class, 'resendInvitation'])->name('resend-invitation');
        Route::get('/activity-report', [MemberActivityController::class, 'index'])->name('activity-report');
        Route::get('/export-members', [TeamController::class, 'exportMembers'])->name('export-members');
        Route::post('/bulk-action', [TeamController::class, 'bulkAction'])->name('bulk-action');

        // CSV Import
        Route::get('/import', [TeamImportController::class, 'index'])->name('import');
        Route::post('/import/preview', [TeamImportController::class, 'preview'])->name('import.preview');
        Route::post('/import/process', [TeamImportController::class, 'process'])->name('import.process');

        // Invite Links
        Route::post('/invite-links', [WorkspaceInviteLinkController::class, 'store'])->name('invite-links.store');
        Route::delete('/invite-links/{id}', [WorkspaceInviteLinkController::class, 'destroy'])->name('invite-links.destroy');
    });

    // Billing routes
    Route::prefix('billing')->name('billing.')->group(function () {
        Route::get('/', [BillingController::class, 'index'])->name('index');
        Route::get('/plans', [BillingController::class, 'plans'])->name('plans');
        Route::get('/compare', [BillingController::class, 'compare'])->name('compare');
        Route::get('/history', [BillingController::class, 'history'])->name('history');
        Route::post('/subscribe', [BillingController::class, 'subscribe'])->name('subscribe');
        Route::post('/cancel', [BillingController::class, 'cancel'])->name('cancel');
        Route::post('/resume', [BillingController::class, 'resume'])->name('resume');
        Route::get('/portal', [BillingController::class, 'portal'])->name('portal');
        Route::get('/invoices/{invoice}', [BillingController::class, 'downloadInvoice'])->name('invoice.download');
    });

    Route::post('/marketplace/checkout', [CheckoutController::class, 'store'])->name('marketplace.checkout');

    // Manual payment. Deliberately a separate entry point from Chapa rather than
    // a branch inside CheckoutController: the two rails share a fulfilment path
    // but nothing else, and merging them would put a manual reference through
    // code that talks to a payment gateway.
    Route::get('/marketplace/manual/{plan}/{interval}', [ManualPaymentController::class, 'create'])
        ->middleware('throttle:manual-payment-instructions')
        ->name('marketplace.manual.create');
    Route::post('/marketplace/manual', [ManualPaymentController::class, 'store'])
        ->middleware('throttle:manual-payment-submit')
        ->name('marketplace.manual.store');
    Route::get('/marketplace/manual', [ManualPaymentController::class, 'index'])->name('marketplace.manual.index');
    Route::get('/marketplace/manual/{transaction}', [ManualPaymentController::class, 'show'])->name('marketplace.manual.show');
    Route::get('/chapa/callback/{tx_ref}', [ChapaCallbackController::class, 'show'])->name('chapa.callback');
    Route::post('/marketplace/payments/{tx_ref}/verify', [ChapaPaymentStatusController::class, 'verify'])
        ->middleware('throttle:10,1')->name('marketplace.payments.verify');
    // Workspace Security Settings
    Route::get('/settings/workspace-security', [WorkspaceSecurityController::class, 'index'])->middleware(EnsureWorkspaceUiEnabled::class)->name('workspace.security');
    Route::put('/settings/workspace-security', [WorkspaceSecurityController::class, 'update'])->middleware(EnsureWorkspaceUiEnabled::class)->name('workspace.security.update');

    // Workspace Danger Zone
    Route::get('/settings/workspace-danger-zone', [WorkspaceController::class, 'dangerZone'])->middleware(EnsureWorkspaceUiEnabled::class)->name('workspace.danger-zone');
    Route::delete('/workspaces/leave', [WorkspaceController::class, 'leave'])->middleware(EnsureWorkspaceUiEnabled::class)->name('workspaces.leave');

    // Onboarding Checklist
    Route::get('/onboarding-checklist', [OnboardingChecklistController::class, 'index'])->name('onboarding-checklist.index');
    Route::post('/onboarding-checklist/dismiss', [OnboardingChecklistController::class, 'dismiss'])->name('onboarding-checklist.dismiss');

    // Product Tour
    Route::post('/tour/complete', [TourController::class, 'complete'])->name('tour.complete');

    // Changelog Widget
    Route::get('/changelog-widget', [ChangelogWidgetController::class, 'index'])->name('changelog-widget.index');
    Route::post('/changelog-widget/mark-read', [ChangelogWidgetController::class, 'markRead'])->name('changelog-widget.mark-read');

    // Workspace-only collaboration/analytics routes remain registered for a
    // future team launch, but are unavailable in personal account mode.
    Route::middleware(EnsureWorkspaceUiEnabled::class)->group(function () {
        // Workspace Activity Feed Widget
        Route::get('/workspace-activity-feed', [WorkspaceActivityController::class, 'feed'])->name('workspace-activity-feed');

        // Workspace Retention Insights Widget
        Route::get('/workspace-retention-insights', [WorkspaceRetentionController::class, 'index'])->name('workspace-retention-insights');

        // Workspace Comments
        Route::get('/workspaces/{workspace}/comments', [WorkspaceCommentController::class, 'index'])->name('workspaces.comments.index');
        Route::post('/workspaces/{workspace}/comments', [WorkspaceCommentController::class, 'store'])->name('workspaces.comments.store');
        Route::put('/workspaces/{workspace}/comments/{comment}', [WorkspaceCommentController::class, 'update'])->name('workspaces.comments.update');
        Route::delete('/workspaces/{workspace}/comments/{comment}', [WorkspaceCommentController::class, 'destroy'])->name('workspaces.comments.destroy');
        Route::post('/workspaces/{workspace}/comments/{comment}/resolve', [WorkspaceCommentController::class, 'resolve'])->name('workspaces.comments.resolve');
        Route::get('/workspaces/{workspace}/comments/{comment}/replies', [WorkspaceCommentController::class, 'replies'])->name('workspaces.comments.replies');

        // Workspace Announcements
        Route::get('/workspaces/{workspace}/announcements', [WorkspaceAnnouncementController::class, 'index'])->name('workspaces.announcements.index');
        Route::post('/workspaces/{workspace}/announcements', [WorkspaceAnnouncementController::class, 'store'])->name('workspaces.announcements.store');
        Route::get('/workspaces/{workspace}/announcements/{announcement}', [WorkspaceAnnouncementController::class, 'show'])->name('workspaces.announcements.show');
        Route::put('/workspaces/{workspace}/announcements/{announcement}', [WorkspaceAnnouncementController::class, 'update'])->name('workspaces.announcements.update');
        Route::delete('/workspaces/{workspace}/announcements/{announcement}', [WorkspaceAnnouncementController::class, 'destroy'])->name('workspaces.announcements.destroy');
        Route::post('/workspaces/{workspace}/announcements/{announcement}/dismiss', [WorkspaceAnnouncementController::class, 'dismiss'])->name('workspaces.announcements.dismiss');
        Route::post('/workspaces/{workspace}/announcements/{announcement}/pin', [WorkspaceAnnouncementController::class, 'pin'])->name('workspaces.announcements.pin');
        Route::get('/workspaces/{workspace}/announcements/banners/active', [WorkspaceAnnouncementController::class, 'activeBanners'])->name('workspaces.announcements.banners');

        // Activity Reactions
        Route::get('/workspaces/{workspace}/reactions', [ActivityReactionController::class, 'index'])->name('workspaces.reactions.index');
        Route::post('/workspaces/{workspace}/reactions', [ActivityReactionController::class, 'store'])->name('workspaces.reactions.store');
        Route::delete('/workspaces/{workspace}/activities/{activity}/reactions', [ActivityReactionController::class, 'destroy'])->name('workspaces.reactions.destroy');

        // Workspace Search
        Route::get('/workspaces/{workspace}/search', [WorkspaceSearchController::class, 'search'])->name('workspaces.search');
        Route::get('/workspaces/{workspace}/search/suggestions', [WorkspaceSearchController::class, 'suggestions'])->name('workspaces.search.suggestions');
    });

    // Usage Dashboard
    Route::get('/usage', [UsageController::class, 'index'])->name('usage.index');

    // The old transporter profile is now a section of the single public
    // profile. The URL still works for bookmarks, but it only forwards.
    Route::match(['get', 'post', 'put', 'patch'], '/my-transporter-profile', fn () => redirect('/public-profile'))
        ->name('transporter.profile.index');

    // A legacy document link belongs to a ProfileDocument now. Forward it to
    // the consolidated download route when the document exists; otherwise send
    // the owner back to the page that can show them what is missing.
    Route::get('/my-transporter-profile/documents/{document}/download', function (string $document) {
        $profileDocument = ProfileDocument::query()->find($document);

        return $profileDocument === null
            ? redirect('/public-profile')
            : redirect("/public-profile/documents/{$profileDocument->id}/download");
    })->name('transporter.documents.download');

    // Freight posting — draft-first wizard
    Route::get('/my-freight', [FreightPostController::class, 'index'])->name('freight.index');
    Route::post('/my-freight', [FreightPostController::class, 'store'])->name('freight.store');
    Route::get('/my-freight/{ulid}', [FreightPostController::class, 'show'])->name('freight.show');
    Route::delete('/my-freight/{ulid}', [FreightPostController::class, 'destroy'])->name('freight.destroy');
    Route::post('/my-freight/{ulid}/close', [FreightPostLifecycleController::class, 'close'])->name('freight.close');
    Route::post('/my-freight/{ulid}/arrive', [FreightPostLifecycleController::class, 'arrive'])->name('freight.arrive');
    Route::get('/my-freight/{ulid}/route', [FreightRouteController::class, 'show'])->name('freight.route.show');
    Route::put('/my-freight/{ulid}/route', [FreightRouteController::class, 'update'])->name('freight.route.update');
    Route::get('/my-freight/{ulid}/cargo', [FreightCargoController::class, 'show'])->name('freight.cargo.show');
    Route::put('/my-freight/{ulid}/cargo', [FreightCargoController::class, 'update'])->name('freight.cargo.update');
    Route::get('/my-freight/{ulid}/schedule', [FreightScheduleController::class, 'show'])->name('freight.schedule.show');
    Route::put('/my-freight/{ulid}/schedule', [FreightScheduleController::class, 'update'])->name('freight.schedule.update');
    Route::get('/my-freight/{ulid}/review', [FreightReviewController::class, 'show'])->name('freight.review.show');
    Route::post('/my-freight/{ulid}/submit', [FreightReviewController::class, 'submit'])->name('freight.submit');
    Route::match(['get', 'post'], '/freight/routes/preview', [RoutePreviewController::class, 'preview'])->name('freight.routes.preview');

    // The board's primary action: see the consignor's contact from the listing.
    Route::post('/freight/{ulid}/reveal', [MarketplaceConnectionController::class, 'revealFromPost'])->name('freight.reveal');

    // Freight interests — hidden unless the flag restores the loop. The
    // controllers are untouched, so flag-on behaves exactly as before.
    Route::middleware(EnsureInterestsEnabled::class)->group(function (): void {
        Route::get('/my-freight/{ulid}/interests', [FreightInterestController::class, 'index'])->name('freight.interests.index');
        Route::post('/my-freight/{ulid}/interests', [FreightInterestController::class, 'store'])->name('freight.interests.store');
        Route::post('/interests/{interest}/withdraw', [TransporterMyInterestsController::class, 'withdraw'])->name('freight.interests.withdraw');
        Route::post('/interests/{interest}/shortlist', [FreightInterestStatusController::class, 'shortlist'])->name('freight.interests.shortlist');
        Route::post('/interests/{interest}/reject', [FreightInterestStatusController::class, 'reject'])->name('freight.interests.reject');
        Route::post('/interests/{interest}/accept', [FreightInterestAcceptanceController::class, 'accept'])->name('freight.interests.accept');
        Route::get('/my-interests', [TransporterMyInterestsController::class, 'index'])->name('freight.my-interests');
        Route::post('/interests/{interest}/reveal', [MarketplaceConnectionController::class, 'revealFromInterest'])->name('freight.interests.reveal');
    });

    // Connections
    Route::get('/connections', [MarketplaceConnectionController::class, 'index'])->name('connections.index');
    Route::get('/connections/{public_id}', [MarketplaceConnectionController::class, 'show'])->name('connections.show');
    Route::post('/connections/{public_id}/outcome', [MarketplaceConnectionOutcomeController::class, 'store'])->name('connections.outcome');
    Route::post('/connections/{public_id}/reveal', [MarketplaceConnectionController::class, 'reveal'])->name('connections.reveal');

    // Impersonation
    Route::post('/admin/impersonate/leave', [ImpersonationController::class, 'leave'])->name('admin.impersonate.leave');
});

// 2FA Enforcement Wall (auth only, no require2fa to avoid infinite redirect)
Route::middleware(['auth', 'verified', 'workspace'])->group(function () {
    Route::get('/workspace/2fa-required', [WorkspaceSecurityController::class, 'twoFactorRequired'])->name('workspace.two-factor-required');
});

// Workspace Suspension Wall
Route::middleware(['auth', 'verified', 'workspace'])->group(function () {
    Route::get('/workspace/suspended', function (Request $request) {
        $workspace = $request->user()->currentWorkspace;

        if (! $workspace || ! $workspace->suspended_at) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('workspace-suspended', [
            'workspace' => [
                'name' => $workspace->name,
                'suspended_at' => $workspace->suspended_at->toIso8601String(),
                'suspension_reason' => $workspace->suspension_reason,
            ],
        ]);
    })->name('workspace.suspended');
});

// Reference data search (public for location search, OSM autocomplete)
Route::get('/locations/search', [LocationSearchController::class, '__invoke'])
    ->middleware('throttle:60,1,location-search')->name('locations.search');

// Materialise a picked OSM result as a real locations row.
//
// Behind auth because it writes. Throttled because it writes a row per distinct
// feature, and a script hitting it with a list of place ids would otherwise fill
// the locations table with places nobody asked for.
Route::post('/locations/resolve-osm', ResolveOsmLocationController::class)
    ->middleware(['auth', 'throttle:30,60'])
    ->name('locations.resolve-osm');

Route::middleware(['auth'])->group(function () {

    // The three-step onboarding wizard is retired. Old bookmarks and emails
    // land on the page that manages the same consolidated profile.
    Route::redirect('/onboarding', '/public-profile');

    Route::post('/profile/phone', [PhoneNumberController::class, 'update'])->name('profile.phone.update');

    Route::get('/notifications', [NotificationController::class, 'page'])->name('notifications.page');

    // Help Center
    Route::get('/help', function () {
        return Inertia::render('help');
    })->name('help.index');

    // Notifications API
    Route::prefix('api/notifications')->middleware('throttle:api')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('mark-all-read');
        Route::delete('/read', [NotificationController::class, 'clearRead'])->name('clear-read');
        Route::patch('/{id}/read', [NotificationController::class, 'markAsRead'])->name('mark-read');
        Route::delete('/{id}', [NotificationController::class, 'destroy'])->name('destroy');
    });

    // Stop impersonating outside of superadmin middleware (since active user is standard user)
    Route::post('/admin/impersonate/leave', [ImpersonationController::class, 'leave'])->name('admin.impersonate.leave');

    // User Feedback
    Route::post('/feedback', [FeedbackController::class, 'store'])->name('feedback.store');

    // Experience Survey (proactive, account-age gated)
    Route::post('/experience-feedback', [ExperienceFeedbackController::class, 'store'])->middleware('throttle:api')->name('experience-feedback.store');
    Route::post('/experience-feedback/dismiss', [ExperienceFeedbackController::class, 'dismiss'])->middleware('throttle:api')->name('experience-feedback.dismiss');

    // Global Search
    Route::get('/api/search', [SearchController::class, 'index'])->name('search.index');
});

// Stripe webhook (no CSRF, no auth)
Route::post('/stripe/webhook', [StripeWebhookController::class, 'handleWebhook'])
    ->name('cashier.webhook');

// Chapa webhook (no CSRF, no auth)
// Provider callback is public: Chapa does not have the payer's browser session.
// This route verifies payment directly with Chapa before any subscription grant.
Route::get('/chapa/notify/{tx_ref}', [ChapaServerCallbackController::class, 'handle'])
    ->middleware('throttle:20,1')->name('chapa.server-callback');

Route::post('/webhooks/chapa', [ChapaWebhookController::class, 'handle'])
    ->name('webhooks.chapa');

// Public locale switch
Route::patch('/locale', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware('guest')->group(function () {
    Route::get('auth/{provider}/redirect', [SocialiteController::class, 'redirect'])
        ->name('socialite.redirect')
        ->where('provider', 'github|google');

    Route::get('auth/{provider}/callback', [SocialiteController::class, 'callback'])
        ->name('socialite.callback')
        ->where('provider', 'github|google');
});

require __DIR__.'/settings.php';

// Admin routes
Route::middleware(['auth', 'superadmin'])->prefix('admin')->name('admin.')->group(function () {
    // 2FA Enforcement Wall
    Route::get('/2fa-required', [SecurityController::class, 'twoFactorRequired'])->name('two-factor-required');

    Route::middleware([RequireAdminTwoFactor::class])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/quick-stats', [DashboardController::class, 'quickStats'])->name('quick-stats');
        Route::get('/search', [AdminSearchController::class, 'search'])->name('search');
        Route::post('/impersonate/{user}', [ImpersonationController::class, 'impersonate'])->name('impersonate');

        // User Management
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/export', [UserController::class, 'export'])->name('users.export');
        Route::post('/users/bulk-export', [UserController::class, 'bulkExport'])->name('users.bulk-export');
        Route::post('/users/bulk-verify-email', [UserController::class, 'bulkVerifyEmail'])->name('users.bulk-verify-email');
        Route::post('/users/bulk-suspend', [UserController::class, 'bulkSuspend'])->name('users.bulk-suspend');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::post('/users/{user}/restore', [UserController::class, 'restore'])->name('users.restore');
        Route::get('/users/{user}/sessions', [UserSessionController::class, 'index'])->name('users.sessions.index');
        Route::delete('/users/{user}/sessions/{sessionId}', [UserSessionController::class, 'destroy'])->name('users.sessions.destroy');
        Route::delete('/users/{user}/sessions', [UserSessionController::class, 'destroyAll'])->name('users.sessions.destroy-all');
        Route::get('/users/{user}/api-tokens', [UserApiTokenController::class, 'index'])->name('users.api-tokens.index');
        Route::post('/users/{user}/api-tokens', [UserApiTokenController::class, 'store'])->name('users.api-tokens.store');
        Route::delete('/users/{user}/api-tokens/{tokenId}', [UserApiTokenController::class, 'destroy'])->name('users.api-tokens.destroy');

        // User Notes
        Route::get('/users/{user}/notes', [UserNoteController::class, 'index'])->name('users.notes.index');
        Route::post('/users/{user}/notes', [UserNoteController::class, 'store'])->name('users.notes.store');
        Route::delete('/users/{user}/notes/{note}', [UserNoteController::class, 'destroy'])->name('users.notes.destroy');

        // Workspace Management
        Route::get('/workspaces', [App\Http\Controllers\Admin\WorkspaceController::class, 'index'])->name('workspaces.index');
        Route::post('/workspaces/{workspace}/suspend', [App\Http\Controllers\Admin\WorkspaceController::class, 'suspend'])->name('workspaces.suspend');
        Route::post('/workspaces/{workspace}/unsuspend', [App\Http\Controllers\Admin\WorkspaceController::class, 'unsuspend'])->name('workspaces.unsuspend');
        Route::post('/workspaces/{workspace}/override-plan', [App\Http\Controllers\Admin\WorkspaceController::class, 'overridePlan'])->name('workspaces.override-plan');

        // Audit Logs
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('audit-logs.export');
        Route::get('/impersonation-logs', [ImpersonationLogController::class, 'index'])->name('impersonation-logs.index');
        Route::get('/impersonation-logs/export', [ImpersonationLogController::class, 'export'])->name('impersonation-logs.export');

        // Broadcasts
        Route::get('/broadcasts', [BroadcastController::class, 'index'])->name('broadcasts.index');
        Route::post('/broadcasts', [BroadcastController::class, 'store'])->name('broadcasts.store');

        // System Logs
        Route::get('/logs', [LogViewerController::class, 'index'])->name('logs.index');
        Route::get('/logs/{file}/download', [LogViewerController::class, 'download'])->where('file', '.*')->name('logs.download');
        Route::get('/logs/{file}', [LogViewerController::class, 'show'])->where('file', '.*')->name('logs.show');
        Route::delete('/logs/{file}', [LogViewerController::class, 'destroy'])->where('file', '.*')->name('logs.destroy');

        // Announcements
        Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
        Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
        Route::post('/announcements/{announcement}/toggle', [AnnouncementController::class, 'toggle'])->name('announcements.toggle');
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

        // Feature Flags
        Route::get('/feature-flags', [FeatureFlagController::class, 'index'])->name('feature-flags.index');
        Route::post('/feature-flags', [FeatureFlagController::class, 'store'])->name('feature-flags.store');
        Route::put('/feature-flags/{featureFlag}', [FeatureFlagController::class, 'update'])->name('feature-flags.update');
        Route::delete('/feature-flags/{featureFlag}', [FeatureFlagController::class, 'destroy'])->name('feature-flags.destroy');

        // Email Templates
        Route::get('/mail-templates', [MailTemplateController::class, 'index'])->name('mail-templates.index');
        Route::get('/mail-templates/{mailTemplate}/edit', [MailTemplateController::class, 'edit'])->name('mail-templates.edit');
        Route::put('/mail-templates/{mailTemplate}', [MailTemplateController::class, 'update'])->name('mail-templates.update');

        // User Feedback
        Route::get('/feedback', [App\Http\Controllers\Admin\FeedbackController::class, 'index'])->name('feedback.index');
        Route::put('/feedback/{feedback}', [App\Http\Controllers\Admin\FeedbackController::class, 'update'])->name('feedback.update');
        Route::delete('/feedback/{feedback}', [App\Http\Controllers\Admin\FeedbackController::class, 'destroy'])->name('feedback.destroy');

        // Data Retention
        Route::get('/retention', [RetentionController::class, 'index'])->name('retention.index');
        Route::post('/retention/prune', [RetentionController::class, 'prune'])->name('retention.prune');

        // System Health
        Route::get('/system-health', [SystemHealthController::class, 'index'])->name('system-health.index');
        Route::post('/system-health/jobs/{id}/retry', [SystemHealthController::class, 'retryJob'])->name('system-health.retry-job');
        Route::delete('/system-health/jobs/{id}', [SystemHealthController::class, 'deleteJob'])->name('system-health.delete-job');
        Route::post('/system-health/jobs/flush', [SystemHealthController::class, 'flushJobs'])->name('system-health.flush-jobs');

        // Changelog
        Route::get('/changelog', [App\Http\Controllers\Admin\ChangelogController::class, 'index'])->name('changelog.index');
        Route::post('/changelog', [App\Http\Controllers\Admin\ChangelogController::class, 'store'])->name('changelog.store');
        Route::put('/changelog/{changelogEntry}', [App\Http\Controllers\Admin\ChangelogController::class, 'update'])->name('changelog.update');
        Route::delete('/changelog/{changelogEntry}', [App\Http\Controllers\Admin\ChangelogController::class, 'destroy'])->name('changelog.destroy');

        // Status Page Incidents
        Route::get('/status', [StatusIncidentController::class, 'index'])->name('status.index');
        Route::post('/status', [StatusIncidentController::class, 'store'])->name('status.store');
        Route::put('/status/{status}', [StatusIncidentController::class, 'update'])->name('status.update');
        Route::delete('/status/{status}', [StatusIncidentController::class, 'destroy'])->name('status.destroy');

        // Scheduled Tasks
        Route::get('/scheduled-tasks', [ScheduledTaskController::class, 'index'])->name('scheduled-tasks.index');

        // SEO Metadata
        Route::get('/seo', [SeoMetadataController::class, 'index'])->name('seo.index');
        Route::post('/seo', [SeoMetadataController::class, 'store'])->name('seo.store');
        Route::put('/seo/{seoMetadata}', [SeoMetadataController::class, 'update'])->name('seo.update');
        Route::delete('/seo/{seoMetadata}', [SeoMetadataController::class, 'destroy'])->name('seo.destroy');

        // Maintenance Mode
        Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');
        Route::post('/maintenance/toggle', [MaintenanceController::class, 'toggle'])->name('maintenance.toggle');

        // User Analytics
        Route::get('/user-analytics', [UserAnalyticsController::class, 'index'])->name('user-analytics.index');

        // Cohort Retention Analysis
        Route::get('/cohort-analysis', [CohortAnalysisController::class, 'index'])->name('cohort-analysis.index');

        // Revenue Analytics
        Route::get('/revenue-analytics', [RevenueAnalyticsController::class, 'index'])->name('revenue-analytics.index');
        Route::get('/revenue-analytics/export', [RevenueAnalyticsController::class, 'export'])->name('revenue-analytics.export');

        // Notification Analytics
        Route::get('/notification-analytics', [NotificationAnalyticsController::class, 'index'])->name('notification-analytics.index');

        // Workspace Activity Heatmap
        Route::get('/workspace-activity-heatmap', WorkspaceActivityHeatmapController::class)->name('workspace-activity-heatmap.index');

        // Onboarding Insights
        Route::get('/onboarding-insights', [OnboardingInsightsController::class, 'index'])->name('onboarding-insights.index');

        // Permission Presets
        Route::get('/permission-presets', [PermissionPresetController::class, 'index'])->name('permission-presets.index');
        Route::post('/permission-presets', [PermissionPresetController::class, 'store'])->name('permission-presets.store');
        Route::put('/permission-presets/{permissionPreset}', [PermissionPresetController::class, 'update'])->name('permission-presets.update');
        Route::delete('/permission-presets/{permissionPreset}', [PermissionPresetController::class, 'destroy'])->name('permission-presets.destroy');

        // System Notifications
        Route::post('/system-notifications/telegram/challenge', [AdminTelegramAlertsController::class, 'challenge'])->middleware('throttle:3,1')->name('system-notifications.telegram.challenge');
        Route::post('/system-notifications/telegram/confirm', [AdminTelegramAlertsController::class, 'confirm'])->middleware('throttle:5,1')->name('system-notifications.telegram.confirm');
        Route::delete('/system-notifications/telegram', [AdminTelegramAlertsController::class, 'disable'])->name('system-notifications.telegram.disable');
        Route::post('/system-notifications/telegram/test', [AdminTelegramAlertsController::class, 'test'])->middleware('throttle:3,1')->name('system-notifications.telegram.test');
        Route::get('/system-notifications', [AdminNotificationController::class, 'index'])->name('system-notifications.index');
        Route::patch('/system-notifications/{adminNotification}/read', [AdminNotificationController::class, 'markAsRead'])->name('system-notifications.read');
        Route::patch('/system-notifications/read-all', [AdminNotificationController::class, 'markAllAsRead'])->name('system-notifications.read-all');
        Route::delete('/system-notifications/{adminNotification}', [AdminNotificationController::class, 'destroy'])->name('system-notifications.destroy');

        // Localization Management
        Route::get('/translations', [TranslationController::class, 'index'])->name('translations.index');
        Route::post('/translations', [TranslationController::class, 'store'])->name('translations.store');
        Route::get('/translations/{locale}', [TranslationController::class, 'show'])->name('translations.show');
        Route::put('/translations/{locale}', [TranslationController::class, 'update'])->name('translations.update');

        // Support Tickets
        Route::controller(TicketController::class)->group(function () {
            Route::get('/tickets', 'index')->name('tickets.index');
            Route::get('/tickets/{ticket}', 'show')->name('tickets.show');
            Route::patch('/tickets/{ticket}', 'update')->name('tickets.update');
            Route::post('/tickets/{ticket}/replies', 'storeReply')->name('tickets.reply.store');
        });

        // Reference Data
        Route::controller(AdminLocationController::class)->name('admin.locations.')->group(function () {
            Route::get('/reference-data/locations', 'index')->name('index');
            Route::post('/reference-data/locations', 'store')->name('store');
            Route::put('/reference-data/locations/{location}', 'update')->name('update');
            Route::delete('/reference-data/locations/{location}', 'destroy')->name('destroy');
            Route::patch('/reference-data/locations/{location}/toggle', 'toggle')->name('toggle');
        });
        Route::controller(AdminCargoTypeController::class)->name('admin.cargo-types.')->group(function () {
            Route::get('/reference-data/cargo-types', 'index')->name('index');
            Route::post('/reference-data/cargo-types', 'store')->name('store');
            Route::put('/reference-data/cargo-types/{cargoType}', 'update')->name('update');
            Route::delete('/reference-data/cargo-types/{cargoType}', 'destroy')->name('destroy');
            Route::patch('/reference-data/cargo-types/{cargoType}/toggle', 'toggle')->name('toggle');
        });
        Route::controller(AdminTruckTypeController::class)->name('admin.truck-types.')->group(function () {
            Route::get('/reference-data/truck-types', 'index')->name('index');
            Route::post('/reference-data/truck-types', 'store')->name('store');
            Route::put('/reference-data/truck-types/{truckType}', 'update')->name('update');
            Route::delete('/reference-data/truck-types/{truckType}', 'destroy')->name('destroy');
            Route::patch('/reference-data/truck-types/{truckType}/toggle', 'toggle')->name('toggle');
        });

        // Public Profiles (admin)
        //
        // One list covers consignors, carriers, and people who do both. The old
        // transporter URLs forward here so bookmarks keep working.
        //
        // The document redirects come first: `/profiles/documents/...` and
        // `/profiles/{profile}` would otherwise both match "documents".
        Route::get('/transporters/documents/{document}/download', fn (string $document) => redirect("/admin/profiles/documents/{$document}/download"));
        Route::get('/transporters/{profile}', fn (string $profile) => redirect("/admin/profiles/{$profile}"));
        Route::redirect('/transporters', '/admin/profiles?type=transporter');

        Route::controller(AdminProfileController::class)->name('profiles.')->group(function () {
            Route::get('/profiles', 'index')->name('index');
            Route::patch('/profiles/documents/{document}/review', 'reviewDocument')->name('documents.review');
            Route::get('/profiles/documents/{document}/download', 'downloadDocument')->name('documents.download');
            Route::get('/profiles/{profile}', 'show')->name('show');
            Route::patch('/profiles/{profile}/listing', 'updateListing')->name('listing');
            Route::patch('/profiles/{profile}/verification', 'updateVerification')->name('verification');
        });

        // Freight Moderation (admin)
        Route::controller(AdminFreightController::class)->name('admin.freight.')->group(function () {
            Route::get('/freight', 'index')->name('index');
            Route::get('/freight/{ulid}', 'show')->name('show');
            Route::post('/freight/{ulid}/moderate', 'moderate')->name('moderate');
        });

        // Marketplace Plans & Payments (admin)
        Route::controller(MarketplacePaymentInstructionsController::class)
            ->prefix('/marketplace-payment-instructions')
            ->name('marketplace-payment-instructions.')
            ->group(function () {
                Route::get('/', 'edit')->name('edit');
                Route::post('/', 'update')->name('update');
            });

        Route::get('/marketplace-reveals', [MarketplaceRevealAnalyticsController::class, 'index'])->name('marketplace-reveals.index');
        Route::get('/marketplace-revenue', [MarketplaceRevealAnalyticsController::class, 'revenue'])->name('marketplace-revenue.index');

        // Manual payment queue. Confirm and reject both reach
        // MarketplaceFulfillmentService::fulfill(), the same path Chapa uses.
        Route::controller(MarketplaceManualPaymentController::class)->name('marketplace.manual.')->group(function () {
            Route::get('/marketplace-manual-payments', 'index')->name('index');
            Route::post('/marketplace-manual-payments/{transaction}/confirm', 'confirm')->name('confirm');
            Route::post('/marketplace-manual-payments/{transaction}/reject', 'reject')->name('reject');
            Route::post('/marketplace-manual-payments/{transaction}/reopen', 'reopen')->name('reopen');
            Route::get('/marketplace-manual-payments/{transaction}/proof', 'proof')->name('proof');
        });
        Route::get('/marketplace-plans', [MarketplacePlanController::class, 'index'])->name('marketplace-plans.index');
        Route::post('/marketplace-plans', [MarketplacePlanController::class, 'store'])->name('marketplace-plans.store');
        Route::put('/marketplace-plans/{marketplacePlan}', [MarketplacePlanController::class, 'update'])->name('marketplace-plans.update');
        Route::patch('/marketplace-plans/{marketplacePlan}/toggle', [MarketplacePlanController::class, 'toggle'])->name('marketplace-plans.toggle');
        Route::delete('/marketplace-plans/{marketplacePlan}', [MarketplacePlanController::class, 'destroy'])->name('marketplace-plans.destroy');
        Route::post('/marketplace-plans/{id}/restore', [MarketplacePlanController::class, 'restore'])->name('marketplace-plans.restore');

        // Free plan limits (admin-editable settings)
        Route::put('/marketplace-settings', [MarketplaceSettingController::class, 'update'])->name('marketplace-settings.update');

        // Credentials are write-only and available to superadmins only.
        Route::get('/chapa-settings', [ChapaPaymentSettingsController::class, 'index'])->name('chapa-settings.index');
        Route::put('/chapa-settings', [ChapaPaymentSettingsController::class, 'update'])->name('chapa-settings.update');
        Route::get('/marketplace-payments', [MarketplacePaymentController::class, 'index'])->name('marketplace-payments.index');
        Route::post('/marketplace-payments/{transaction}/reconcile', [MarketplacePaymentController::class, 'reconcile'])->name('marketplace-payments.reconcile');
        Route::post('/marketplace-payments/{transaction}/reviews', [MarketplacePaymentReviewController::class, 'store'])->name('marketplace-payments.reviews.store');
        Route::patch('/marketplace-payment-reviews/{review}', [MarketplacePaymentReviewController::class, 'update'])->name('marketplace-payment-reviews.update');
    });
});
