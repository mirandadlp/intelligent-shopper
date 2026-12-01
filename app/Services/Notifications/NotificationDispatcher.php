<?php

namespace App\Services\Notifications;

use App\Mail\AlertMail;
use App\Models\AppNotification;
use App\Models\User;
use App\Models\WishlistItem;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;

/**
 * Single entry point for user alerts. Enforces:
 *  - per-user notification type preferences
 *  - deduplication (unique user_id + dedupe_key)
 *  - a per-item daily cap to avoid excessive alerts
 *  - immediate vs daily/weekly digest delivery and quiet hours for email
 */
class NotificationDispatcher
{
    public const MAX_PER_ITEM_PER_DAY = 3;

    public function notify(User $user, string $type, string $title, ?string $body, string $dedupeKey, ?WishlistItem $item = null,
        array $data = [], string $severity = 'info', ?string $actionUrl = null): ?AppNotification
    {
        $prefs = $user->preferences();
        if (! $prefs->wantsType($type)) {
            return null;
        }
        if (AppNotification::where('user_id', $user->id)->where('dedupe_key', $dedupeKey)->exists()) {
            return null;
        }
        if ($item && AppNotification::where('wishlist_item_id', $item->id)->where('created_at', '>=', now()->subDay())->count() >= self::MAX_PER_ITEM_PER_DAY) {
            return null;
        }

        $digest = $prefs->notification_mode !== 'immediate';
        try {
            $notification = AppNotification::create([
                'user_id' => $user->id,
                'wishlist_item_id' => $item?->id,
                'type' => $type,
                'title' => mb_substr($title, 0, 255),
                'body' => $body,
                'data' => $data,
                'action_url' => $actionUrl ?? ($item ? route('wishlist.show', $item, false) : null),
                'dedupe_key' => mb_substr($dedupeKey, 0, 191),
                'severity' => $severity,
                'pending_digest' => $prefs->notify_email && ($digest || $this->inQuietHours($user)),
                // In-app disabled: keep the record for dedupe/email, but mark it read so it is not surfaced as new.
                'read_at' => $prefs->notify_in_app ? null : now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null; // concurrent duplicate
        }

        if ($prefs->notify_email && ! $digest && ! $this->inQuietHours($user) && $user->hasVerifiedEmail()) {
            Mail::to($user)->queue(new AlertMail($user, collect([$notification])));
            $notification->forceFill(['emailed_at' => now()])->save();
        }

        return $notification;
    }

    public function inQuietHours(User $user, ?CarbonInterface $at = null): bool
    {
        $prefs = $user->preferences();
        if (! $prefs->quiet_hours_start || ! $prefs->quiet_hours_end) {
            return false;
        }
        $local = ($at ?? now())->copy()->setTimezone($prefs->timezone ?: 'UTC');
        $time = $local->format('H:i:s');
        $start = strlen($prefs->quiet_hours_start) === 5 ? $prefs->quiet_hours_start.':00' : $prefs->quiet_hours_start;
        $end = strlen($prefs->quiet_hours_end) === 5 ? $prefs->quiet_hours_end.':00' : $prefs->quiet_hours_end;

        return $start <= $end ? ($time >= $start && $time < $end) : ($time >= $start || $time < $end);
    }

    /** Send pending digest emails. $mode: daily_digest | weekly_digest | immediate (flush after quiet hours). */
    public function sendDigests(string $mode): int
    {
        $sent = 0;
        $userIds = AppNotification::where('pending_digest', true)->distinct()->pluck('user_id');
        foreach (User::whereIn('id', $userIds)->get() as $user) {
            $prefs = $user->preferences();
            if ($prefs->notification_mode !== $mode || ! $prefs->notify_email || $this->inQuietHours($user)) {
                continue;
            }
            $pending = AppNotification::where('user_id', $user->id)->where('pending_digest', true)->orderBy('created_at')->get();
            if ($pending->isEmpty()) {
                continue;
            }
            if ($user->hasVerifiedEmail()) {
                Mail::to($user)->queue(new AlertMail($user, $pending, $mode !== 'immediate'));
            }
            AppNotification::whereIn('id', $pending->pluck('id'))->update(['pending_digest' => false, 'emailed_at' => now()]);
            $prefs->forceFill(['last_digest_sent_at' => now()])->save();
            $sent++;
        }

        return $sent;
    }
}
