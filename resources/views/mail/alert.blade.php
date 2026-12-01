<x-mail::message>
# {{ $isDigest ? 'Your shopping intelligence digest' : 'Wishlist update' }}

Hi {{ $user->name }},

@foreach ($notifications as $n)
**{{ $n->title }}**
@if ($n->body)
{{ $n->body }}
@endif
@if ($n->action_url)
[View details]({{ url($n->action_url) }})
@endif

@endforeach

Prices and availability can change at any time. Cashback amounts are estimates and are not guaranteed.

<x-mail::button :url="route('notifications.settings')">
Notification settings
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
