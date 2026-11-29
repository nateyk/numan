<?php

use App\Models\CargoType;
use App\Models\FreightPost;
use App\Models\FreightPostRoute;
use App\Models\Location;
use App\Models\TruckType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * Measure only the request, not fixture creation or response assertions.
 * Never output SQL bindings, query text, account information or response bodies.
 *
 * @return array{response: TestResponse, queries: int, sql_ms: float, request_ms: float, response_bytes: int}
 */
function measureFreightBaseline(Closure $request): array
{
    $connection = DB::connection();
    $connection->flushQueryLog();
    $connection->enableQueryLog();

    try {
        $start = hrtime(true);
        $response = $request();
        $elapsed = (hrtime(true) - $start) / 1_000_000;
        $queries = $connection->getQueryLog();

        return [
            'response' => $response,
            'queries' => count($queries),
            'sql_ms' => round(array_sum(array_column($queries, 'time')), 2),
            'request_ms' => round($elapsed, 2),
            'response_bytes' => strlen((string) $response->getContent()),
        ];
    } finally {
        $connection->disableQueryLog();
        $connection->flushQueryLog();
    }
}

function printFreightBaseline(string $scenario, array $measurement): void
{
    unset($measurement['response']);

    fwrite(STDOUT, PHP_EOL.'FREIGHT_BASELINE '.json_encode([
        'scenario' => $scenario,
        'driver' => DB::connection()->getDriverName(),
        ...$measurement,
    ], JSON_THROW_ON_ERROR).PHP_EOL);
}

it('measures discovery and local location requests against a synthetic freight fixture', function () {
    Http::fake();

    $viewer = User::factory()->create();
    $owner = User::factory()->create();
    $this->actingAs($viewer);

    $origin = Location::factory()->create(['name' => 'Semera', 'region_name' => 'Afar', 'is_major_town' => true]);
    $destination = Location::factory()->create(['name' => 'Adama', 'region_name' => 'Oromia', 'is_major_town' => true]);
    $other = Location::factory()->create(['name' => 'Hawassa', 'region_name' => 'Sidama', 'is_major_town' => true]);
    $cargo = CargoType::factory()->create(['name' => 'Baseline cargo']);
    $truck = TruckType::factory()->create(['name' => 'Baseline truck']);

    $attributes = [
        'user_id' => $owner->id,
        'origin_location_id' => $origin->id,
        'destination_location_id' => $destination->id,
        'cargo_type_id' => $cargo->id,
        'required_truck_type_id' => $truck->id,
        'item_name' => 'Baseline salt',
        'cargo_description' => 'Synthetic baseline freight only',
        'pickup_date' => today()->addDays(7)->toDateString(),
        'pickup_date_flexibility_days' => 2,
        'published_at' => now(),
        'actual_weight' => '400',
        'weight_unit' => 'quintal',
        'tariff_amount' => '365',
        'tariff_currency' => 'ETB',
        'truck_count' => 7,
        'origin_site_note' => null,
        'destination_site_note' => null,
    ];

    for ($index = 0; $index < 24; $index++) {
        $post = FreightPost::factory()->active()->create([
            ...$attributes,
            'origin_location_id' => $index < 16 ? $origin->id : $other->id,
        ]);

        FreightPostRoute::create([
            'freight_post_id' => $post->id,
            'distance_meters' => 100_000 + $index * 1_000,
            'duration_seconds' => 7_200,
            'geometry' => [
                'type' => 'LineString',
                'coordinates' => array_fill(0, 256, [38.75, 8.98]),
            ],
        ]);
    }

    FreightPost::factory()->active()->create([...$attributes, 'hidden_at' => now()]);
    FreightPost::factory()->draft()->create($attributes);
    FreightPost::factory()->active()->create([
        ...$attributes,
        'pickup_date' => today()->subDays(7)->toDateString(),
    ]);

    $scenarios = [
        'latest' => ['/freight', 24, 12],
        'origin_filter' => ['/freight?origin='.$origin->id, 16, 12],
        'multi_term_search' => ['/freight?search=Semera%20Adama', 16, 12],
        'distance_sort' => ['/freight?sort=distance_asc', 24, 12],
        'second_page' => ['/freight?page=2', 24, 12],
        'no_match' => ['/freight?search=zzbaselineunknown', 0, 0],
    ];

    foreach ($scenarios as $name => [$url, $total, $count]) {
        // First visit is a warm-up; the measured visit uses the same fixture.
        $this->get($url)->assertOk();
        $measurement = measureFreightBaseline(fn () => $this->get($url));
        $response = $measurement['response'];

        $response->assertOk()->assertInertia(fn ($page) => $page
            ->component('discover/index')
            ->where('freight.total', $total)
            ->has('freight.data', $count));

        if ($count > 0) {
            $response->assertInertia(fn ($page) => $page
                ->missing('freight.data.0.owner')
                ->missing('freight.data.0.route_snapshot.geometry'));
        }

        if ($name === 'distance_sort') {
            $response->assertInertia(fn ($page) => $page
                ->where('freight.data.0.route_snapshot.distance_meters', 100_000));
        }

        expect($measurement['queries'])->toBeGreaterThan(0);
        printFreightBaseline($name, $measurement);
    }

    $url = '/locations/search?q=Semera&local_only=1';
    $this->getJson($url)->assertOk();
    $measurement = measureFreightBaseline(fn () => $this->getJson($url));
    $measurement['response']->assertOk()
        ->assertJsonCount(1, 'locations')
        ->assertJsonPath('locations.0.id', $origin->id);

    printFreightBaseline('location_local', $measurement);
    Http::assertNothingSent();
})->group('freight-performance');
