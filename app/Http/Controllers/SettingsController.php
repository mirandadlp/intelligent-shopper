<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Product;
use App\Models\Retailer;
use App\Services\Deal\UserContext;
use App\Services\Monitoring\WishlistItemEvaluator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Settings/Index', [
            'tab' => $request->route('tab') ?? $request->input('tab', 'profile'),
            'mustVerifyEmail' => true,
            'status' => session('status'),
            'preferences' => $user->preferences()->toArray(),
            'retailers' => Retailer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'preferredRetailerIds' => $user->preferredRetailerIds(),
            'excludedRetailerIds' => $user->excludedRetailerIds(),
            'currencies' => config('currency.supported'),
            'frequencies' => array_keys(Product::FREQUENCIES),
            'notificationTypes' => AppNotification::TYPES,
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function updatePreferences(Request $request, WishlistItemEvaluator $evaluator): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['required', Rule::in(config('currency.supported'))],
            'country_code' => ['required', 'string', 'size:2', 'alpha'],
            'region' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 \-]+$/'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'tax_rate_override' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'memberships' => ['nullable', 'array'],
            'memberships.*' => ['integer', 'exists:retailers,id'],
            'first_time_customer_at' => ['nullable', 'array'],
            'first_time_customer_at.*' => ['integer', 'exists:retailers,id'],
            'default_monitoring_frequency' => ['required', Rule::in(array_keys(Product::FREQUENCIES))],
            'theme' => ['required', Rule::in(['light', 'dark', 'system'])],
            'wishlist_view' => ['nullable', Rule::in(['cards', 'table'])],
            'preferred_retailer_ids' => ['nullable', 'array'],
            'preferred_retailer_ids.*' => ['integer', 'exists:retailers,id'],
        ]);
        $user = $request->user();
        $data['country_code'] = strtoupper($data['country_code']);
        $prefs = $user->preferences();
        $prefs->fill(collect($data)->except('preferred_retailer_ids')->all())->save();

        if ($request->has('preferred_retailer_ids')) {
            $user->retailerPreferences()->wherePivot('preference', 'preferred')->detach();
            $user->retailerPreferences()->syncWithoutDetaching(collect($data['preferred_retailer_ids'] ?? [])
                ->mapWithKeys(fn ($id) => [$id => ['preference' => 'preferred']])->all());
        }

        $user->unsetRelation('preference');
        $context = UserContext::forUser($user);
        $user->wishlistItems()->where('status', 'active')->get()->each(fn ($item) => $evaluator->evaluate($item, $context));

        return back()->with('success', 'Shopping preferences saved.');
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'notification_mode' => ['required', Rule::in(['immediate', 'daily_digest', 'weekly_digest'])],
            'notify_in_app' => ['required', 'boolean'],
            'notify_email' => ['required', 'boolean'],
            'min_price_drop_pct' => ['required', 'numeric', 'min:0', 'max:90'],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_hours_start'],
            'timezone' => ['required', 'timezone:all'],
            'notification_types' => ['nullable', 'array'],
            'notification_types.*' => [Rule::in(array_keys(AppNotification::TYPES))],
        ]);
        $request->user()->preferences()->fill($data)->save();

        return back()->with('success', 'Notification preferences saved.');
    }
}
