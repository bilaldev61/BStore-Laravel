@extends('layouts.admin')

@section('title', 'Order Auto-delete')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .setting-note {
        font-size: 13px;
        color: var(--admin-fg-muted);
        line-height: 1.6;
        margin: 0 0 18px;
    }

    .switch-field {
        display: flex;
        align-items: center;
        gap: 10px;
        padding-bottom: 26px;
        font-size: 14px;
        font-weight: 600;
        color: var(--admin-dark);
    }

    .switch-field input {
        width: 18px;
        height: 18px;
        accent-color: var(--admin-primary);
    }

    .hint-list {
        margin: 0;
        padding-left: 18px;
        font-size: 13px;
        color: var(--admin-fg-muted);
        line-height: 1.8;
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Order Auto-delete</h1>
        <p>Clears stale orders so the pipeline and dashboards stay accurate.</p>
    </div>
</div>

@include('admin.partials.flash')

<div class="stat-strip">
    <div class="stat-chip">
        <b>{{ $settings['enabled'] ? 'On' : 'Off' }}</b>
        <span>Scheduled purge</span>
    </div>
    <div class="stat-chip">
        <b>{{ $settings['days'] }}</b>
        <span>Retention (days)</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($impact['older']) }}</b>
        <span>Match right now</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($impact['total']) }}</b>
        <span>Orders in total</span>
    </div>
</div>

<div class="form-card">
    <h3>Rules</h3>
    <p class="setting-note">
        Orders older than the retention window whose status is listed here are removed when the nightly
        schedule runs. Comma-separate more than one status.
    </p>

    <form method="POST" action="{{ route('admin.settings.auto-delete.save') }}" class="form-grid">
        @csrf
        @method('PATCH')
        <div class="switch-field">
            <input type="checkbox" id="enabled" name="enabled" value="1" @checked($settings['enabled'])>
            <label for="enabled" style="text-transform:none; letter-spacing:0; font-size:14px;">Enabled</label>
        </div>
        <div class="field">
            <label for="days">Delete orders older than (days)</label>
            <input type="number" id="days" name="days" value="{{ $settings['days'] }}" min="1" max="3650" required>
        </div>
        <div class="field">
            <label for="statuses">Statuses</label>
            <input type="text" id="statuses" name="statuses" value="{{ $settings['statuses'] }}" maxlength="255"
                required placeholder="cancelled, pending">
        </div>
        <div class="field-actions">
            <button type="submit" class="btn-primary-admin">Save rules</button>
        </div>
    </form>
</div>

<div class="form-card">
    <h3>Run it now</h3>
    <p class="setting-note">
        Executes the same command the schedule would, immediately.
        <strong>{{ number_format($impact['older']) }}</strong> order(s) currently match.
    </p>
    <ul class="hint-list">
        <li>Only the statuses listed above are touched - a paid, in-flight order is never removed.</li>
        <li>Related items, shipments and history rows go with the order.</li>
    </ul>
    <form method="POST" action="{{ route('admin.settings.auto-delete.run') }}" style="margin-top:16px;"
        onsubmit="return confirm('Delete every order that matches these rules?');">
        @csrf
        <button type="submit" class="btn-danger-admin" style="padding:9px 15px;">Run the purge</button>
    </form>
</div>
@endsection