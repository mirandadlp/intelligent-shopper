<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OfferReport;
use App\Models\PromotionalCode;
use App\Models\RetailerOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->input('status', 'open');
        $reports = OfferReport::with(['user:id,name,email', 'reportable'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(25)->withQueryString()
            ->through(function (OfferReport $r) {
                $target = $r->reportable;
                $summary = match (true) {
                    $target instanceof PromotionalCode => [
                        'kind' => 'Promo code', 'label' => $target->code.' · '.$target->describeDiscount(),
                        'retailer' => $target->retailer?->name, 'url' => $target->source_url,
                    ],
                    $target instanceof RetailerOffer => [
                        'kind' => 'Offer', 'label' => ($target->product?->name ?? 'Product').' · '.$target->currency.' '.number_format((float) $target->price, 2),
                        'retailer' => $target->retailer?->name, 'url' => $target->retailerProduct?->url,
                    ],
                    default => ['kind' => 'Deleted item', 'label' => '—', 'retailer' => null, 'url' => null],
                };

                return [
                    'id' => $r->id, 'reason' => $r->reason, 'comment' => $r->comment, 'status' => $r->status,
                    'created_at' => $r->created_at?->toIso8601String(), 'user' => $r->user?->only(['id', 'name', 'email']),
                    'target' => $summary + ['verification_status' => $target?->verification_status, 'exists' => (bool) $target],
                ];
            });

        return Inertia::render('Admin/Reports', [
            'reports' => $reports,
            'filters' => ['status' => $status],
            'counts' => OfferReport::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function update(Request $request, OfferReport $report): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['resolved', 'dismissed', 'open'])],
            'verification_status' => ['nullable', Rule::in(['verified', 'expired', 'unavailable', 'unverified'])],
        ]);
        $report->update(['status' => $data['status']]);

        if (! empty($data['verification_status']) && $data['status'] === 'resolved' && $report->reportable) {
            $report->reportable->update(['verification_status' => $data['verification_status']]);
            // Close sibling reports about the same item
            OfferReport::where('reportable_type', $report->reportable_type)->where('reportable_id', $report->reportable_id)
                ->where('status', 'open')->update(['status' => 'resolved']);
        }

        return back()->with('success', 'Report '.$data['status'].'.');
    }
}
