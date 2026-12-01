<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Retailer;
use App\Models\SaleEvent;
use App\Models\SaleEventSubscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class SaleCalendarController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        try {
            $month = Carbon::parse($request->input('month', now()->format('Y-m')).'-01')->startOfMonth();
        } catch (\Throwable) {
            $month = now()->startOfMonth();
        }
        $gridStart = $month->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $events = SaleEvent::visibleTo($user)->with(['retailer:id,name', 'category:id,name', 'wishlistItem.product:id,name'])
            ->where('starts_on', '<=', $gridEnd)
            ->where(fn ($q) => $q->whereNull('ends_on')->where('starts_on', '>=', $gridStart)->orWhere('ends_on', '>=', $gridStart))
            ->orderBy('starts_on')->get();

        // Desired purchase dates from the wishlist appear as personal deadlines
        $deadlines = $user->wishlistItems()->with('product:id,name')->whereNotNull('desired_purchase_date')
            ->where('status', 'active')->whereBetween('desired_purchase_date', [$gridStart, $gridEnd])->get()
            ->map(fn ($i) => ['id' => 'item-'.$i->id, 'name' => 'Buy by: '.$i->product->name, 'type' => 'user_deadline', 'is_confirmed' => true,
                'starts_on' => $i->desired_purchase_date->toDateString(), 'ends_on' => null, 'item_id' => $i->id, 'readonly' => true]);

        return Inertia::render('Calendar/Index', [
            'month' => $month->format('Y-m'),
            'events' => $events->map(fn ($e) => [
                'id' => $e->id, 'name' => $e->name, 'type' => $e->type, 'is_confirmed' => $e->is_confirmed,
                'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on?->toDateString(),
                'retailer' => $e->retailer?->name, 'retailer_id' => $e->retailer_id, 'category' => $e->category?->name,
                'discount_summary' => $e->discount_summary, 'description' => $e->description, 'source_url' => $e->source_url,
                'is_personal' => $e->user_id === $user->id, 'is_demo' => $e->is_demo,
            ])->concat($deadlines)->values(),
            'upcoming' => SaleEvent::visibleTo($user)->with('retailer:id,name')->where('starts_on', '>=', now()->toDateString())
                ->orderBy('starts_on')->limit(12)->get()->map(fn ($e) => [
                    'id' => $e->id, 'name' => $e->name, 'type' => $e->type, 'is_confirmed' => $e->is_confirmed,
                    'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on?->toDateString(), 'retailer' => $e->retailer?->name,
                    'is_demo' => $e->is_demo,
                ]),
            'subscriptions' => SaleEventSubscription::with(['saleEvent:id,name', 'retailer:id,name', 'category:id,name'])
                ->where('user_id', $user->id)->get()->map(fn ($s) => [
                    'id' => $s->id, 'event' => $s->saleEvent?->name, 'retailer' => $s->retailer?->name, 'category' => $s->category?->name,
                    'notify_days_before' => $s->notify_days_before,
                ]),
            'retailers' => Retailer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => Category::whereNull('parent_id')->orderBy('sort_order')->get(['id', 'name']),
            'items' => $user->wishlistItems()->with('product:id,name')->where('status', 'active')->get()
                ->map(fn ($i) => ['id' => $i->id, 'name' => $i->product->name]),
        ]);
    }

    public function storeDeadline(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'starts_on' => ['required', 'date'],
            'wishlist_item_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        if (! empty($data['wishlist_item_id'])) {
            abort_unless($user->wishlistItems()->whereKey($data['wishlist_item_id'])->exists(), 403);
        }
        SaleEvent::create($data + ['user_id' => $user->id, 'type' => 'user_deadline', 'is_confirmed' => true]);

        return back()->with('success', 'Deadline added to your calendar.');
    }

    public function destroyDeadline(Request $request, SaleEvent $event): RedirectResponse
    {
        abort_unless($event->user_id === $request->user()->id, 403);
        $event->delete();

        return back()->with('success', 'Deadline removed.');
    }

    public function subscribe(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sale_event_id' => ['nullable', 'integer', 'exists:sale_events,id'],
            'retailer_id' => ['nullable', 'integer', 'exists:retailers,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'notify_days_before' => ['nullable', 'integer', 'min:0', 'max:30'],
        ]);
        abort_if(empty($data['sale_event_id']) && empty($data['retailer_id']) && empty($data['category_id']), 422, 'Choose an event, retailer or category.');
        if (! empty($data['sale_event_id'])) {
            $event = SaleEvent::findOrFail($data['sale_event_id']);
            abort_unless($event->user_id === null || $event->user_id === $request->user()->id, 403);
        }
        SaleEventSubscription::firstOrCreate([
            'user_id' => $request->user()->id,
            'sale_event_id' => $data['sale_event_id'] ?? null,
            'retailer_id' => $data['retailer_id'] ?? null,
            'category_id' => $data['category_id'] ?? null,
        ], ['notify_days_before' => $data['notify_days_before'] ?? 2]);

        return back()->with('success', 'You will be alerted before matching sale events.');
    }

    public function unsubscribe(Request $request, SaleEventSubscription $subscription): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);
        $subscription->delete();

        return back()->with('success', 'Alert removed.');
    }
}
