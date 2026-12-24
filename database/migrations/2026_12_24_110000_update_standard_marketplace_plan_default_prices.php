<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD_PRICES = [
        'price_weekly_etb' => 149,
        'price_monthly_etb' => 449,
        'price_yearly_etb' => 3999,
    ];

    private const NEW_PRICES = [
        'price_weekly_etb' => 150,
        'price_monthly_etb' => 500,
        'price_yearly_etb' => 5000,
    ];

    public function up(): void
    {
        $this->replacePrices(self::OLD_PRICES, self::NEW_PRICES);
    }

    public function down(): void
    {
        $this->replacePrices(self::NEW_PRICES, self::OLD_PRICES);
    }

    /**
     * Change only the active, unmodified Standard plan. Preserve custom pricing,
     * archived plans, and all existing subscription and transaction records.
     *
     * @param  array<string, int>  $from
     * @param  array<string, int>  $to
     */
    private function replacePrices(array $from, array $to): void
    {
        $query = DB::table('marketplace_plans')
            ->where('slug', 'standard')
            ->where('is_active', true)
            ->whereNull('deleted_at');

        foreach ($from as $column => $price) {
            $query->where($column, $price);
        }

        $query->update([...$to, 'updated_at' => now()]);
    }
};
