import {
    formatDistance,
    formatDuration,
} from '@/components/freight/format-route';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    formatFreightDate,
    freightLifecycleLabel,
    freightPostingAge,
    freightPublicationLabel,
} from '@/lib/freight-dates';
import { freightRoute } from '@/lib/freight-route';
import { Link } from '@inertiajs/react';

export interface Freight {
    id: number;
    ulid: string;
    status: string;
    item_name?: string | null;
    actual_weight?: string | null;
    weight_unit?: string | null;
    tariff_amount?: string | null;
    tariff_currency?: string | null;
    pickup_date: string | null;
    expires_on?: string | null;
    created_at?: string | null;
    published_at?: string | null;
    pickup_time?: string | null;
    truck_count?: number | null;
    /**
     * FreightDiscoveryResource sends origin / destination / cargo_type /
     * truck_type. A bare Eloquent model serialises the same relations as
     * origin_location / destination_location instead, so both are declared
     * and read through freightRoute() rather than picked apart here.
     */
    origin?: { id: number; name: string; region_name: string };
    destination?: { id: number; name: string; region_name: string };
    origin_location?: { id: number; name: string; region_name: string };
    destination_location?: { id: number; name: string; region_name: string };
    cargo_type?: { name: string };
    truck_type?: { name: string };
    routeSnapshot?: {
        distance_meters: number;
        duration_seconds: number;
    } | null;
    route_snapshot?: {
        distance_meters: number;
        duration_seconds: number;
    } | null;
    /**
     * The only owner-related fact a browse card receives. The identity itself
     * is never sent here; the detail page unlocks it for the owner or after a
     * reveal.
     */
    is_own_post: boolean;
}

interface Props {
    post: Freight;
    interest?: { id: number; status: string };
    interestsEnabled: boolean;
    onExpressInterest: () => void;
    onWithdrawInterest: (id: number) => void;
}

function Fact({ label, value }: { label: string; value: string }) {
    return (
        <div className="grid min-w-0 grid-cols-[4.5rem_minmax(0,1fr)] items-baseline gap-x-2 py-1">
            <dt className="text-xs leading-5 text-muted-foreground">{label}</dt>
            <dd className="min-w-0 text-sm leading-5 font-medium break-words">
                {value}
            </dd>
        </div>
    );
}

export default function FreightDiscoveryCard({
    post,
    interest,
    interestsEnabled,
    onExpressInterest,
    onWithdrawInterest,
}: Props) {
    const { origin, destination, cargoType, truckType } = freightRoute(post);
    const titleId = `freight-${post.ulid}-title`;
    const originName = origin?.name ?? '—';
    const destinationName = destination?.name ?? '—';
    const route = `${originName} → ${destinationName}`;
    const snapshot = post.route_snapshot ?? post.routeSnapshot;
    const estimate = [
        snapshot?.distance_meters != null
            ? formatDistance(snapshot.distance_meters)
            : '',
        snapshot?.duration_seconds != null
            ? formatDuration(snapshot.duration_seconds)
            : '',
    ]
        .filter(Boolean)
        .join(' · ');
    const cargo =
        post.item_name?.trim() || cargoType?.name || 'Cargo not specified';
    const weight = post.actual_weight
        ? `${post.actual_weight} ${post.weight_unit ?? 'ton'}`
        : '—';
    const tariff = post.tariff_amount
        ? `${post.tariff_currency ?? 'ETB'} ${Number(post.tariff_amount).toLocaleString('en-US', { maximumFractionDigits: 2 })}`
        : '—';
    const truck = truckType?.name ?? 'Any';
    const trucks = post.truck_count ? `${truck} × ${post.truck_count}` : truck;
    const pickupTime = post.pickup_time?.slice(0, 5);
    const pickup = formatFreightDate(post.pickup_date);
    const pickupLabel = pickupTime ? `${pickup} · ${pickupTime}` : pickup;
    const terminalInterest =
        interest?.status === 'rejected' || interest?.status === 'withdrawn';
    const status =
        interest?.status ?? (post.is_own_post ? 'Your Post' : 'Active');
    const age = freightPostingAge(post);

    return (
        <Card
            role="listitem"
            aria-labelledby={titleId}
            className="min-w-0 gap-0 border py-0 shadow-none"
            data-test="freight-discovery-card"
        >
            <div className="flex flex-1 flex-col gap-2 p-3 sm:p-4">
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0 flex-1">
                        <h3
                            id={titleId}
                            className="text-sm leading-5 font-semibold break-words"
                        >
                            {route}
                        </h3>
                        {estimate && (
                            <p className="text-xs leading-5 text-muted-foreground">
                                {estimate}
                            </p>
                        )}
                    </div>
                    <div className="flex shrink-0 flex-wrap justify-end gap-1">
                        {age?.isNew && (
                            <Badge className="rounded-md">New</Badge>
                        )}
                        <Badge
                            variant={
                                terminalInterest ? 'destructive' : 'outline'
                            }
                            className="rounded-md font-medium capitalize"
                            aria-label={`Status: ${status}`}
                        >
                            {status}
                        </Badge>
                    </div>
                </div>

                <dl
                    aria-label="Freight summary"
                    className="divide-y divide-border/50 border-t border-border/70"
                >
                    <Fact label="Cargo" value={cargo} />
                    <Fact label="Weight" value={weight} />
                    <Fact label="Truck" value={trucks} />
                    <Fact label="Tariff" value={tariff} />
                    <Fact label="Pickup" value={pickupLabel} />
                </dl>

                {(age || post.expires_on) && (
                    <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1 text-xs leading-5 text-muted-foreground">
                        {age?.isOlder ? (
                            <span className="rounded bg-amber-50 px-1.5 font-medium text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                                {post.published_at ? 'Posted' : 'Created'}{' '}
                                {age.days} days ago
                            </span>
                        ) : age ? (
                            <span>{freightPublicationLabel(post)}</span>
                        ) : null}
                        {post.expires_on && (
                            <span>{freightLifecycleLabel(post)}</span>
                        )}
                    </div>
                )}
            </div>
            <div className="flex flex-wrap gap-2 border-t border-border/70 p-2 sm:px-4">
                <Button asChild className="min-h-11 flex-1 text-sm">
                    <Link
                        href={`/freight/${post.ulid}`}
                        aria-label={`View details for ${origin?.name ?? 'freight'} to ${destination?.name ?? ''}`}
                    >
                        View Details
                    </Link>
                </Button>
                {post.is_own_post ? null : interest ? (
                    <Button
                        variant="outline"
                        className="min-h-11 flex-1 text-sm capitalize"
                        onClick={() => onWithdrawInterest(interest.id)}
                        disabled={terminalInterest}
                        aria-label={
                            terminalInterest
                                ? `Interest ${interest.status}`
                                : 'Withdraw interest'
                        }
                    >
                        {terminalInterest ? interest.status : 'Leave'}
                    </Button>
                ) : interestsEnabled ? (
                    <Button
                        variant="secondary"
                        className="min-h-11 flex-1 text-sm"
                        onClick={onExpressInterest}
                        aria-label={`Express interest in ${origin?.name ?? 'freight'} to ${destination?.name ?? ''}`}
                    >
                        Express Interest
                    </Button>
                ) : null}
            </div>
        </Card>
    );
}
