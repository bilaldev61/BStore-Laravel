@extends('layouts.admin')

@section('title', 'Admin Dashboard')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }

    .stat-card {
        background: white;
        border: 1px solid var(--admin-line);
        padding: 25px;
        border-radius: 20px;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.02);
        display: flex;
        align-items: center;
        gap: 20px;
        transition: transform 0.3s ease, border-color .2s ease, box-shadow .2s ease;
        overflow: hidden;
    }

    .stat-card:hover {
        transform: translateY(-5px);
        border-color: #CBD5E1;
        box-shadow: 0 10px 24px rgba(15, 23, 42, .08);
    }

    .stat-icon {
        width: 60px;
        height: 60px;
        border-radius: 15px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
    }

    .icon-orders {
        background: #eceafe;
        color: #4f46e5;
    }

    .icon-users {
        background: #e0f6ea;
        color: #12a05c;
    }

    .icon-revenue {
        background: #fdf0d3;
        color: #d98a0b;
    }

    .icon-products {
        background: #ffe9e3;
        color: #ff5a36;
    }

    .icon-refunds {
        background: #f0f0ec;
        color: #51515e;
    }

    .stat-info {
        min-width: 0;
        flex: 1;
    }

    .stat-info h3 {
        font-size: clamp(18px, 2.5vw, 28px);
        color: var(--admin-dark);
        margin-bottom: 2px;
        word-wrap: break-word;
        overflow-wrap: break-word;
        line-height: 1.2;
        font-variant-numeric: tabular-nums;
    }

    .stat-info p {
        font-size: 14px;
        color: var(--admin-text-gray);
        font-weight: 500;
    }

    .stat-info small {
        display: block;
        font-size: 12px;
        color: var(--admin-text-gray);
        margin-top: 3px;
    }

    .charts-grid {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }

    .charts-grid--even {
        grid-template-columns: 1fr 1fr;
    }

    .chart-container {
        background: white;
        padding: 25px;
        border-radius: 20px;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        border: 1px solid var(--admin-line);
        min-width: 0;
    }

    .chart-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
        margin-bottom: 20px;
        flex-wrap: wrap;
    }

    .chart-header h2 {
        font-size: 18px;
        color: #15151c;
        font-weight: 600;
        margin: 0;
    }

    .chart-header .chart-sub {
        display: block;
        font-size: 12px;
        font-weight: 500;
        color: var(--admin-text-gray);
        margin-top: 3px;
    }

    .canvas-wrap {
        position: relative;
        height: 320px;
        width: 100%;
    }

    .canvas-wrap--tall {
        height: 350px;
    }

    .empty-note {
        display: flex;
        align-items: center;
        gap: 10px;
        background: var(--admin-bg);
        border: 1px dashed var(--admin-line);
        border-radius: 14px;
        padding: 22px;
        color: var(--admin-fg-muted);
        font-size: 14px;
        text-align: center;
        justify-content: center;
    }

    /* Time Range Selector */
    .time-selector {
        display: flex;
        gap: 5px;
        background: #f6f6f3;
        padding: 4px;
        border-radius: 10px;
    }

    .time-btn {
        padding: 6px 12px;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 600;
        color: #51515e;
        cursor: pointer;
        transition: all 0.2s;
        border: none;
        background: transparent;
        font-family: inherit;
    }

    .time-btn.active {
        background: white;
        color: #4f46e5;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
    }

    /* Needs-attention queue */
    .attention-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
        gap: 12px;
    }

    .attention-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 16px;
        border-radius: 14px;
        border: 1px solid var(--admin-line);
        background: var(--admin-bg);
        text-decoration: none;
        transition: .2s;
    }

    .attention-item:hover {
        border-color: var(--admin-primary);
        background: #fff;
        transform: translateY(-2px);
    }

    .attention-count {
        font-size: 22px;
        font-weight: 800;
        line-height: 1;
        font-variant-numeric: tabular-nums;
    }

    .attention-label {
        font-size: 12px;
        font-weight: 600;
        color: var(--admin-fg-muted);
    }

    .tone-warning .attention-count {
        color: var(--admin-warning-ink);
    }

    .tone-danger .attention-count {
        color: var(--admin-danger);
    }

    .tone-info .attention-count {
        color: var(--admin-info-ink);
    }

    .tone-warning {
        background: var(--admin-warning-soft);
    }

    .tone-danger {
        background: var(--admin-danger-soft);
    }

    .tone-info {
        background: var(--admin-info-soft);
    }

    /* Rating headline above the histogram */
    .rating-score {
        display: flex;
        align-items: baseline;
        gap: 8px;
    }

    .rating-score b {
        font-size: 30px;
        font-weight: 800;
        color: var(--admin-dark);
        font-variant-numeric: tabular-nums;
    }

    .rating-score span {
        font-size: 13px;
        color: var(--admin-text-gray);
    }

    .rank-list {
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .rank-list li {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        padding: 11px 0;
        border-bottom: 1px solid var(--admin-surface-2);
        font-size: 14px;
    }

    .rank-list li:last-child {
        border-bottom: none;
    }

    @media (max-width: 1024px) {

        .charts-grid,
        .charts-grid--even {
            grid-template-columns: 1fr;
        }
    }
</style>
@endsection

@section('content')
@php
$hasOrders = (int) $cards['orders_total'] > 0;

// Each queue row points at the screen that can clear it, so the panel is a
// starting point rather than a wall of numbers.
$queue = [
['key' => 'products_pending', 'label' => 'Products awaiting review', 'href' => route('admin.products', ['status' => 'pending']), 'tone' => 'warning'],
['key' => 'unpaid_orders', 'label' => 'Orders not yet paid', 'href' => route('admin.orders', ['payment_status' => 'pending']), 'tone' => 'warning'],
['key' => 'cancellations', 'label' => 'Cancellation requests', 'href' => route('admin.orders', ['cancel' => 'requested']), 'tone' => 'danger'],
['key' => 'refunds_pending', 'label' => 'Refunds to process', 'href' => route('admin.returns', ['status' => 'pending']), 'tone' => 'danger'],
['key' => 'out_of_stock', 'label' => 'Sold out variants', 'href' => route('admin.inventory', ['status' => 'out']), 'tone' => 'danger'],
['key' => 'low_stock', 'label' => 'Running low', 'href' => route('admin.inventory'), 'tone' => 'info'],
['key' => 'reviews_unapproved', 'label' => 'Reviews to moderate', 'href' => route('admin.reviews', ['moderation' => 'pending']), 'tone' => 'info'],
['key' => 'messages_new', 'label' => 'Unanswered enquiries', 'href' => route('admin.contact-messages', ['status' => 'new']), 'tone' => 'info'],
];
$waiting = array_values(array_filter($queue, fn(array $item) => (int) ($attention[$item['key']] ?? 0) > 0));
@endphp

<div class="page-header">
    <div class="page-title">
        <h1>Dashboard</h1>
        <p>
            {{ number_format($cards['orders_total']) }} orders ·
            {{ currency_symbol() }}{{ number_format($cards['revenue_total'], 2) }} collected ·
            revenue counts paid orders only.
        </p>
    </div>
    <div style="display:flex; gap:10px;">
        <a href="{{ route('admin.orders') }}" class="btn-ghost-admin" style="text-decoration:none;">Orders</a>
        <a href="{{ route('admin.products.create') }}" class="btn-primary-admin" style="text-decoration:none;">Add product</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon icon-revenue">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="12" y1="1" x2="12" y2="23"></line>
                <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
            </svg>
        </div>
        <div class="stat-info">
            <h3>{{ currency_symbol() }}{{ number_format($cards['revenue_total'], 2) }}</h3>
            <p>Total Revenue</p>
            <small>{{ currency_symbol() }}{{ number_format($cards['revenue_30_days'], 2) }} in the last 30 days</small>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon icon-revenue">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline>
                <polyline points="17 6 23 6 23 12"></polyline>
            </svg>
        </div>
        <div class="stat-info">
            <h3>{{ currency_symbol() }}{{ number_format($cards['aov_total'], 2) }}</h3>
            <p>Average Order Value</p>
            <small>{{ currency_symbol() }}{{ number_format($cards['aov_30_days'], 2) }} over 30 days</small>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon icon-orders">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                <line x1="3" y1="6" x2="21" y2="6"></line>
                <path d="M16 10a4 4 0 0 1-8 0"></path>
            </svg>
        </div>
        <div class="stat-info">
            <h3>{{ number_format($cards['orders_total']) }}</h3>
            <p>Orders</p>
            <small>{{ number_format($cards['orders_today']) }} placed today</small>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon icon-orders">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                <line x1="12" y1="22.08" x2="12" y2="12"></line>
            </svg>
        </div>
        <div class="stat-info">
            <h3>{{ number_format($cards['units_sold_total']) }}</h3>
            <p>Units Sold</p>
            <small>on paid orders</small>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon icon-users">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                <circle cx="9" cy="7" r="4"></circle>
                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
            </svg>
        </div>
        <div class="stat-info">
            <h3>{{ number_format($cards['customers_total']) }}</h3>
            <p>Customers</p>
            <small>{{ number_format($cards['new_customers_30_days']) }} new in 30 days ·
                {{ number_format($cards['returning_customers']) }} repeat</small>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon icon-products">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20.59 13.41 12 22l-9-9V3h10l7.59 7.59a2 2 0 0 1 0 2.82z"></path>
                <line x1="7" y1="7" x2="7.01" y2="7"></line>
            </svg>
        </div>
        <div class="stat-info">
            <h3>{{ number_format($cards['products_total']) }}</h3>
            <p>Products</p>
            <small>{{ number_format($cards['products_pending']) }} awaiting review</small>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon icon-refunds">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M1 4v6h6"></path>
                <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
            </svg>
        </div>
        <div class="stat-info">
            <h3>{{ currency_symbol() }}{{ number_format($cards['inventory_value'], 2) }}</h3>
            <p>Stock Value</p>
            <small>{{ number_format($cards['inventory_units']) }} units on the shelf</small>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon icon-products">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                <line x1="12" y1="9" x2="12" y2="13"></line>
                <line x1="12" y1="17" x2="12.01" y2="17"></line>
            </svg>
        </div>
        <div class="stat-info">
            <h3>{{ number_format($cards['out_of_stock']) }}</h3>
            <p>Sold Out</p>
            <small>{{ number_format($cards['low_stock_variants']) }} running low</small>
        </div>
    </div>
</div>

<div class="chart-container" style="margin-bottom:20px;">
    <div class="chart-header">
        <h2>Needs attention
            <span class="chart-sub">Open work in the panels that can clear it.</span>
        </h2>
    </div>
    @if ($waiting === [])
    <p class="empty-note">Nothing is waiting on you. New orders, refunds and enquiries will show up here.</p>
    @else
    <div class="attention-grid">
        @foreach ($waiting as $item)
        <a class="attention-item tone-{{ $item['tone'] }}" href="{{ $item['href'] }}">
            <span class="attention-count">{{ number_format($attention[$item['key']]) }}</span>
            <span class="attention-label">{{ $item['label'] }}</span>
        </a>
        @endforeach
    </div>
    @endif
</div>

<div class="charts-grid">
    <div class="chart-container">
        <div class="chart-header">
            <h2>Revenue &amp; Order Volume
                <span class="chart-sub">Bars are orders in the window; the area is paid revenue.</span>
            </h2>
            <div class="time-selector">
                @foreach (['1D', '5D', '1M', '1Y'] as $option)
                <button type="button" class="time-btn {{ $option === $range ? 'active' : '' }}" data-range="{{ $option }}">
                    {{ $option }}
                </button>
                @endforeach
            </div>
        </div>
        <div class="canvas-wrap canvas-wrap--tall">
            <canvas id="revenueChart"></canvas>
        </div>
        <p class="empty-note" id="revenueEmpty" hidden>No paid orders in this range yet.</p>
    </div>

    <div class="chart-container">
        <div class="chart-header">
            <h2>Order Pipeline
                <span class="chart-sub">Where every order currently sits.</span>
            </h2>
        </div>
        @if ($cards['orders_total'] === 0)
        <p class="empty-note">No orders yet.</p>
        @else
        <div class="canvas-wrap canvas-wrap--tall">
            <canvas id="statusChart"></canvas>
        </div>
        @endif
    </div>
</div>

<div class="charts-grid charts-grid--even">
    <div class="chart-container">
        <div class="chart-header">
            <h2>Revenue by Category
                <span class="chart-sub">Paid orders, last 30 days.</span>
            </h2>
        </div>
        @if ($categorySales === [])
        <p class="empty-note">No category has sold anything in the last 30 days.</p>
        @else
        <div class="canvas-wrap">
            <canvas id="categoryChart"></canvas>
        </div>
        @endif
    </div>

    <div class="chart-container">
        <div class="chart-header">
            <h2>Top Product Sales
                <span class="chart-sub">Ranked by units shipped.</span>
            </h2>
        </div>
        @if ($topProducts === [])
        <p class="empty-note">No products have sold yet.</p>
        @else
        <div class="canvas-wrap">
            <canvas id="productSalesChart"></canvas>
        </div>
        @endif
    </div>
</div>

<div class="charts-grid charts-grid--even">
    <div class="chart-container">
        <div class="chart-header">
            <h2>Weekly Rhythm
                <span class="chart-sub">Paid revenue per weekday, last 90 days.</span>
            </h2>
        </div>
        @if ((float) array_sum(array_column($weeklyRhythm, 'revenue')) === 0.0)
        <p class="empty-note">Not enough history yet to show a weekday pattern.</p>
        @else
        <div class="canvas-wrap">
            <canvas id="weeklyChart"></canvas>
        </div>
        @endif
    </div>

    <div class="chart-container">
        <div class="chart-header">
            <h2>Customer Satisfaction</h2>
            @if ($ratings['total'] > 0)
            <div class="rating-score">
                <b>{{ number_format($ratings['average'], 1) }}</b>
                <span>average · {{ number_format($ratings['total']) }} reviews</span>
            </div>
            @endif
        </div>
        @if ($ratings['total'] === 0)
        <p class="empty-note">No reviews have been left yet.</p>
        @else
        <div class="canvas-wrap">
            <canvas id="ratingChart"></canvas>
        </div>
        @endif
    </div>
</div>

<div class="charts-grid charts-grid--even">
    <div class="chart-container">
        <div class="chart-header">
            <h2>Top Customers
                <span class="chart-sub">By what they have actually paid, last 90 days.</span>
            </h2>
            <a href="{{ route('admin.customers') }}" class="btn-ghost-admin" style="text-decoration:none;">All customers</a>
        </div>
        @if ($topCustomers === [])
        <p class="empty-note">No customers have bought anything yet.</p>
        @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Orders</th>
                        <th>Spent</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($topCustomers as $customer)
                    <tr>
                        <td>
                            <div class="strong">{{ $customer['name'] }}</div>
                            <div class="muted">{{ $customer['email'] }}</div>
                        </td>
                        <td>{{ number_format($customer['orders']) }}</td>
                        <td class="money">{{ currency_symbol() }}{{ number_format($customer['spent'], 2) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    <div class="chart-container">
        <div class="chart-header">
            <h2>Latest Orders</h2>
            <a href="{{ route('admin.orders') }}" class="btn-ghost-admin" style="text-decoration:none;">All orders</a>
        </div>
        @if ($recentOrders === [])
        <p class="empty-note">
            No orders yet. Run <code>php artisan migrate:fresh --seed</code> to load demo history.
        </p>
        @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Total</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentOrders as $order)
                    <tr>
                        <td>
                            <a class="strong" href="{{ route('admin.orders.show', $order['id']) }}">#{{ $order['order_number'] }}</a>
                            <div class="muted">
                                {{ \Illuminate\Support\Carbon::parse($order['created_at'])->format('M d, Y H:i') }}
                                · {{ number_format($order['items_count']) }} items
                            </div>
                        </td>
                        <td>
                            <div>{{ $order['customer']['name'] ?? 'Deleted account' }}</div>
                            <div class="muted">{{ $order['customer']['email'] ?? '' }}</div>
                        </td>
                        <td class="money">{{ currency_symbol() }}{{ number_format($order['grand_total'], 2) }}</td>
                        <td>
                            <span class="status-badge status-{{ $order['status'] }}">{{ ucfirst((string) $order['status']) }}</span>
                            @if ($order['payment_status'] !== 'paid')
                            <div style="margin-top:5px;">
                                <span class="status-badge status-{{ $order['payment_status'] }}">
                                    {{ ucfirst(str_replace('_', ' ', (string) $order['payment_status'])) }}
                                </span>
                            </div>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>
@endsection

@section('scripts')
{{--
    Pinned to a specific Chart.js release: an unpinned CDN URL can break every chart
    on the panel with a single upstream minor version change.
--}}
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof Chart === 'undefined') {
            console.error('Chart.js did not load; the dashboard charts are unavailable.');
            return;
        }

        const currencySymbol = @json(currency_symbol());
        const money = (value) => currencySymbol + Number(value).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
        const compact = (value) => value >= 1000 ?
            currencySymbol + (value / 1000).toFixed(1) + 'k' :
            money(value);

        const GRID = '#e4e4dd';
        const TICK = '#80808c';
        const BRAND = '#4f46e5';
        const PALETTE = ['#4f46e5', '#12a05c', '#d98a0b', '#ff5a36', '#e0364e', '#0e8fd1'];

        // window.myCharts is read by layouts/admin.blade.php, which forces a resize
        // while the sidebar animates so the canvases never keep their old width.
        window.myCharts = window.myCharts || [];
        const built = {};

        function draw(id, config) {
            const element = document.getElementById(id);
            if (!element) return null;

            if (built[id]) {
                built[id].destroy();
                window.myCharts = window.myCharts.filter((chart) => chart !== built[id]);
            }

            built[id] = new Chart(element, config);
            window.myCharts.push(built[id]);

            return built[id];
        }

        const tooltipBase = {
            backgroundColor: '#fff',
            titleColor: '#15151c',
            bodyColor: BRAND,
            bodyFont: {
                size: 13,
                weight: 'bold'
            },
            borderColor: GRID,
            borderWidth: 1,
            padding: 12,
            displayColors: false,
        };

        // Factories, not shared objects: Chart.js normalises the options it is handed,
        // so two charts must never point at the same scale config.
        const revenueAxis = () => ({
            beginAtZero: true,
            grid: {
                color: GRID,
                drawBorder: false
            },
            ticks: {
                color: TICK,
                font: {
                    size: 11
                },
                callback: (value) => compact(value)
            },
        });

        const categoryAxis = () => ({
            grid: {
                display: false
            },
            ticks: {
                color: TICK,
                font: {
                    size: 11
                },
                maxRotation: 0,
                autoSkip: true,
                maxTicksLimit: 12
            },
        });

        const hoverLine = {
            id: 'hoverLine',
            afterDraw: (chart) => {
                if (!chart.tooltip?._active?.length) return;

                const x = chart.tooltip._active[0].element.x;
                const yAxis = chart.scales.y;
                const ctx = chart.ctx;

                ctx.save();
                ctx.beginPath();
                ctx.setLineDash([5, 5]);
                ctx.lineWidth = 1;
                ctx.strokeStyle = GRID;
                ctx.moveTo(x, yAxis.top);
                ctx.lineTo(x, yAxis.bottom);
                ctx.stroke();
                ctx.restore();
            },
        };

        // --- Revenue and order volume, re-rendered by the range buttons ----------
        let series = @json($series);

        function renderRevenue() {
            const element = document.getElementById('revenueChart');
            if (!element) return;

            const gradient = element.getContext('2d').createLinearGradient(0, 0, 0, 340);
            gradient.addColorStop(0, 'rgba(79, 70, 229, 0.22)');
            gradient.addColorStop(1, 'rgba(79, 70, 229, 0)');

            draw('revenueChart', {
                data: {
                    labels: series.labels,
                    datasets: [{
                            type: 'line',
                            label: 'Revenue',
                            data: series.revenue,
                            borderColor: BRAND,
                            backgroundColor: gradient,
                            borderWidth: 3,
                            fill: true,
                            tension: 0.4,
                            pointRadius: series.labels.length > 31 ? 0 : 3,
                            pointHoverRadius: 6,
                            pointBackgroundColor: '#fff',
                            pointBorderColor: BRAND,
                            pointBorderWidth: 2,
                            yAxisID: 'y',
                            order: 1,
                        },
                        {
                            type: 'bar',
                            label: 'Orders',
                            data: series.orders,
                            backgroundColor: 'rgba(18, 160, 92, 0.18)',
                            borderColor: 'rgba(18, 160, 92, 0.55)',
                            borderWidth: 1,
                            borderRadius: 6,
                            barPercentage: 0.6,
                            categoryPercentage: 0.7,
                            yAxisID: 'y1',
                            order: 2,
                        },
                    ],
                },
                plugins: [hoverLine],
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        intersect: false,
                        mode: 'index'
                    },
                    plugins: {
                        legend: {
                            labels: {
                                color: TICK,
                                boxWidth: 10,
                                usePointStyle: true,
                                font: {
                                    size: 11
                                }
                            },
                        },
                        tooltip: Object.assign({}, tooltipBase, {
                            callbacks: {
                                label: (context) => context.dataset.label === 'Revenue' ?
                                    'Revenue: ' + money(context.parsed.y) :
                                    'Orders: ' + context.parsed.y,
                                afterBody: (items) => {
                                    const average = series.aov[items[0].dataIndex];

                                    return average > 0 ? ['Avg order: ' + money(average)] : [];
                                },
                            },
                        }),
                    },
                    scales: {
                        y: revenueAxis(),
                        y1: {
                            beginAtZero: true,
                            position: 'right',
                            grid: {
                                display: false
                            },
                            ticks: {
                                color: TICK,
                                font: {
                                    size: 11
                                },
                                precision: 0,
                                callback: (value) => (Number.isInteger(value) ? value : null),
                            },
                        },
                        x: categoryAxis(),
                    },
                },
            });

            const emptyNote = document.getElementById('revenueEmpty');

            if (emptyNote) {
                emptyNote.hidden = series.revenue.reduce((total, value) => total + value, 0) === 0;
            }
        }

        renderRevenue();

        document.querySelectorAll('.time-btn').forEach((button) => {
            button.addEventListener('click', function() {
                document.querySelectorAll('.time-btn').forEach((other) => other.classList.remove('active'));
                this.classList.add('active');

                const range = this.dataset.range;

                fetch(`{{ route('admin.dashboard.analytics') }}?range=${encodeURIComponent(range)}`)
                    .then((response) => (response.ok ? response.json() : Promise.reject(response.status)))
                    .then((result) => {
                        series = result;
                        renderRevenue();
                    })
                    .catch((error) => console.error('Could not load the', range, 'series:', error));
            });
        });

        // --- Order pipeline ----------------------------------------------------
        const statusRows = @json($statusBreakdown);
        const statusColors = {
            pending: '#d98a0b',
            confirmed: '#0e8fd1',
            processing: BRAND,
            shipped: '#ff5a36',
            delivered: '#12a05c',
            cancelled: '#e0364e',
            refunded: '#80808c',
        };

        draw('statusChart', {
            type: 'bar',
            data: {
                labels: statusRows.map((row) => row.status.charAt(0).toUpperCase() + row.status.slice(1)),
                datasets: [{
                    label: 'Orders',
                    data: statusRows.map((row) => row.count),
                    backgroundColor: statusRows.map((row) => statusColors[row.status] || GRID),
                    borderRadius: 6,
                    barPercentage: 0.7,
                }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: Object.assign({}, tooltipBase, {
                        callbacks: {
                            label: (context) => context.parsed.x + (context.parsed.x === 1 ? ' order' : ' orders'),
                        },
                    }),
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: {
                            color: GRID,
                            drawBorder: false
                        },
                        ticks: {
                            color: TICK,
                            font: {
                                size: 11
                            },
                            precision: 0
                        },
                    },
                    y: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            color: TICK,
                            font: {
                                size: 12
                            }
                        }
                    },
                },
            },
        });

        // --- Revenue split by category ----------------------------------------
        const categoryRows = @json($categorySales);

        draw('categoryChart', {
            type: 'doughnut',
            data: {
                labels: categoryRows.map((row) => row.label),
                datasets: [{
                    label: 'Revenue',
                    data: categoryRows.map((row) => row.revenue),
                    backgroundColor: categoryRows.map((row, index) => PALETTE[index % PALETTE.length]),
                    borderWidth: 2,
                    borderColor: '#fff',
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            padding: 16,
                            font: {
                                size: 12
                            },
                            color: '#51515e'
                        },
                    },
                    tooltip: Object.assign({}, tooltipBase, {
                        displayColors: true,
                        callbacks: {
                            label: (context) => {
                                const row = categoryRows[context.dataIndex];

                                return ' ' + row.label + ': ' + money(row.revenue) + ' (' + row.units + ' units)';
                            },
                        },
                    }),
                },
            },
        });

        // --- Best sellers ------------------------------------------------------
        const productRows = @json($topProducts);

        draw('productSalesChart', {
            type: 'bar',
            data: {
                labels: productRows.map((row) => row.label),
                datasets: [{
                    label: 'Units',
                    data: productRows.map((row) => row.units),
                    backgroundColor: 'rgba(79, 70, 229, 0.75)',
                    borderRadius: 6,
                    barPercentage: 0.7,
                }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: Object.assign({}, tooltipBase, {
                        callbacks: {
                            label: (context) => {
                                const row = productRows[context.dataIndex];

                                return row.units + ' units · ' + money(row.revenue);
                            },
                        },
                    }),
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: {
                            color: GRID,
                            drawBorder: false
                        },
                        ticks: {
                            color: TICK,
                            font: {
                                size: 11
                            },
                            precision: 0
                        },
                    },
                    y: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            color: TICK,
                            font: {
                                size: 11
                            },
                            callback: function(value) {
                                const label = this.getLabelForValue(value);

                                return label.length > 22 ? label.slice(0, 21) + '...' : label;
                            },
                        },
                    },
                },
            },
        });

        // --- Weekday pattern ---------------------------------------------------
        const weeklyRows = @json($weeklyRhythm);

        draw('weeklyChart', {
            type: 'bar',
            data: {
                labels: weeklyRows.map((row) => row.day),
                datasets: [{
                    label: 'Revenue',
                    data: weeklyRows.map((row) => row.revenue),
                    backgroundColor: 'rgba(79, 70, 229, 0.55)',
                    hoverBackgroundColor: BRAND,
                    borderRadius: 8,
                    barPercentage: 0.65,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: Object.assign({}, tooltipBase, {
                        callbacks: {
                            label: (context) => {
                                const row = weeklyRows[context.dataIndex];

                                return money(row.revenue) + ' from ' + row.orders + ' orders';
                            },
                        },
                    }),
                },
                scales: {
                    y: revenueAxis(),
                    x: Object.assign(categoryAxis(), {
                        ticks: {
                            color: TICK,
                            font: {
                                size: 12
                            }
                        }
                    }),
                },
            },
        });

        // --- Star histogram ----------------------------------------------------
        const ratingRows = @json($ratings['buckets']);
        const ratingColors = {
            5: '#12a05c',
            4: 'rgba(18, 160, 92, 0.55)',
            3: '#d98a0b',
            2: '#ff5a36',
            1: '#e0364e',
        };

        draw('ratingChart', {
            type: 'bar',
            data: {
                labels: ratingRows.map((row) => row.rating + ' star'),
                datasets: [{
                    label: 'Reviews',
                    data: ratingRows.map((row) => row.count),
                    backgroundColor: ratingRows.map((row) => ratingColors[row.rating] || GRID),
                    borderRadius: 6,
                    barPercentage: 0.7,
                }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: Object.assign({}, tooltipBase, {
                        callbacks: {
                            label: (context) => context.parsed.x + (context.parsed.x === 1 ? ' review' : ' reviews'),
                        },
                    }),
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: {
                            color: GRID,
                            drawBorder: false
                        },
                        ticks: {
                            color: TICK,
                            font: {
                                size: 11
                            },
                            precision: 0
                        },
                    },
                    y: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            color: TICK,
                            font: {
                                size: 12
                            }
                        }
                    },
                },
            },
        });

        // Keep the canvases in step with the animated sidebar and window resizes.
        const resizeObserver = new ResizeObserver(() => {
            window.myCharts.forEach((chart) => {
                chart.resize();
                chart.update('none');
            });
        });

        document.querySelectorAll('.chart-container').forEach((container) => resizeObserver.observe(container));
    });
</script>
@endsection