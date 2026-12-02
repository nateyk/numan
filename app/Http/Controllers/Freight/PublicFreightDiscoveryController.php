<?php

namespace App\Http\Controllers\Freight;

use App\Http\Controllers\Controller;
use App\Http\Resources\FreightDiscoveryResource;
use App\Http\Resources\FreightPostResource;
use App\Http\Resources\PostOwnerSummary;
use App\Models\FreightInterest;
use App\Models\FreightPost;
use App\Models\FreightPostRoute;
use App\Models\Location;
use App\Services\ContactRevealService;
use App\Services\MarketplaceEntitlementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PublicFreightDiscoveryController extends Controller
{
    /**
     * Sort ids the query honors and the results header may announce.
     */
    private const SORT_OPTIONS = ['latest', 'distance_asc', 'distance_desc', 'pickup_asc'];

    public function __construct(
        protected ContactRevealService $reveals,
    ) {}

    public function index(Request $request): Response
    {
        // No search, count, page links, or freight JSON reaches a viewer whose
        // paid access has expired. Anonymous visitors are rejected at the route.
        if (! app(MarketplaceEntitlementService::class)->canBrowseFreight($request->user()?->currentWorkspace)) {
            return Inertia::render('discover/subscription-required');
        }

        // Bound public free-text search so a pasted paragraph cannot produce
        // arbitrarily many relationship checks on the discovery board.
        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 120) : '';
        $cargo = $request->query('cargo');
        $sort = $request->query('sort', 'latest');

        // Echo only a sort that was actually applied. The results header
        // prints filters.sort as "Sorted by …", so an unrecognized value
        // must land on the default instead of being announced as if it ran.
        if (! is_string($sort) || ! in_array($sort, self::SORT_OPTIONS, true)) {
            $sort = 'latest';
        }

        $query = FreightPost::query()
            ->select([
                'id', 'ulid', 'user_id', 'status', 'item_name',
                'actual_weight', 'weight_unit', 'tariff_amount', 'tariff_currency',
                'truck_count', 'pickup_date', 'pickup_time', 'pickup_date_flexibility_days',
                'published_at', 'created_at',
                'origin_location_id', 'destination_location_id', 'cargo_type_id',
                'required_truck_type_id',
            ])
            ->with([
                'originLocation:id,name,region_name',
                'destinationLocation:id,name,region_name',
                'cargoType:id,name',
                'truckType:id,name',
                'routeSnapshot:id,freight_post_id,distance_meters,duration_seconds',
            ])
            ->active()
            ->withinPickupWindow()
            ->visible()
            ->when($request->query('origin'), function ($q, $origin) {
                $this->whereLocationId($q, 'origin_location_id', $origin);
            })
            ->when($request->query('destination'), function ($q, $destination) {
                $this->whereLocationId($q, 'destination_location_id', $destination);
            })
            ->when($request->query('cargo_type'), function ($q, $cargoType) {
                $q->where('cargo_type_id', $cargoType);
            })
            ->when($cargo, function ($q, $cargo) {
                if ($cargo !== 'all') {
                    $q->whereHas('cargoType', fn ($cq) => $cq->where('name', $cargo));
                }
            })
            ->when($request->query('truck_type'), function ($q, $truckType) {
                $q->where('required_truck_type_id', $truckType);
            })
            ->when($request->query('pickup_from'), function ($q, $from) {
                $q->where('pickup_date', '>=', $from);
            })
            ->when($request->query('pickup_to'), function ($q, $to) {
                $q->where('pickup_date', '<=', $to);
            })
            ->when($search !== '', function (Builder $q) use ($search) {
                // Each term can match cargo or either end of the route. Terms
                // are ANDed, so "Semera Shashemene" finds that lane even
                // though the two city names are in different location rows.
                // Parentheses keep active() and visible() scopes in force.
                $terms = array_slice(
                    preg_split('/\\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [],
                    0,
                    8,
                );

                foreach ($terms as $term) {
                    $q->where(function (Builder $match) use ($term): void {
                        $like = "%{$term}%";

                        $match->where('cargo_description', 'like', $like)
                            ->orWhere('item_name', 'like', $like)
                            ->orWhere('ulid', 'like', $like)
                            ->orWhereHas('cargoType', fn (Builder $related) => $related->where('name', 'like', $like))
                            ->orWhereHas('truckType', fn (Builder $related) => $related->where('name', 'like', $like))
                            ->orWhereHas('originLocation', function (Builder $location) use ($like): void {
                                $location->where('name', 'like', $like)
                                    ->orWhere('region_name', 'like', $like)
                                    ->orWhere('wereda', 'like', $like)
                                    ->orWhere('zone', 'like', $like);
                            })
                            ->orWhereHas('destinationLocation', function (Builder $location) use ($like): void {
                                $location->where('name', 'like', $like)
                                    ->orWhere('region_name', 'like', $like)
                                    ->orWhere('wereda', 'like', $like)
                                    ->orWhere('zone', 'like', $like);
                            });
                    });
                }
            });

        // Apply sorting. The distance options order by the real route
        // snapshot: the menu promises kilometres, so the query must deliver
        // them — both used to fall through to the default pickup-date order.
        match ($sort) {
            'distance_asc' => $this->orderByDistance($query, 'asc'),
            'distance_desc' => $this->orderByDistance($query, 'desc'),
            'pickup_asc' => $query->orderBy('pickup_date', 'asc')->orderBy('created_at', 'asc'),
            default => $query->orderByDesc('published_at')->orderByDesc('created_at'),
        };

        // A unique tie-breaker prevents identical timestamps or distances
        // from moving rows between pages.
        $posts = $query->orderByDesc('freight_posts.id')->paginate(12)->withQueryString();

        // For current user, map freight_post_id => interest {id, status} to show on cards
        $userInterestMap = [];
        $user = $request->user();
        if ($user) {
            $ids = $posts->getCollection()->pluck('id')->toArray();
            if (! empty($ids)) {
                $userInterests = FreightInterest::where('user_id', $user->id)
                    ->whereIn('freight_post_id', $ids)
                    ->get(['id', 'freight_post_id', 'status']);
                foreach ($userInterests as $interest) {
                    $userInterestMap[$interest->freight_post_id] = ['id' => $interest->id, 'status' => $interest->status];
                }
            }
        }

        $marketplaceEntitlement = null;
        if ($user && $user->currentWorkspace) {
            $service = app(MarketplaceEntitlementService::class);
            $marketplaceEntitlement = [
                'can_post' => $service->canCreateFreightPost($user->currentWorkspace),
                'can_interest' => $service->canExpressInterest($user->currentWorkspace),
                'remaining_posts' => $service->remainingActivePosts($user->currentWorkspace),
                'plan' => $service->getPlanForWorkspace($user->currentWorkspace),
            ];
        }

        return Inertia::render('discover/index', [
            // Explicit columns only. The raw post includes the owner's User
            // model, whose email is not hidden by User::$hidden.
            //
            // Shape matters: the discover page reads freight.data /
            // freight.links / freight.total. A flat list falls through the
            // page's guard into an empty default and renders an empty
            // marketplace with live posts sitting in the database.
            'freight' => [
                'data' => FreightDiscoveryResource::collection($posts->getCollection())->resolve($request),
                'links' => $posts->linkCollection()->toArray(),
                'total' => $posts->total(),
                'from' => $posts->firstItem(),
                'to' => $posts->lastItem(),
            ],
            'total' => $posts->total(),
            'links' => $posts->links(),
            'filters' => [
                'search' => $search,
                'origin' => $request->query('origin'),
                'destination' => $request->query('destination'),
                'origin_name' => $this->locationName($request->query('origin')),
                'destination_name' => $this->locationName($request->query('destination')),
                'cargo' => $cargo,
                'sort' => $sort,
                'cargo_type' => $request->query('cargo_type'),
                'truck_type' => $request->query('truck_type'),
                'pickup_from' => $request->query('pickup_from'),
                'pickup_to' => $request->query('pickup_to'),
            ],
            'userInterestMap' => (object) $userInterestMap,
            'marketplaceEntitlement' => $marketplaceEntitlement,
        ]);
    }

    public function show(Request $request, string $ulid): Response
    {
        // A post hidden because a paid plan lapsed 404s for everyone except the
        // owner and a superadmin. Existing interests and connections still
        // resolve, so only the public listing disappears.
        $post = FreightPost::where('ulid', $ulid)->firstOrFail();

        if ($post->isHidden() && ! $this->mayManageHidden($request, $post)) {
            abort(404);
        }

        $post->load(['user.profile', 'originLocation', 'destinationLocation', 'cargoType', 'truckType', 'routeSnapshot']);

        Gate::authorize('view', $post);

        // A lapsed member can still manage their own posts. Every other
        // listing detail must follow the same access rule as discovery.
        if (! $this->mayManageHidden($request, $post)
            && ! app(MarketplaceEntitlementService::class)->canBrowseFreight($request->user()?->currentWorkspace)) {
            abort(403);
        }

        // Interest state is only collected when the loop is enabled. The board
        // reveal below is independent of it.
        $user = $request->user();
        $interestsEnabled = (bool) config('marketplace.interests_enabled');
        $hasInterest = false;
        $interestStatus = null;
        $interestId = null;
        $interestsCount = 0;

        if ($user && $interestsEnabled) {
            $interest = FreightInterest::where('freight_post_id', $post->id)->where('user_id', $user->id)->first();
            if ($interest) {
                $hasInterest = true;
                $interestStatus = $interest->status;
                // The id, not just the fact. The page needs it for the
                // flag-on withdraw and re-express actions.
                $interestId = (int) $interest->id;
            }

            if ($user->id === $post->user_id) {
                $interestsCount = FreightInterest::where('freight_post_id', $post->id)->count();
            }
        }

        // Whether this viewer may reveal the consignor's contact from this page,
        // and what is already revealed.
        //
        // The listing itself is the context: a signed-in non-owner may reveal
        // without expressing interest. canReveal() still returns true when the
        // viewer and the counterparty are the same person, so it is forced false
        // for the owner — the owner gets an Edit action instead.
        $canReveal = false;
        $revealedContacts = null;
        $revealBlock = null;

        if ($user && $user->id !== $post->user_id && $post->user) {
            $canReveal = $this->reveals->canReveal($user, $post->user, $post);

            // Read-only. Contact and usage are not changed by loading a page.
            $revealedContacts = $canReveal
                ? $this->reveals->contactIfAlreadyRevealed($user, $post->user, $post)
                : null;

            // Show the upgrade state before offering an action which the
            // server would reject. An already-unlocked contact stays available.
            $revealBlock = $canReveal
                ? $this->reveals->revealBlockFor($user, $post->user)
                : null;
        }

        if (! $interestsEnabled) {
            $interestsCount = null;
        }

        $marketplaceEntitlement = null;
        if ($user && $user->currentWorkspace) {
            $service = app(MarketplaceEntitlementService::class);
            $marketplaceEntitlement = [
                'can_post' => $service->canCreateFreightPost($user->currentWorkspace),
                'can_interest' => $service->canExpressInterest($user->currentWorkspace),
                'plan' => $service->getPlanForWorkspace($user->currentWorkspace),
            ];
        }

        // Identity is released only to the owner and to a viewer who has
        // already paid a reveal for this consignor. Guests and strangers get
        // the load, never the person. The revealed contact block carries the
        // name too, so a viewer sees it as part of what they unlocked.
        $postPayload = (new FreightPostResource($post))->resolve();
        $isOwner = $user !== null && (int) $user->id === (int) $post->user_id;

        if ($post->user && ($isOwner || $revealedContacts !== null)) {
            $postPayload['owner'] = PostOwnerSummary::flat($post->user);
        }

        return Inertia::render('freight/show', [
            // Explicit columns only: the owner's email must not reach the page.
            // The public resource carries no owner identity at all; it is added
            // above only when this viewer is allowed to see it.
            'post' => $postPayload,
            'hasInterest' => $hasInterest,
            'interestStatus' => $interestStatus,
            'interestId' => $interestId,
            // Contact stays out of the payload until it has actually been
            // revealed. The page renders a button instead, and the button is what
            // goes through the metered, ledgered endpoint.
            'canReveal' => $canReveal,
            'revealedContacts' => $revealedContacts,
            'revealBlock' => $revealBlock,
            'interestsCount' => $interestsCount,
            'marketplaceEntitlement' => $marketplaceEntitlement,
            // Lets the owner page render the "hidden, subscribe to restore"
            // badge and the link back to billing.
            'isHiddenListing' => $post->isHidden(),
            'canRestoreListing' => $this->mayManageHidden($request, $post),
        ]);
    }

    /**
     * Owners and superadmins keep full control of a hidden listing.
     */
    private function mayManageHidden(Request $request, FreightPost $post): bool
    {
        $user = $request->user();

        if (! $user) {
            return false;
        }

        return (bool) $user->is_superadmin || $user->id === $post->user_id;
    }

    /**
     * Order by the snapshot's distance, with posts the resolver never routed
     * last in both directions.
     *
     * The correlated subquery keeps this a single query (no join to clash with
     * the eager loads), and "(…) is null" sorts 0 — a real distance — before
     * 1 — no snapshot — on MySQL, Postgres, and SQLite alike.
     *
     * @param  Builder<FreightPost>  $query
     */
    private function orderByDistance(Builder $query, string $direction): void
    {
        $distance = FreightPostRoute::query()
            ->select('distance_meters')
            ->whereColumn('freight_post_routes.freight_post_id', 'freight_posts.id')
            ->toSql();

        $query->orderByRaw("({$distance}) is null asc")
            ->orderByRaw("({$distance}) {$direction}")
            ->orderByDesc('freight_posts.created_at');
    }

    /**
     * Filter by a location id, treating anything non-numeric as matching nothing.
     *
     * A non-numeric value is an OpenStreetMap id, which has no locations row.
     * Passing it straight to where() coerces it to 0 on MySQL -- silently
     * matching rows with a 0 foreign key -- and raises a type error on Postgres.
     * Matching nothing is the honest answer, and the search box asks for local
     * rows only so this should not be reachable in the first place.
     *
     * @param  Builder<FreightPost>  $query
     */
    private function whereLocationId(Builder $query, string $column, mixed $value): void
    {
        if (is_numeric($value)) {
            $query->where($column, $value);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /**
     * Display name for an active location filter, so filter chips and inputs
     * can show "Djibouti" instead of a raw id. Non-numeric (OpenStreetMap)
     * values have no directory row and resolve to null; the frontend names
     * that case separately.
     */
    private function locationName(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        $location = Location::query()->find($value);

        if (! $location) {
            return null;
        }

        return trim($location->name.', '.$location->region_name, ', ');
    }
}
