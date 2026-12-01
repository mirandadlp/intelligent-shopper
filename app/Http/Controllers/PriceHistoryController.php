<?php

namespace App\Http\Controllers;

use App\Models\WishlistItem;
use App\Services\Deal\PriceStatistics;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PriceHistoryController extends Controller
{
    public const RANGES = ['7' => '7 days', '30' => '30 days', '90' => '90 days', '182' => '6 months', '365' => '1 year', '0' => 'All'];

    public function index(Request $request, PriceStatistics $statistics): Response
    {
        $user = $request->user();
        $items = WishlistItem::with('product.brand')->where('user_id', $user->id)->orderByDesc('created_at')->get();
        $selected = $request->integer('item') ? $items->firstWhere('id', $request->integer('item')) : $items->first();
        $range = (string) $request->input('range', '90');
        $range = array_key_exists($range, self::RANGES) ? $range : '90';
        $days = (int) $range ?: null;

        $data = null;
        if ($selected) {
            $product = $selected->product;
            $data = [
                'item' => Present::item($selected),
                'stats' => $statistics->forProduct($product, $days),
                'series' => $statistics->series($product, $days),
                'retailers' => $statistics->series($product, $days, true),
                'perRetailerStats' => $product->offers()->with('retailer')->get()->map(fn ($o) => [
                    'retailer' => $o->retailer->name,
                    'stats' => $statistics->forProduct($product, $days, $o->retailer_id),
                ])->values(),
            ];
        }

        return Inertia::render('PriceHistory/Index', [
            'items' => $items->map(fn ($i) => ['id' => $i->id, 'name' => $i->product->name, 'brand' => $i->product->brand?->name]),
            'selectedId' => $selected?->id,
            'range' => $range,
            'ranges' => self::RANGES,
            'data' => $data,
        ]);
    }
}
