<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Services\AdminDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard widgets for the Blade admin panel.
 *
 * Every aggregate lives in AdminDashboardService, which the JSON API reads from the
 * same methods, so the panel and the API can never drift apart on what "revenue"
 * counts. This class only resolves the requested time range and hands the view
 * buckets that are ready to render.
 */
class AdminWebDashboardController extends Controller
{
    /** A default range matching the `5D` button the view renders as active. */
    private const DEFAULT_RANGE = '5D';

    /** The ranges the time-selector buttons offer; anything else falls back. */
    private const RANGES = ['1D', '5D', '1M', '1Y'];

    public function index(Request $request, AdminDashboardService $dashboard): View
    {
        $range = $this->resolveRange($request->query('range'));

        return view('admin.dashboard', [
            'range' => $range,
            'cards' => $dashboard->cards(),
            'series' => $dashboard->rangeSeries($range),
            'statusBreakdown' => $dashboard->orderStatusBreakdown(),
            'categorySales' => $dashboard->salesByCategory(),
            'weeklyRhythm' => $dashboard->weeklyRhythm(),
            'topProducts' => $dashboard->topProducts(),
            'topCustomers' => $dashboard->topCustomers(),
            'ratings' => $dashboard->ratingDistribution(),
            'attention' => $dashboard->attentionQueue(),
            'recentOrders' => $dashboard->recentOrders(),
        ]);
    }

    /**
     * JSON twin of the chart data, called by the panel's time-range buttons.
     *
     * @return array{labels: list<string>, revenue: list<float>, orders: list<int>, aov: list<float>}
     */
    public function analytics(Request $request, AdminDashboardService $dashboard): JsonResponse
    {
        return response()->json($dashboard->rangeSeries($this->resolveRange($request->query('range'))));
    }

    /**
     * Unknown or missing ranges fall back to the default rather than reaching the
     * query layer with arbitrary user input.
     */
    private function resolveRange(mixed $range): string
    {
        return in_array($range, self::RANGES, true) ? $range : self::DEFAULT_RANGE;
    }
}
