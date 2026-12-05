<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class LocationDirectoryCache
{
    private const GENERATION_KEY = 'location:directory:generation:v1';

    /**
     * Cache nonempty directory results briefly. A generation change makes
     * in-flight writes to the previous generation unreachable.
     *
     * @param  callable(): Collection<int, array<string, mixed>>  $search
     * @return Collection<int, array<string, mixed>>
     */
    public static function remember(string $term, string $type, callable $search): Collection
    {
        $key = null;

        try {
            $generation = Cache::get(self::GENERATION_KEY);

            if (! is_string($generation)) {
                Cache::add(self::GENERATION_KEY, (string) Str::uuid(), now()->addDay());
                $generation = Cache::get(self::GENERATION_KEY);
            }

            if (is_string($generation)) {
                $key = 'location:directory:v1:'.$generation.':'.hash('sha256', $type.'|'.$term);
                $cached = Cache::get($key);

                if (is_array($cached)) {
                    return collect($cached);
                }
            }
        } catch (Throwable) {
            $key = null;
        }

        $results = $search();

        if ($key !== null && $results->isNotEmpty()) {
            try {
                Cache::put($key, $results->all(), 120);
            } catch (Throwable) {
                // Directory lookup must remain available if the cache fails.
            }
        }

        return $results;
    }

    public static function invalidate(): void
    {
        try {
            Cache::forget(self::GENERATION_KEY);
        } catch (Throwable) {
            // A temporary cache failure must not prevent a directory mutation.
            // Existing entries have a bounded lifetime.
        }
    }
}
