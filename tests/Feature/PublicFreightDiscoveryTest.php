<?php

use App\Enums\FreightPostStatus;
use App\Models\CargoType;
use App\Models\FreightPost;
use App\Models\FreightPostRoute;
use App\Models\Location;
use App\Models\TruckType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('only lists active freight for signed-in members', function () {
    FreightPost::factory()->create(['status' => FreightPostStatus::Active->value]);
    FreightPost::factory()->create(['status' => FreightPostStatus::Draft->value]);

    $this->get('/freight')->assertOk()->assertInertia(fn ($page) => $page->component('discover/index')->where('freight.data', fn ($d) => count($d) === 1));
});

it('sends the paginated shape the discover page renders', function () {
    FreightPost::factory()->create(['status' => FreightPostStatus::Active->value]);

    // The discover page reads freight.data / freight.links / freight.total.
    // A flat list here renders as an empty marketplace even with live posts
    // in the database, which is exactly what this guards.
    $this->get('/freight')->assertOk()->assertInertia(fn ($page) => $page
        ->where('freight.data', fn ($d) => count($d) === 1)
        ->where('freight.total', 1)
        ->has('freight.links')
    );
});

it('filters by origin and cargo type', function () {
    $loc1 = Location::factory()->create();
    $loc2 = Location::factory()->create();
    $cargo1 = CargoType::factory()->create();
    $cargo2 = CargoType::factory()->create();

    FreightPost::factory()->create(['status' => FreightPostStatus::Active->value, 'origin_location_id' => $loc1->id, 'cargo_type_id' => $cargo1->id]);
    FreightPost::factory()->create(['status' => FreightPostStatus::Active->value, 'origin_location_id' => $loc2->id, 'cargo_type_id' => $cargo2->id]);

    $this->get('/freight?origin='.$loc1->id)->assertOk()->assertInertia(fn ($page) => $page->where('freight.data', fn ($d) => count($d) === 1));
    $this->get('/freight?cargo_type='.$cargo1->id)->assertOk()->assertInertia(fn ($page) => $page->where('freight.data', fn ($d) => count($d) === 1));
});

it('is accessible via discover route as well', function () {
    FreightPost::factory()->create(['status' => FreightPostStatus::Active->value]);
    $this->get('/discover')->assertOk()->assertInertia(fn ($page) => $page->component('discover/index'));
});

/**
 * The two distance sort options used to map to the same arm as the default
 * sort — the menu promised "Distance: Near to Far" and quietly delivered
 * "Latest". Pickup dates below are set so the old ordering lands on a known
 * sequence that is not the distance ordering.
 */
it('sorts near to far by real distance, with unrouted posts last', function () {
    $far = FreightPost::factory()->create(['status' => FreightPostStatus::Active->value, 'pickup_date' => now()->addDays(1)->toDateString()]);
    $mid = FreightPost::factory()->create(['status' => FreightPostStatus::Active->value, 'pickup_date' => now()->addDays(5)->toDateString()]);
    $near = FreightPost::factory()->create(['status' => FreightPostStatus::Active->value, 'pickup_date' => now()->addDays(10)->toDateString()]);
    $unrouted = FreightPost::factory()->create(['status' => FreightPostStatus::Active->value, 'pickup_date' => now()->addDays(15)->toDateString()]);

    FreightPostRoute::create(['freight_post_id' => $far->id, 'distance_meters' => 500000, 'duration_seconds' => 6000]);
    FreightPostRoute::create(['freight_post_id' => $mid->id, 'distance_meters' => 300000, 'duration_seconds' => 4000]);
    FreightPostRoute::create(['freight_post_id' => $near->id, 'distance_meters' => 100000, 'duration_seconds' => 1500]);
    // $unrouted was never routed: no snapshot row at all.

    $props = null;
    $this->get('/freight?sort=distance_asc')->assertOk()->assertInertia(function ($page) use (&$props) {
        $page->component('discover/index');
        $props = $page->toArray()['props'];
    });

    expect(collect($props['freight']['data'])->pluck('ulid')->all())
        ->toBe([$near->ulid, $mid->ulid, $far->ulid, $unrouted->ulid]);
});

it('sorts far to near by real distance, with unrouted posts last', function () {
    $far = FreightPost::factory()->create(['status' => FreightPostStatus::Active->value, 'pickup_date' => now()->addDays(1)->toDateString()]);
    $mid = FreightPost::factory()->create(['status' => FreightPostStatus::Active->value, 'pickup_date' => now()->addDays(5)->toDateString()]);
    $near = FreightPost::factory()->create(['status' => FreightPostStatus::Active->value, 'pickup_date' => now()->addDays(10)->toDateString()]);
    $unrouted = FreightPost::factory()->create(['status' => FreightPostStatus::Active->value, 'pickup_date' => now()->addDays(15)->toDateString()]);

    FreightPostRoute::create(['freight_post_id' => $far->id, 'distance_meters' => 500000, 'duration_seconds' => 6000]);
    FreightPostRoute::create(['freight_post_id' => $mid->id, 'distance_meters' => 300000, 'duration_seconds' => 4000]);
    FreightPostRoute::create(['freight_post_id' => $near->id, 'distance_meters' => 100000, 'duration_seconds' => 1500]);

    $props = null;
    $this->get('/freight?sort=distance_desc')->assertOk()->assertInertia(function ($page) use (&$props) {
        $page->component('discover/index');
        $props = $page->toArray()['props'];
    });

    expect(collect($props['freight']['data'])->pluck('ulid')->all())
        ->toBe([$far->ulid, $mid->ulid, $near->ulid, $unrouted->ulid]);
});

it('echoes back only a sort it actually honors', function () {
    // The results header reads filters.sort to print "Sorted by …", so an
    // unrecognized value must not be echoed as if it had been applied.
    FreightPost::factory()->create(['status' => FreightPostStatus::Active->value]);

    $props = null;
    $this->get('/freight?sort=cheapest-first')->assertOk()->assertInertia(function ($page) use (&$props) {
        $page->component('discover/index');
        $props = $page->toArray()['props'];
    });

    expect($props['filters']['sort'])->toBe('latest');
});

/**
 * A browse card is a load, not a person. Guests and strangers get the lane,
 * the distance and the route numbers — never who posted it. Own-post detection
 * travels as a boolean so the identity itself never has to be sent.
 */
it('sends the route numbers but never the consignor identity on a card', function () {
    $owner = User::factory()->create(['name' => 'Account Name On File']);
    $owner->profile()->create(['display_name' => 'Hidden Consignor']);
    $post = FreightPost::factory()->create([
        'status' => FreightPostStatus::Active->value,
        'user_id' => $owner->id,
    ]);
    FreightPostRoute::create([
        'freight_post_id' => $post->id,
        'distance_meters' => 932000,
        'duration_seconds' => 50400,
    ]);

    $props = null;
    $response = $this->get('/freight')->assertOk()->assertInertia(function ($page) use (&$props) {
        $page->component('discover/index');
        $props = $page->toArray()['props'];
    });

    $card = $props['freight']['data'][0];

    expect($card)->not->toHaveKey('owner')
        ->and($card['is_own_post'])->toBeFalse()
        ->and($card['route_snapshot']['distance_meters'])->toBe(932000)
        ->and($card['route_snapshot']['duration_seconds'])->toBe(50400)
        ->and($response->getContent())
        ->not->toContain('Account Name On File')
        ->not->toContain('Hidden Consignor');
});

it('marks the viewer own listing without sending its identity', function () {
    $owner = User::factory()->create(['name' => 'Account Name On File']);
    $owner->profile()->create(['display_name' => 'Owner Display Name']);
    $post = FreightPost::factory()->create([
        'status' => FreightPostStatus::Active->value,
        'user_id' => $owner->id,
    ]);

    $props = null;
    $this->actingAs($owner)
        ->get('/freight')
        ->assertOk()
        ->assertInertia(function ($page) use (&$props) {
            $page->component('discover/index');
            $props = $page->toArray()['props'];
        });

    $card = $props['freight']['data'][0];

    expect($card)->not->toHaveKey('owner')
        ->and($card['is_own_post'])->toBeTrue();
});

/**
 * geometry is the OSRM polyline — tens of kilobytes per route, drawn behind
 * a button on the detail surfaces only. Twelve polylines per list page load
 * to power nothing was dead weight the server kept shipping.
 */
it('omits the route geometry from the discovery list', function () {
    $post = FreightPost::factory()->create(['status' => FreightPostStatus::Active->value]);
    FreightPostRoute::create([
        'freight_post_id' => $post->id,
        'distance_meters' => 932000,
        'duration_seconds' => 50400,
        'geometry' => ['type' => 'LineString', 'coordinates' => [[8.98, 38.75], [9.0, 38.8]]],
    ]);

    $props = null;
    $this->get('/freight')->assertOk()->assertInertia(function ($page) use (&$props) {
        $page->component('discover/index');
        $props = $page->toArray()['props'];
    });

    $snapshot = $props['freight']['data'][0]['route_snapshot'];

    expect($snapshot)->not->toHaveKey('geometry')
        ->and($snapshot['distance_meters'])->toBe(932000);
});

it('searches by origin, destination and their region names without extra filter selections', function () {
    $semera = Location::factory()->create([
        'name' => 'Semera',
        'region_name' => 'Afar',
        'wereda' => 'Semera Town',
    ]);
    $shashemene = Location::factory()->create([
        'name' => 'Shashemene Zuria',
        'region_name' => 'Oromia',
    ]);
    $other = Location::factory()->create([
        'name' => 'Dire Dawa',
        'region_name' => 'Dire Dawa',
    ]);

    $matching = FreightPost::factory()->create([
        'status' => FreightPostStatus::Active->value,
        'origin_location_id' => $semera->id,
        'destination_location_id' => $shashemene->id,
        'item_name' => 'Iodized salt',
    ]);
    FreightPost::factory()->create([
        'status' => FreightPostStatus::Active->value,
        'origin_location_id' => $other->id,
        'destination_location_id' => $other->id,
        'item_name' => 'Iodized salt',
    ]);

    foreach (['Semera', 'Shashemene', 'Afar', 'Oromia', 'Semera Shashemene'] as $query) {
        $this->get('/freight?search='.urlencode($query))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('freight.total', 1)
                ->where('freight.data.0.ulid', $matching->ulid));
    }
});

it('matches truck type and cargo type names in global discovery search', function () {
    $cargo = CargoType::factory()->create(['name' => 'Chemical supplies']);
    $trucks = TruckType::factory()->create(['name' => 'Semi-trailer']);
    $matching = FreightPost::factory()->create([
        'status' => FreightPostStatus::Active->value,
        'item_name' => 'Salt bags',
        'cargo_type_id' => $cargo->id,
        'required_truck_type_id' => $trucks->id,
    ]);

    foreach (['Chemical', 'Semi-trailer'] as $search) {
        $this->get('/freight?search='.urlencode($search))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('freight.total', 1)
                ->where('freight.data.0.ulid', $matching->ulid));
    }
});

it('never exposes hidden or draft posts through location search and combines filters', function () {
    $origin = Location::factory()->create(['name' => 'Semera']);
    $destination = Location::factory()->create(['name' => 'Shashemene Zuria']);
    $other = Location::factory()->create(['name' => 'Hawassa']);

    $visible = FreightPost::factory()->create([
        'status' => FreightPostStatus::Active->value,
        'origin_location_id' => $origin->id,
        'destination_location_id' => $destination->id,
    ]);
    FreightPost::factory()->create([
        'status' => FreightPostStatus::Active->value,
        'origin_location_id' => $origin->id,
        'destination_location_id' => $destination->id,
        'hidden_at' => now(),
    ]);
    FreightPost::factory()->create([
        'status' => FreightPostStatus::Draft->value,
        'origin_location_id' => $origin->id,
        'destination_location_id' => $destination->id,
    ]);
    FreightPost::factory()->create([
        'status' => FreightPostStatus::Active->value,
        'origin_location_id' => $origin->id,
        'destination_location_id' => $other->id,
    ]);

    $this->get('/freight?search=Semera%20Shashemene&destination='.$destination->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('freight.total', 1)
            ->where('freight.data.0.ulid', $visible->ulid));
});

it('ignores malformed search arrays instead of breaking the discovery page', function () {
    FreightPost::factory()->create(['status' => FreightPostStatus::Active->value]);

    $this->get('/freight?search[]=Semera')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('freight.total', 1)
            ->where('filters.search', ''));
});

it('sorts latest freight by publication date rather than the later pickup date', function () {
    $old = FreightPost::factory()->active()->create([
        'pickup_date' => now()->addDays(25)->toDateString(),
        'published_at' => now()->subDays(5),
    ]);
    $recent = FreightPost::factory()->active()->create([
        'pickup_date' => now()->addDay()->toDateString(),
        'published_at' => now()->subHour(),
        'created_at' => now()->subDays(10),
    ]);
    $legacy = FreightPost::factory()->active()->create([
        'published_at' => null,
        'created_at' => now()->subDays(2),
    ]);

    $this->get('/freight')->assertOk()->assertInertia(fn ($page) => $page
        ->component('discover/index')
        ->where('freight.data.0.ulid', $recent->ulid)
        ->where('freight.data.1.ulid', $legacy->ulid)
        ->where('freight.data.2.ulid', $old->ulid)
        ->etc());
});

it('selects only card columns and keeps full details off the discovery response', function () {
    $origin = Location::factory()->create(['name' => 'Semera']);
    $post = FreightPost::factory()->active()->create([
        'origin_location_id' => $origin->id,
        'item_name' => 'Compact cargo',
        'cargo_description' => 'Searchable detail-only description',
        'origin_site_note' => 'Detail-only pickup note',
        'pickup_date' => today()->addDays(2)->toDateString(),
        'pickup_date_flexibility_days' => 3,
    ]);
    FreightPostRoute::create([
        'freight_post_id' => $post->id,
        'distance_meters' => 95000,
        'duration_seconds' => 7200,
        'geometry' => ['type' => 'LineString', 'coordinates' => [[38.75, 8.98], [39.0, 9.0]]],
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $response = $this->get('/freight?search='.urlencode('Searchable detail-only'))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    $response->assertInertia(fn ($page) => $page
        ->where('freight.total', 1)
        ->where('freight.data.0.item_name', 'Compact cargo')
        ->where('freight.data.0.origin.name', 'Semera')
        ->where('freight.data.0.expires_on', today()->addDays(5)->toDateString())
        ->where('freight.data.0.route_snapshot.distance_meters', 95000)
        ->missing('freight.data.0.user_id')
        ->missing('freight.data.0.cargo_description')
        ->missing('freight.data.0.origin_site_note')
        ->missing('freight.data.0.origin.latitude')
        ->missing('freight.data.0.route_snapshot.geometry')
        ->etc());

    $routeQueries = $queries->filter(fn (string $sql) => str_contains($sql, 'freight_post_routes'));
    expect($routeQueries)->toHaveCount(1);
    expect($routeQueries->first())->not->toContain('geometry')->not->toContain('*');
});

it('keeps pagination deterministic when freight publication timestamps are identical', function () {
    $posts = FreightPost::factory()->count(13)->active()->create([
        'published_at' => now()->subHour(),
        'created_at' => now()->subHour(),
    ]);

    $this->get('/freight')->assertOk()->assertInertia(fn ($page) => $page
        ->where('freight.total', 13)
        ->where('freight.data.0.ulid', $posts->last()->ulid)
        ->has('freight.data', 12)
        ->etc());

    $this->get('/freight?page=2')->assertOk()->assertInertia(fn ($page) => $page
        ->where('freight.data.0.ulid', $posts->first()->ulid)
        ->has('freight.data', 1)
        ->etc());
});
