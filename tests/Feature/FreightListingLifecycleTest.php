<?php

use App\Enums\FreightPostStatus;
use App\Models\FreightInterest;
use App\Models\FreightPost;
use App\Models\User;
use App\Services\WorkspaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function lifecycleConsignor(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $workspace = app(WorkspaceService::class)->createPersonalWorkspace($user);
    $user->update(['current_workspace_id' => $workspace->id]);

    return $user->fresh();
}

it('allows a consignor to close a listed freight without deleting it', function () {
    $owner = lifecycleConsignor();
    $post = FreightPost::factory()->for($owner)->active()->create();

    $this->actingAs($owner)->post("/my-freight/{$post->ulid}/close", ['closure_reason' => 'matched'])->assertRedirect();
    $this->actingAs($owner)->post("/my-freight/{$post->ulid}/close", ['closure_reason' => 'matched'])->assertRedirect();

    $post->refresh();

    expect($post->status)->toBe(FreightPostStatus::Closed->value)
        ->and($post->closed_at)->not->toBeNull()
        ->and($post->arrived_at)->toBeNull()
        ->and($post->moderationLogs()->where('reason', 'Transport arranged outside the interest flow')->count())->toBe(1);
});

it('can close a submitted listing before an administrator approves it', function () {
    $owner = lifecycleConsignor();
    $post = FreightPost::factory()->for($owner)->submitted()->create();

    $this->actingAs($owner)->post("/my-freight/{$post->ulid}/close", ['closure_reason' => 'matched'])->assertRedirect();

    expect($post->fresh()->status)->toBe(FreightPostStatus::Closed->value);
});

it('only the consignor can close or mark a listing as arrived', function () {
    $owner = lifecycleConsignor();
    $other = lifecycleConsignor();
    $post = FreightPost::factory()->for($owner)->active()->create();

    $this->actingAs($other)->post("/my-freight/{$post->ulid}/close", ['closure_reason' => 'matched'])->assertForbidden();

    $post->update(['status' => FreightPostStatus::Closed->value]);

    $this->actingAs($other)->post("/my-freight/{$post->ulid}/arrive")->assertForbidden();

    expect($post->fresh()->arrived_at)->toBeNull();
});

it('records cargo arrival only after a freight listing is closed', function () {
    $owner = lifecycleConsignor();
    $post = FreightPost::factory()->for($owner)->active()->create();

    $this->actingAs($owner)->post("/my-freight/{$post->ulid}/arrive")->assertForbidden();

    $this->actingAs($owner)->post("/my-freight/{$post->ulid}/close", ['closure_reason' => 'matched'])->assertRedirect();
    $this->actingAs($owner)->post("/my-freight/{$post->ulid}/arrive")->assertRedirect();
    $firstArrival = $post->fresh()->arrived_at;

    $this->actingAs($owner)->post("/my-freight/{$post->ulid}/arrive")->assertRedirect();

    expect($post->fresh()->status)->toBe(FreightPostStatus::Closed->value)
        ->and($firstArrival)->not->toBeNull()
        ->and($post->fresh()->arrived_at->equalTo($firstArrival))->toBeTrue()
        ->and($post->moderationLogs()->where('reason', 'Cargo arrival confirmed by consignor')->count())->toBe(1);
});

it('keeps expired pickup windows off the public board even before the scheduler runs', function () {
    FreightPost::factory()->active()->create([
        'pickup_date' => now()->subDays(5)->toDateString(),
        'pickup_date_flexibility_days' => 1,
    ]);
    FreightPost::factory()->active()->create([
        'pickup_date' => now()->subDay()->toDateString(),
        'pickup_date_flexibility_days' => 2,
    ]);

    $this->actingAs(User::factory()->create())->get('/freight')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('discover/index')
        ->where('freight.total', 1)
        ->etc());
});

it('refuses to submit a draft with a past pickup date', function () {
    $owner = lifecycleConsignor();
    $post = FreightPost::factory()->for($owner)->draft()->create([
        'pickup_date' => now()->subDay()->toDateString(),
        'pickup_date_flexibility_days' => 2,
    ]);

    $this->actingAs($owner)->post("/my-freight/{$post->ulid}/submit")
        ->assertSessionHasErrors('pickup_date');

    expect($post->fresh()->status)->toBe(FreightPostStatus::Draft->value);
});

it('exposes a clear end-of-window label to the consignor', function () {
    $owner = lifecycleConsignor();
    FreightPost::factory()->for($owner)->active()->create([
        'pickup_date' => now()->addDay()->toDateString(),
        'pickup_date_flexibility_days' => 3,
    ]);

    $this->actingAs($owner)->get('/my-freight')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('freight/index')
        ->where('posts.data.0.expires_on', now()->addDays(4)->toDateString())
        ->etc());
});

it('keeps recent listings first and loads only the owner list data', function () {
    $owner = lifecycleConsignor();
    $draft = FreightPost::factory()->for($owner)->draft()->create(['created_at' => now()->subDay()]);
    $recent = FreightPost::factory()->for($owner)->active()->create([
        'created_at' => now()->subDays(7),
        'published_at' => now()->subHour(),
        'item_name' => 'Seasonal coffee',
        'origin_site_note' => 'Detail-only note',
        'hidden_at' => now(),
    ]);
    $arrived = FreightPost::factory()->for($owner)->create([
        'status' => FreightPostStatus::Closed->value,
        'published_at' => now()->subDays(5),
        'arrived_at' => now()->subDay(),
    ]);
    FreightPost::factory()->active()->create();

    $this->actingAs($owner);
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $response = $this->get('/my-freight')->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    $response->assertInertia(fn (Assert $page) => $page
        ->component('freight/index')
        ->where('posts.total', 3)
        ->where('posts.data.0.ulid', $recent->ulid)
        ->where('posts.data.1.ulid', $draft->ulid)
        ->where('counts.closed', 1)
        ->where('counts.arrived', 1)
        ->where('counts.expired', 0)
        ->where('hiddenCount', 1)
        ->missing('posts.data.0.origin_site_note')
        ->missing('posts.data.0.route_snapshot')
        ->etc());
    expect($queries->filter(fn (string $sql) => str_contains($sql, 'freight_post_routes')))->toBeEmpty();
    expect($queries->filter(fn (string $sql) => str_contains($sql, 'post_count')))->toHaveCount(1);

    $this->get('/my-freight?status=arrived')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('posts.total', 1)
        ->where('posts.data.0.ulid', $arrived->ulid)
        ->etc());
    $this->get('/my-freight?search=Seasonal%20coffee')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('posts.total', 1)
        ->where('posts.data.0.ulid', $recent->ulid)
        ->where('counts.all', 3)
        ->etc());
});

it('keeps freight creation wizard pages private to the draft editor', function () {
    $owner = lifecycleConsignor();
    $stranger = lifecycleConsignor();
    $post = FreightPost::factory()->for($owner)->draft()->create();

    foreach (['route', 'cargo', 'schedule', 'review'] as $step) {
        $this->actingAs($stranger)
            ->get("/my-freight/{$post->ulid}/{$step}")
            ->assertForbidden();

        $this->actingAs($owner)
            ->get("/my-freight/{$post->ulid}/{$step}")
            ->assertOk();
    }

    $post->update(['status' => FreightPostStatus::Active->value]);

    $this->actingAs($owner)
        ->get("/my-freight/{$post->ulid}/schedule")
        ->assertOk();

    $this->actingAs($owner)
        ->put("/my-freight/{$post->ulid}/schedule", [
            'pickup_date' => now()->addDays(10)->toDateString(),
        ])
        ->assertForbidden();
});

it('preserves closed freight and transporter interest history from deletion', function () {
    $owner = lifecycleConsignor();
    $post = FreightPost::factory()->for($owner)->create([
        'status' => FreightPostStatus::Closed->value,
        'closed_at' => now(),
    ]);
    FreightInterest::factory()->for($post)->create();

    $this->actingAs($owner)->delete("/my-freight/{$post->ulid}")
        ->assertSessionHasErrors('freight');

    expect($post->fresh())->not->toBeNull()
        ->and($post->interests()->count())->toBe(1);
});

it('requires the consignor to distinguish transport arranged from cancellation', function () {
    $owner = lifecycleConsignor();
    $post = FreightPost::factory()->for($owner)->active()->create();

    $this->actingAs($owner)
        ->post("/my-freight/{$post->ulid}/close")
        ->assertSessionHasErrors('closure_reason');

    expect($post->fresh()->status)->toBe(FreightPostStatus::Active->value);

    $this->actingAs($owner)
        ->post("/my-freight/{$post->ulid}/close", ['closure_reason' => 'cancelled'])
        ->assertRedirect();

    $post->refresh();
    expect($post->status)->toBe(FreightPostStatus::Closed->value)
        ->and($post->closure_reason)->toBe('cancelled')
        ->and($post->closed_at)->not->toBeNull();

    $this->actingAs($owner)
        ->post("/my-freight/{$post->ulid}/arrive")
        ->assertForbidden();

    expect($post->fresh()->arrived_at)->toBeNull();
});

it('cannot change a closure reason by repeating a close request', function () {
    $owner = lifecycleConsignor();
    $post = FreightPost::factory()->for($owner)->active()->create();

    $this->actingAs($owner)
        ->post("/my-freight/{$post->ulid}/close", ['closure_reason' => 'cancelled'])
        ->assertRedirect();

    $this->actingAs($owner)
        ->post("/my-freight/{$post->ulid}/close", ['closure_reason' => 'matched'])
        ->assertRedirect();

    expect($post->fresh()->closure_reason)->toBe('cancelled')
        ->and($post->moderationLogs()->count())->toBe(1);
});

it('shows the publication timestamp and closure reason without exposing contact details', function () {
    $owner = lifecycleConsignor();
    $post = FreightPost::factory()->for($owner)->active()->create([
        'published_at' => now()->subHours(2),
    ]);

    $this->actingAs(User::factory()->create())->get('/freight')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('discover/index')
        ->where('freight.data.0.published_at', $post->published_at->toIso8601String())
        ->missing('freight.data.0.owner')
        ->etc());
});
