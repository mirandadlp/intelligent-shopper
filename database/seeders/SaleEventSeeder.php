<?php

namespace Database\Seeders;

use App\Models\SaleEvent;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * General seasonal shopping events, computed from the calendar (e.g. Black Friday = day after the
 * fourth Thursday of November). These are NOT confirmed retailer promotions (is_confirmed = false);
 * participation and discounts vary by retailer.
 */
class SaleEventSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([now()->year, now()->year + 1] as $year) {
            foreach (self::eventsFor($year) as $event) {
                SaleEvent::updateOrCreate(
                    ['name' => $event['name'], 'starts_on' => $event['starts_on'], 'user_id' => null],
                    $event + ['type' => 'seasonal', 'is_confirmed' => false]
                );
            }
        }
    }

    public static function eventsFor(int $year): array
    {
        $nth = fn (int $n, int $dow, int $month) => Carbon::create($year, $month, 1)->nthOfMonth($n, $dow);
        $last = fn (int $dow, int $month) => Carbon::create($year, $month, 1)->lastOfMonth($dow);
        $blackFriday = $nth(4, Carbon::THURSDAY, 11)->addDay();

        return [
            ['name' => 'Winter clearance', 'starts_on' => "{$year}-01-02", 'ends_on' => "{$year}-01-31", 'description' => 'Post-holiday clearance commonly runs through January.'],
            ['name' => "Valentine's Day promotions", 'starts_on' => "{$year}-02-01", 'ends_on' => "{$year}-02-14", 'description' => 'Gift-focused promotions, especially jewelry, fragrance and beauty.'],
            ['name' => "Presidents' Day sales", 'starts_on' => $nth(3, Carbon::MONDAY, 2)->subDays(3)->toDateString(), 'ends_on' => $nth(3, Carbon::MONDAY, 2)->toDateString(), 'description' => 'Long-weekend sales, often on furniture, mattresses and appliances (US).'],
            ['name' => 'Memorial Day sales', 'starts_on' => $last(Carbon::MONDAY, 5)->subDays(3)->toDateString(), 'ends_on' => $last(Carbon::MONDAY, 5)->toDateString(), 'description' => 'Long-weekend sales (US).'],
            ['name' => 'Summer clearance', 'starts_on' => "{$year}-07-01", 'ends_on' => "{$year}-07-31", 'description' => 'Seasonal clearance of summer merchandise.'],
            ['name' => 'Labor Day sales', 'starts_on' => $nth(1, Carbon::MONDAY, 9)->subDays(3)->toDateString(), 'ends_on' => $nth(1, Carbon::MONDAY, 9)->toDateString(), 'description' => 'Long-weekend sales (US).'],
            ['name' => 'Black Friday', 'starts_on' => $blackFriday->toDateString(), 'ends_on' => $blackFriday->toDateString(), 'description' => 'Major retail sales event; many promotions start earlier in the week.'],
            ['name' => 'Cyber Monday', 'starts_on' => $blackFriday->copy()->addDays(3)->toDateString(), 'ends_on' => $blackFriday->copy()->addDays(3)->toDateString(), 'description' => 'Online-focused sales event.'],
            ['name' => 'Holiday sales', 'starts_on' => "{$year}-12-01", 'ends_on' => "{$year}-12-24", 'description' => 'Holiday gift promotions; check shipping cut-off dates.'],
            ['name' => 'After-Christmas sales', 'starts_on' => "{$year}-12-26", 'ends_on' => "{$year}-12-31", 'description' => 'Year-end clearance.'],
        ];
    }
}
