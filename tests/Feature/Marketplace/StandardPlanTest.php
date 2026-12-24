<?php

use App\Models\MarketplacePlan;
use App\Models\MarketplaceSetting;
use Database\Seeders\MarketplacePlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds the standard plan at the target prices', function () {
    $this->seed(MarketplacePlanSeeder::class);

    $plan = MarketplacePlan::where('slug', 'standard')->first();

    expect($plan)->not->toBeNull();
    expect((float) $plan->price_weekly_etb)->toBe(150.0);
    expect((float) $plan->price_monthly_etb)->toBe(500.0);
    expect((float) $plan->price_yearly_etb)->toBe(5000.0);
    expect($plan->is_active)->toBeTrue();
});

it('gives every duration identical features and unlimited limits', function () {
    $this->seed(MarketplacePlanSeeder::class);

    $plan = MarketplacePlan::where('slug', 'standard')->first();

    expect($plan->limits)->toBe([
        'active_freight_posts' => -1,
        'interests_per_week' => -1,
        'contact_reveals' => -1,
        'interest_window_days' => 7,
    ]);
});

it('seeds only the standard plan, not the retired plans', function () {
    $this->seed(MarketplacePlanSeeder::class);

    expect(MarketplacePlan::where('slug', 'standard')->exists())->toBeTrue();

    foreach (['weekly', 'free', 'pro', 'business'] as $retired) {
        expect(MarketplacePlan::where('slug', $retired)->exists())->toBeFalse();
    }
});

it('seeds the free limit settings', function () {
    $this->seed(MarketplacePlanSeeder::class);

    expect(MarketplaceSetting::where('key', 'free_active_posts')->value('value'))->toBe(5);
    expect(MarketplaceSetting::where('key', 'free_interests_per_week')->value('value'))->toBe(3);
    expect(MarketplaceSetting::where('key', 'free_contact_reveals')->value('value'))->toBe(5);
});

it('seeding twice does not revert an admin edited price', function () {
    $this->seed(MarketplacePlanSeeder::class);

    $plan = MarketplacePlan::where('slug', 'standard')->first();
    $plan->update([
        'price_weekly_etb' => 199,
        'price_monthly_etb' => 799,
        'price_yearly_etb' => 6999,
    ]);

    // Run the seeder again.
    $this->seed(MarketplacePlanSeeder::class);

    $plan->refresh();
    expect((float) $plan->price_weekly_etb)->toBe(199.0);
    expect((float) $plan->price_monthly_etb)->toBe(799.0);
    expect((float) $plan->price_yearly_etb)->toBe(6999.0);
});

it('seeding twice does not revert an admin edited free limit', function () {
    $this->seed(MarketplacePlanSeeder::class);

    MarketplaceSetting::where('key', 'free_active_posts')->update(['value' => 9]);

    $this->seed(MarketplacePlanSeeder::class);

    expect(MarketplaceSetting::where('key', 'free_active_posts')->value('value'))->toBe(9);
});

it('seeding twice never re-activates an archived plan', function () {
    $this->seed(MarketplacePlanSeeder::class);

    $plan = MarketplacePlan::where('slug', 'standard')->first();
    $plan->update(['is_active' => false]);

    $this->seed(MarketplacePlanSeeder::class);

    expect(MarketplacePlan::find($plan->id)->is_active)->toBeFalse();
});

it('archives the retired plans through the migration, not the seeder', function () {
    // Simulate legacy rows created before the archive migration.
    $slugs = ['weekly', 'free', 'pro', 'business'];

    foreach ($slugs as $slug) {
        MarketplacePlan::create([
            'slug' => $slug,
            'name' => ucfirst($slug),
            'price_monthly_etb' => 100,
            'price_yearly_etb' => 1000,
            'is_active' => true,
        ]);
    }

    $migration = require database_path('migrations/2026_10_03_000004_archive_legacy_marketplace_plans.php');
    $migration->up();

    foreach ($slugs as $slug) {
        $plan = MarketplacePlan::where('slug', $slug)->first();
        expect($plan->is_active)->toBeFalse();
        // Archived, never deleted.
        expect($plan->trashed())->toBeFalse();
    }

    expect(MarketplacePlan::whereIn('slug', $slugs)->count())->toBe(4);
});

it('updates the old standard defaults on an existing installation and can roll back', function () {
    $this->seed(MarketplacePlanSeeder::class);

    $plan = MarketplacePlan::where('slug', 'standard')->firstOrFail();
    $plan->update([
        'price_weekly_etb' => 149,
        'price_monthly_etb' => 449,
        'price_yearly_etb' => 3999,
    ]);

    $migration = require database_path('migrations/2026_12_24_110000_update_standard_marketplace_plan_default_prices.php');
    $migration->up();
    $migration->up();

    $plan->refresh();
    expect((float) $plan->price_weekly_etb)->toBe(150.0)
        ->and((float) $plan->price_monthly_etb)->toBe(500.0)
        ->and((float) $plan->price_yearly_etb)->toBe(5000.0);

    $migration->down();

    $plan->refresh();
    expect((float) $plan->price_weekly_etb)->toBe(149.0)
        ->and((float) $plan->price_monthly_etb)->toBe(449.0)
        ->and((float) $plan->price_yearly_etb)->toBe(3999.0);
});

it('preserves customized or archived standard pricing', function (array $overrides) {
    $this->seed(MarketplacePlanSeeder::class);

    $plan = MarketplacePlan::where('slug', 'standard')->firstOrFail();
    $plan->update(array_replace([
        'price_weekly_etb' => 149,
        'price_monthly_etb' => 449,
        'price_yearly_etb' => 3999,
    ], $overrides));

    $before = $plan->fresh()->only(['price_weekly_etb', 'price_monthly_etb', 'price_yearly_etb', 'is_active']);

    $migration = require database_path('migrations/2026_12_24_110000_update_standard_marketplace_plan_default_prices.php');
    $migration->up();

    expect($plan->fresh()->only(array_keys($before)))->toBe($before);
})->with([
    'custom weekly price' => [['price_weekly_etb' => 200]],
    'custom monthly price' => [['price_monthly_etb' => 750]],
    'custom yearly price' => [['price_yearly_etb' => 6000]],
    'archived plan' => [['is_active' => false]],
]);
