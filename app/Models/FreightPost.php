<?php

namespace App\Models;

use App\Enums\FreightPostStatus;
use App\Services\FreightCompletionService;
use Carbon\Carbon;
use Database\Factories\FreightPostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class FreightPost extends Model
{
    /** @use HasFactory<FreightPostFactory> */
    use HasFactory;

    protected $fillable = [
        'ulid',
        'user_id',
        'workspace_id',
        'origin_location_id',
        'destination_location_id',
        'origin_exact_lat',
        'origin_exact_lng',
        'destination_exact_lat',
        'destination_exact_lng',
        'origin_site_note',
        'destination_site_note',
        'origin_point_confirmed_at',
        'destination_point_confirmed_at',
        'cargo_type_id',
        'cargo_description',
        'item_name',
        'actual_weight',
        'weight_unit',
        'tariff_weight',
        'tariff_weight_unit',
        'tariff_amount',
        'tariff_currency',
        'insurance_required',
        'insurance_value',
        'depreciation_rate',
        'required_truck_type_id',
        'truck_count',
        'schedule_type',
        'pickup_date',
        'pickup_time',
        'pickup_date_flexibility_days',
        'status',
        'hidden_at',
        'closed_at',
        'arrived_at',
        'published_at',
        'closure_reason',
        'completion_score',
    ];

    protected function casts(): array
    {
        return [
            'origin_exact_lat' => 'decimal:7',
            'origin_exact_lng' => 'decimal:7',
            'destination_exact_lat' => 'decimal:7',
            'destination_exact_lng' => 'decimal:7',
            'origin_point_confirmed_at' => 'datetime',
            'destination_point_confirmed_at' => 'datetime',
            'hidden_at' => 'datetime',
            'telegram_published_at' => 'datetime',
            'closed_at' => 'datetime',
            'arrived_at' => 'datetime',
            'published_at' => 'datetime',
            'pickup_date' => 'date',
            'truck_count' => 'integer',
            'pickup_date_flexibility_days' => 'integer',
            'completion_score' => 'integer',
            'actual_weight' => 'decimal:2',
            'tariff_amount' => 'decimal:2',
            'insurance_required' => 'boolean',
            'insurance_value' => 'decimal:2',
            'depreciation_rate' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->ulid)) {
                $model->ulid = (string) Str::ulid();
            }
            if (empty($model->workspace_id) && $model->user_id) {
                $user = User::find($model->user_id);
                $model->workspace_id = $user?->currentWorkspace?->id;
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function originLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'origin_location_id');
    }

    public function destinationLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id');
    }

    public function cargoType(): BelongsTo
    {
        return $this->belongsTo(CargoType::class, 'cargo_type_id');
    }

    public function truckType(): BelongsTo
    {
        return $this->belongsTo(TruckType::class, 'required_truck_type_id');
    }

    public function routeSnapshot(): HasOne
    {
        return $this->hasOne(FreightPostRoute::class);
    }

    public function moderationLogs(): HasMany
    {
        return $this->hasMany(FreightPostModerationLog::class);
    }

    public function interests(): HasMany
    {
        return $this->hasMany(FreightInterest::class);
    }

    /**
     * @param  Builder<FreightPost>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', FreightPostStatus::Active->value);
    }

    /**
     * @param  Builder<FreightPost>  $query
     */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /**
     * Use creation time for drafts and older posts without a publication date.
     *
     * @param  Builder<FreightPost>  $query
     */
    public function scopeLatestListingFirst(Builder $query): Builder
    {
        return $query->orderByRaw('COALESCE(freight_posts.published_at, freight_posts.created_at) DESC')
            ->orderByDesc('freight_posts.id');
    }

    /**
     * Posts that are publicly visible.
     *
     * This is a LOCAL scope, deliberately not a global scope: the owner and
     * superadmin must keep seeing their hidden posts. Every public surface
     * applies it explicitly.
     *
     * @param  Builder<FreightPost>  $query
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNull('hidden_at');
    }

    /**
     * Posts that are hidden because a paid plan lapsed.
     *
     * @param  Builder<FreightPost>  $query
     */
    public function scopeHidden(Builder $query): Builder
    {
        return $query->whereNotNull('hidden_at');
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /**
     * @param  Builder<FreightPost>  $query
     */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('status', FreightPostStatus::Expired->value);
    }

    /**
     * A freight listing is available through the end of its pickup window.
     * Flexibility extends the end date; it does not move the pickup earlier.
     */
    public function pickupWindowEndsAt(): ?Carbon
    {
        if (! $this->pickup_date) {
            return null;
        }

        return $this->pickup_date->copy()
            ->addDays((int) ($this->pickup_date_flexibility_days ?? 0))
            ->endOfDay();
    }

    /**
     * Public-facing date label; null while the draft has no pickup date.
     */
    public function getExpiresOnAttribute(): ?string
    {
        return $this->pickupWindowEndsAt()?->toDateString();
    }

    public function isPastPickupWindow(): bool
    {
        // Older approved posts sometimes have no pickup date; preserve their
        // existing visibility until they are explicitly closed.
        return $this->pickupWindowEndsAt()?->isPast() ?? false;
    }

    /**
     * The listing board must not show stale active rows between scheduler
     * runs. SQL is used before pagination so page totals remain accurate.
     *
     * @param  Builder<FreightPost>  $query
     */
    public function scopeWithinPickupWindow(Builder $query): Builder
    {
        $driver = $query->getQuery()->getConnection()->getDriverName();
        $dateExpression = match ($driver) {
            'sqlite' => "date(pickup_date, '+' || COALESCE(pickup_date_flexibility_days, 0) || ' days')",
            'pgsql' => "(pickup_date + COALESCE(pickup_date_flexibility_days, 0) * INTERVAL '1 day')::date",
            default => 'DATE_ADD(pickup_date, INTERVAL COALESCE(pickup_date_flexibility_days, 0) DAY)',
        };

        return $query->where(function (Builder $available) use ($dateExpression): void {
            $available->whereNull('pickup_date')
                ->orWhereRaw($dateExpression.' >= ?', [today()->toDateString()]);
        });
    }

    public function expireIfPastPickup(): bool
    {
        if ($this->status !== FreightPostStatus::Active->value || ! $this->isPastPickupWindow()) {
            return false;
        }

        return $this->update(['status' => FreightPostStatus::Expired->value]);
    }

    /**
     * @param  Builder<FreightPost>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (empty($term)) {
            return $query;
        }

        return $query->where(function ($q) use ($term): void {
            $q->where('item_name', 'like', "%{$term}%")
                ->orWhere('cargo_description', 'like', "%{$term}%")
                ->orWhere('ulid', 'like', "%{$term}%");
        });
    }

    /**
     * @param  Builder<FreightPost>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['origin'] ?? null, fn ($q, $v) => $q->where('origin_location_id', $v))
            ->when($filters['destination'] ?? null, fn ($q, $v) => $q->where('destination_location_id', $v))
            ->when($filters['cargo_type'] ?? null, fn ($q, $v) => $q->where('cargo_type_id', $v))
            ->when($filters['truck_type'] ?? null, fn ($q, $v) => $q->where('required_truck_type_id', $v));
    }

    public function completionScore(): int
    {
        return app(FreightCompletionService::class)->score($this);
    }
}
