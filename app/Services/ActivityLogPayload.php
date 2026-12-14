<?php

namespace App\Services;

use Spatie\Activitylog\Models\Activity;

class ActivityLogPayload
{
    /**
     * Preserve the existing report and export contract after the v5 column split.
     *
     * @return array<string, mixed>
     */
    public static function properties(Activity $activity): array
    {
        return array_replace(
            $activity->properties?->all() ?? [],
            $activity->attribute_changes?->all() ?? [],
        );
    }
}
