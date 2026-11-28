@extends('layouts.admin')

@section('title', 'Team & Access')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .avatar {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        background: var(--admin-primary-soft);
        color: var(--admin-primary-ink);
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 800;
        font-size: 14px;
        flex: 0 0 auto;
    }

    .lock-note {
        font-size: 13px;
        color: var(--admin-fg-muted);
        line-height: 1.6;
        margin: 0 0 16px;
    }

    .role-select {
        padding: 7px 10px;
        border: 1px solid #E2E8F0;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 600;
        color: #1E293B;
        background: #F8FAFC;
        font-family: inherit;
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Team &amp; access</h1>
        <p>{{ number_format($accounts->count()) }} account(s) can sign in to this panel.</p>
    </div>
</div>

@include('admin.partials.flash')

<div class="form-card">
    <h3>Add a panel account</h3>
    <p class="lock-note">
        Administrators get the full panel. Operations staff only reach Products, Inventory and Orders.
        A disabled account keeps its data but is refused at the sign-in form.
    </p>
    <form method="POST" action="{{ route('admin.accounts.store') }}" class="form-grid">
        @csrf
        <div class="field">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" required maxlength="255" placeholder="Admin staff">
        </div>
        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" required maxlength="255" placeholder="operator@example.com">
        </div>
        <div class="field">
            <label for="role">Role</label>
            <select id="role" name="role" required>
                <option value="staff" @selected(old('role', 'staff' )==='staff' )>Operations staff</option>
                <option value="admin" @selected(old('role')==='admin' )>Administrator</option>
            </select>
        </div>
        <div class="field"></div>
        <div class="field">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="field">
            <label for="password_confirmation">Confirm password</label>
            <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8"
                autocomplete="new-password">
        </div>
        <div class="field-actions">
            <button type="submit" class="btn-primary-admin">Create account</button>
        </div>
    </form>
</div>

<div class="data-card">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Account</th>
                    <th>Role</th>
                    <th>Joined</th>
                    <th>State</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($accounts as $admin)
                <tr>
                    <td>
                        <div style="display:flex; gap:12px; align-items:center;">
                            <span class="avatar">{{ mb_strtoupper(mb_substr($admin->name, 0, 1)) }}</span>
                            <div>
                                <div class="strong">{{ $admin->name }}
                                    @if ($admin->id === auth()->id())
                                    <span class="muted">(you)</span>
                                    @endif
                                </div>
                                <div class="muted">{{ $admin->email }}</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.accounts.role', $admin) }}" style="display:flex; gap:8px; align-items:center;">
                            @csrf
                            @method('PATCH')
                            <select name="role" class="role-select" aria-label="Role for {{ $admin->name }}"
                                @disabled($admin->id === auth()->id())>
                                <option value="staff" @selected($admin->role === \App\Enums\UserRole::Staff)>Operations staff</option>
                                <option value="admin" @selected($admin->role === \App\Enums\UserRole::Admin)>Administrator</option>
                            </select>
                            @if ($admin->id === auth()->id())
                            <span class="muted" title="You cannot change your own role.">Locked</span>
                            @else
                            <button type="submit" class="btn-ghost-admin">Save</button>
                            @endif
                        </form>
                    </td>
                    <td>{{ $admin->created_at->format('j M Y') }}</td>
                    <td>
                        <span class="status-badge status-{{ $admin->is_active ? 'approved' : 'inactive' }}">
                            {{ $admin->is_active ? 'Enabled' : 'Disabled' }}
                        </span>
                    </td>
                    <td>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <form method="POST" action="{{ route('admin.accounts.toggle', $admin) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="{{ $admin->is_active ? 'btn-warn-admin' : 'btn-ok-admin' }}">
                                    {{ $admin->is_active ? 'Disable' : 'Enable' }}
                                </button>
                            </form>

                            @if ($admin->id !== auth()->id())
                            <form method="POST" action="{{ route('admin.accounts.destroy', $admin) }}"
                                onsubmit="return confirm('Revoke the panel access of “{{ $admin->name }}”?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger-admin">Revoke</button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($accounts->isEmpty())
    <div class="empty-cell">No panel accounts yet. Add an administrator above before the panel becomes usable.</div>
    @endif
</div>

<p class="muted" style="margin-top:16px;">
    {{ $remaining }} other active administrator(s) besides the one you are signed in with. Revoking an account
    downgrades it to a customer rather than deleting it, so its own orders survive.
</p>
@endsection