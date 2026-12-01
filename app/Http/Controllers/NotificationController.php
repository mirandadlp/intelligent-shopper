<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $notifications = AppNotification::where('user_id', $user->id)
            ->when($request->input('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->latest()->paginate(30)->withQueryString();

        return Inertia::render('Notifications/Index', [
            'notifications' => $notifications->through(fn ($n) => $n->only(['id', 'type', 'title', 'body', 'severity', 'action_url', 'read_at', 'created_at', 'emailed_at'])),
            'types' => AppNotification::TYPES,
            'filters' => $request->only(['type', 'unread']),
        ]);
    }

    public function read(Request $request, AppNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);
        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return $notification->action_url && $request->boolean('follow') ? redirect($notification->action_url) : back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        AppNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }

    public function destroy(Request $request, AppNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);
        $notification->delete();

        return back();
    }
}
