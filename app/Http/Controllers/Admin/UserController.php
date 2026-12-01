<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()
            ->when($request->string('q')->toString(), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('email', 'like', "%{$t}%")))
            ->when($request->input('role'), fn ($q, $r) => $q->where('role', $r))
            ->withCount(['wishlistItems', 'wishlistItems as active_items_count' => fn ($q) => $q->where('status', 'active')])
            ->orderByDesc('created_at')
            ->paginate(25)->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role,
                'email_verified_at' => $u->email_verified_at?->toIso8601String(), 'created_at' => $u->created_at?->toIso8601String(),
                'last_login_at' => $u->last_login_at?->toIso8601String(),
                'wishlist_items_count' => $u->wishlist_items_count, 'active_items_count' => $u->active_items_count,
            ]);

        return Inertia::render('Admin/Users', [
            'users' => $users,
            'filters' => $request->only(['q', 'role']),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(['user', 'admin'])]]);
        if ($user->is($request->user()) && $data['role'] !== 'admin') {
            return back()->with('error', 'You cannot remove your own administrator role.');
        }
        $user->forceFill(['role' => $data['role']])->save();

        return back()->with('success', "{$user->name} is now ".($data['role'] === 'admin' ? 'an administrator' : 'a standard user').'.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot delete your own account from the admin area.');
        }
        $user->delete();

        return back()->with('success', 'User deleted along with their private data.');
    }
}
