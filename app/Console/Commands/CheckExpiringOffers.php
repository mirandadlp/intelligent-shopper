<?php

namespace App\Console\Commands;

use App\Models\CashbackOffer;
use App\Models\PromotionalCode;
use App\Models\RetailerOffer;
use App\Models\SaleEvent;
use App\Models\SaleEventSubscription;
use App\Models\WishlistItem;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Console\Command;

/**
 * Daily housekeeping: expire stale codes/offers and notify about expiring promotions,
 * upcoming subscribed sale events and approaching purchase deadlines.
 */
class CheckExpiringOffers extends Command
{
    protected $signature = 'offers:check-expiring';

    protected $description = 'Expire stale offers and send expiring-promotion, upcoming-sale and deadline alerts';

    public function handle(NotificationDispatcher $notifier): int
    {
        $expiredCodes = PromotionalCode::whereNotNull('expires_at')->where('expires_at', '<', now())
            ->where('verification_status', '!=', 'expired')->update(['verification_status' => 'expired']);
        CashbackOffer::whereNotNull('expires_at')->where('expires_at', '<', now())
            ->where('verification_status', '!=', 'expired')->update(['verification_status' => 'expired']);
        RetailerOffer::whereNotNull('expires_at')->where('expires_at', '<', now())
            ->where('verification_status', '!=', 'expired')->update(['verification_status' => 'expired']);

        $sent = 0;
        $items = WishlistItem::with(['user', 'product'])->where('status', 'active')->get();

        // Expiring promotional codes relevant to wishlist items (next 48 hours)
        $expiring = PromotionalCode::usable()->whereNotNull('expires_at')->where('expires_at', '<=', now()->addHours(48))->with('retailer')->get();
        foreach ($items as $item) {
            $retailerIds = $item->product->offers()->pluck('retailer_id')->all();
            foreach ($expiring->whereIn('retailer_id', $retailerIds) as $code) {
                $sent += (int) (bool) $notifier->notify($item->user, 'expiring_promotion',
                    "Code {$code->code} expires soon",
                    "{$code->describeDiscount()} at {$code->retailer->name} for items like {$item->product->name} — expires {$code->expires_at->diffForHumans()}.",
                    "expiring:{$item->user_id}:{$code->id}", $item, [], 'warning');
            }

            // Desired purchase deadline within 3 days
            if ($item->desired_purchase_date && $item->desired_purchase_date->between(now()->startOfDay(), now()->addDays(3))) {
                $sent += (int) (bool) $notifier->notify($item->user, 'purchase_deadline',
                    "Purchase deadline approaching: {$item->product->name}",
                    'Your desired purchase date is '.$item->desired_purchase_date->toFormattedDateString().'.'
                        .($item->best_checkout_price ? ' Best current checkout price: '.$item->currency.' '.number_format((float) $item->best_checkout_price, 2).'.' : ''),
                    "deadline:{$item->id}:".$item->desired_purchase_date->toDateString(), $item, [], 'warning');
            }
        }

        // Upcoming sale events for subscribers
        foreach (SaleEventSubscription::with(['user', 'saleEvent', 'retailer', 'category'])->get() as $sub) {
            $events = SaleEvent::whereNull('user_id')
                ->whereBetween('starts_on', [now()->startOfDay(), now()->addDays($sub->notify_days_before)->endOfDay()])
                ->when($sub->sale_event_id, fn ($q) => $q->whereKey($sub->sale_event_id))
                ->when($sub->retailer_id, fn ($q) => $q->where('retailer_id', $sub->retailer_id))
                ->when($sub->category_id, fn ($q) => $q->where('category_id', $sub->category_id))
                ->get();
            foreach ($events as $event) {
                $sent += (int) (bool) $notifier->notify($sub->user, 'upcoming_sale',
                    "Upcoming: {$event->name}",
                    'Starts '.$event->starts_on->toFormattedDateString().($event->is_confirmed ? ' (confirmed by the retailer).' : ' (general seasonal event — participation varies).')
                        .($event->discount_summary ? ' '.$event->discount_summary : ''),
                    "sale:{$event->id}", null, [], 'info', route('calendar.index', [], false));
            }
        }

        $this->info("Expired {$expiredCodes} code(s); created {$sent} notification(s).");

        return self::SUCCESS;
    }
}
