<?php

namespace App\Http\Controllers\Freight;

use App\Enums\FreightPostStatus;
use App\Enums\TicketPriority;
use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\FreightPost;
use App\Services\AdminNotificationService;
use App\Services\MarketplaceEntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FreightReportController extends Controller
{
    private const REASONS = [
        'suspected_fraud' => 'Suspected fraud',
        'misleading_listing' => 'Misleading listing',
        'unsafe_cargo' => 'Unsafe or prohibited cargo',
        'harassment' => 'Harassment or abuse',
        'other' => 'Other safety concern',
    ];

    public function store(Request $request, string $ulid): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(self::REASONS))],
            'details' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($user, $ulid, $data): void {
            $post = FreightPost::where('ulid', $ulid)->lockForUpdate()->firstOrFail();

            abort_if($post->isHidden() || $post->status !== FreightPostStatus::Active->value || $post->isPastPickupWindow(), 404);
            abort_if((int) $post->user_id === (int) $user->id, 403);
            Gate::authorize('view', $post);

            abort_unless($user->is_superadmin || app(MarketplaceEntitlementService::class)->canBrowseFreight($user->currentWorkspace), 403);

            // The ticket is private to the reporter and platform admins. Keep
            // the listing reference even if the reported listing is removed.
            $ticket = $user->tickets()->firstOrCreate(
                ['freight_report_ulid' => $post->ulid],
                [
                    'workspace_id' => $user->current_workspace_id,
                    'subject' => 'Freight safety report: '.$post->ulid,
                    'priority' => TicketPriority::High,
                    'freight_report_reason' => $data['reason'],
                ],
            );

            if (! $ticket->wasRecentlyCreated) {
                return;
            }

            $ticket->replies()->create([
                'user_id' => $user->id,
                'content' => self::REASONS[$data['reason']]."\n\n".$data['details'],
            ]);

            app(AdminNotificationService::class)->create(
                AdminNotification::TYPE_FREIGHT_SAFETY_REPORT,
                AdminNotification::SEVERITY_WARNING,
                'Freight safety report received',
                'A private listing report requires review.',
                ['ticket_id' => $ticket->id],
            );
        });

        return back()->with('success', 'Your report is recorded. Follow up in your support tickets.');
    }
}
