<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CHANGE_KEYS = ['attributes' => true, 'old' => true];

    public function up(): void
    {
        if (! Schema::hasColumn('activity_log', 'attribute_changes')) {
            Schema::table('activity_log', function (Blueprint $table): void {
                $table->json('attribute_changes')->nullable();
            });
        }

        DB::table('activity_log')
            ->select(['id', 'properties', 'attribute_changes'])
            ->whereNotNull('properties')
            ->eachById(function (object $row): void {
                $properties = json_decode($row->properties, true);
                if (! is_array($properties)) {
                    return;
                }

                $changes = array_intersect_key($properties, self::CHANGE_KEYS);
                if ($changes === []) {
                    return;
                }

                $existing = $row->attribute_changes === null
                    ? []
                    : json_decode($row->attribute_changes, true);
                if (! is_array($existing)) {
                    return;
                }

                DB::table('activity_log')->where('id', $row->id)->update([
                    'attribute_changes' => json_encode(array_replace($changes, $existing), JSON_THROW_ON_ERROR),
                    'properties' => json_encode(array_diff_key($properties, self::CHANGE_KEYS), JSON_THROW_ON_ERROR),
                ]);
            });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('activity_log', 'attribute_changes')) {
            return;
        }

        DB::table('activity_log')
            ->select(['id', 'properties', 'attribute_changes'])
            ->whereNotNull('attribute_changes')
            ->eachById(function (object $row): void {
                $properties = $row->properties === null
                    ? []
                    : json_decode($row->properties, true, flags: JSON_THROW_ON_ERROR);
                $changes = json_decode($row->attribute_changes, true, flags: JSON_THROW_ON_ERROR);

                DB::table('activity_log')->where('id', $row->id)->update([
                    'properties' => json_encode(array_replace($properties ?? [], $changes ?? []), JSON_THROW_ON_ERROR),
                ]);
            });

        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropColumn('attribute_changes');
        });
    }
};
