<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Retailer;
use App\Models\SaleEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SaleEventController extends Controller
{
    public const TYPES = ['seasonal', 'retailer_promotion', 'brand_promotion', 'clearance'];

    public function index(Request $request): Response
    {
        $events = SaleEvent::with(['retailer:id,name', 'category:id,name'])->whereNull('user_id')
            ->when($request->input('type'), fn ($q, $t) => $q->where('type', $t))
            ->when(! $request->boolean('past'), fn ($q) => $q->where(fn ($w) => $w->where('ends_on', '>=', now()->toDateString())
                ->orWhere(fn ($x) => $x->whereNull('ends_on')->where('starts_on', '>=', now()->toDateString()))))
            ->orderBy('starts_on')
            ->paginate(25)->withQueryString()
            ->through(fn (SaleEvent $e) => [
                'id' => $e->id, 'name' => $e->name, 'type' => $e->type, 'is_confirmed' => $e->is_confirmed,
                'retailer_id' => $e->retailer_id, 'retailer' => $e->retailer?->name, 'category_id' => $e->category_id,
                'category' => $e->category?->name, 'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on?->toDateString(),
                'discount_summary' => $e->discount_summary, 'description' => $e->description, 'source_url' => $e->source_url, 'is_demo' => $e->is_demo,
            ]);

        return Inertia::render('Admin/SaleEvents', [
            'events' => $events,
            'filters' => $request->only(['type', 'past']),
            'types' => self::TYPES,
            'retailers' => Retailer::orderBy('name')->get(['id', 'name']),
            'categories' => Category::whereNull('parent_id')->orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(self::TYPES)],
            'is_confirmed' => ['boolean'],
            'retailer_id' => ['nullable', 'integer', 'exists:retailers,id', 'required_if:type,retailer_promotion'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'discount_summary' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'source_url' => ['nullable', 'url:http,https', 'max:1000'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        SaleEvent::create($this->validated($request) + ['user_id' => null]);

        return back()->with('success', 'Sale event created.');
    }

    public function update(Request $request, SaleEvent $event): RedirectResponse
    {
        abort_if($event->user_id !== null, 404);
        $event->update($this->validated($request));

        return back()->with('success', 'Sale event updated.');
    }

    public function destroy(SaleEvent $event): RedirectResponse
    {
        abort_if($event->user_id !== null, 404);
        $event->delete();

        return back()->with('success', 'Sale event deleted.');
    }
}
