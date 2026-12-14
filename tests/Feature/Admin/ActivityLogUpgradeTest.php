<?php

use App\Services\ActivityLogPayload;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

it('preserves existing activity changes and custom property data through the v5 upgrade', function () {
    $legacyChanges = [
        'attributes' => ['name' => 'Updated name'],
        'old' => ['name' => 'Previous name'],
    ];
    $customProperties = ['workspace_id' => 7, 'integration' => ['source' => 'test']];
    $activityId = DB::table('activity_log')->insertGetId([
        'log_name' => 'workspace',
        'description' => 'updated',
        'properties' => json_encode($legacyChanges + $customProperties, JSON_THROW_ON_ERROR),
    ]);

    $migration = require database_path('migrations/2026_12_11_140000_upgrade_activity_log_attribute_changes.php');
    $migration->up();
    $migration->up();

    $activity = Activity::query()->findOrFail($activityId);

    expect($activity->attribute_changes->all())->toEqual($legacyChanges)
        ->and($activity->properties->all())->toEqual($customProperties)
        ->and(ActivityLogPayload::properties($activity))->toEqual($customProperties + $legacyChanges);
});

it('formats empty activity logs without requiring non-null json columns', function () {
    $activity = Activity::query()->create(['description' => 'No additional data']);

    expect(ActivityLogPayload::properties($activity->refresh()))->toBe([]);
});

it('leaves unreadable legacy sqlite payloads intact', function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('The MySQL JSON column already rejects malformed payloads.');
    }

    $activityId = DB::table('activity_log')->insertGetId([
        'description' => 'Legacy malformed data',
        'properties' => 'not valid JSON',
    ]);

    $migration = require database_path('migrations/2026_12_11_140000_upgrade_activity_log_attribute_changes.php');
    $migration->up();

    $row = DB::table('activity_log')->find($activityId);

    expect($row->properties)->toBe('not valid JSON')
        ->and($row->attribute_changes)->toBeNull();
});
