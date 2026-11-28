@extends('layouts.admin')

@section('title', 'Currency')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .setting-note {
        font-size: 13px;
        color: var(--admin-fg-muted);
        line-height: 1.6;
        margin: 0 0 18px;
    }

    .symbol-preview {
        display: flex;
        align-items: center;
        gap: 10px;
        background: var(--admin-bg);
        border: 1px dashed var(--admin-line);
        border-radius: 12px;
        padding: 14px 16px;
        font-size: 14px;
        color: var(--admin-fg-muted);
    }

    .symbol-preview b {
        font-size: 20px;
        color: var(--admin-dark);
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Currency</h1>
        <p>The symbol and code every price on the storefront and in this panel is rendered with.</p>
    </div>
</div>

@include('admin.partials.flash')

<div class="stat-strip">
    <div class="stat-chip">
        <b>{{ number_format($prices['products']) }}</b>
        <span>Prices stored</span>
    </div>
    <div class="stat-chip">
        <b>{{ format_price($prices['lowest'], $currency['decimals']) }}</b>
        <span>Lowest</span>
    </div>
    <div class="stat-chip">
        <b>{{ format_price($prices['highest'], $currency['decimals']) }}</b>
        <span>Highest</span>
    </div>
    <div class="stat-chip">
        <b>{{ $currency['code'] }}</b>
        <span>Active code</span>
    </div>
</div>

<div class="form-card">
    <h3>Display settings</h3>
    <p class="setting-note">
        Amounts are stored as whole numbers, so changing the code here changes how they are read everywhere.
        It does not convert them - rescale the prices themselves if you switch to a different unit.
    </p>

    <form method="POST" action="{{ route('admin.currency.save') }}" class="form-grid">
        @csrf
        @method('PATCH')
        <div class="field">
            <label for="code">Currency code</label>
            <input type="text" id="code" name="code" value="{{ $currency['code'] }}" maxlength="3" required
                placeholder="USD" pattern="[A-Za-z]{3}">
        </div>
        <div class="field">
            <label for="symbol">Symbol</label>
            <input type="text" id="symbol" name="symbol" value="{{ $currency['symbol'] }}" maxlength="6" required
                placeholder="$">
        </div>
        <div class="field">
            <label for="decimals">Decimal places</label>
            <input type="number" id="decimals" name="decimals" value="{{ $currency['decimals'] }}" min="0" max="4"
                required>
        </div>
        <div class="field-actions">
            <button type="submit" class="btn-primary-admin">Save currency</button>
        </div>
    </form>

    <div class="symbol-preview" style="margin-top:18px;">
        <span>A price of 1299 renders as</span>
        <b>{{ number_format(1299, $currency['decimals']) }}{{ $currency['symbol'] }}</b>
    </div>
</div>
@endsection