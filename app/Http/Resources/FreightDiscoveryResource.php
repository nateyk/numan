<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Compact authenticated discovery card, not the full freight detail payload.
 * The query selects only the fields used here and never loads consignor models.
 */
class FreightDiscoveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'ulid' => (string) $this->ulid,
            'status' => (string) $this->status,
            'item_name' => $this->item_name,
            'actual_weight' => $this->actual_weight,
            'weight_unit' => $this->weight_unit,
            'tariff_amount' => $this->tariff_amount,
            'tariff_currency' => $this->tariff_currency,
            'truck_count' => $this->truck_count,
            'pickup_date' => $this->pickup_date?->toDateString(),
            'pickup_time' => $this->pickup_time,
            'expires_on' => $this->pickupWindowEndsAt()?->toDateString(),
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'is_own_post' => $request->user() !== null
                && (int) $this->user_id === (int) $request->user()->id,
            'origin' => $this->whenLoaded('originLocation', fn () => [
                'id' => $this->originLocation?->id,
                'name' => $this->originLocation?->name,
                'region_name' => $this->originLocation?->region_name,
            ]),
            'destination' => $this->whenLoaded('destinationLocation', fn () => [
                'id' => $this->destinationLocation?->id,
                'name' => $this->destinationLocation?->name,
                'region_name' => $this->destinationLocation?->region_name,
            ]),
            'cargo_type' => $this->whenLoaded('cargoType', fn () => [
                'id' => $this->cargoType?->id,
                'name' => $this->cargoType?->name,
            ]),
            'truck_type' => $this->whenLoaded('truckType', fn () => [
                'id' => $this->truckType?->id,
                'name' => $this->truckType?->name,
            ]),
            'route_snapshot' => $this->whenLoaded('routeSnapshot', fn () => $this->routeSnapshot ? [
                'distance_meters' => (int) $this->routeSnapshot->distance_meters,
                'duration_seconds' => (int) $this->routeSnapshot->duration_seconds,
            ] : null),
        ];
    }
}
