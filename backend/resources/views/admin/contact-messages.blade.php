@extends('layouts.admin')

@section('title', 'Contact Messages')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .msg-body {
        max-width: 360px;
        font-size: 13px;
        color: var(--admin-dark);
        line-height: 1.5;
    }

    .msg-reply {
        margin-top: 8px;
        padding: 10px 12px;
        background: var(--admin-primary-soft);
        border: 1px solid var(--admin-line);
        border-radius: 10px;
        font-size: 12px;
        color: var(--admin-fg-muted);
        line-height: 1.5;
    }

    .msg-reply b {
        display: block;
        color: var(--admin-primary-ink);
        margin-bottom: 3px;
    }

    .status-badge {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        text-transform: capitalize;
    }

    .status-new {
        background: var(--admin-info-soft, #e8f1ff);
        color: var(--admin-info-ink, #1d4ed8);
    }

    .status-replied {
        background: var(--admin-success-soft, #e7f6ec);
        color: var(--admin-success-ink, #15803d);
    }

    .status-archived {
        background: var(--admin-line);
        color: var(--admin-fg-muted);
    }

    .reply-form {
        display: flex;
        flex-direction: column;
        gap: 8px;
        margin-top: 8px;
    }

    .reply-form textarea {
        width: 100%;
        min-height: 110px;
        padding: 10px 12px;
        border: 1px solid var(--admin-line);
        border-radius: 10px;
        font-family: inherit;
        font-size: 13px;
        color: var(--admin-dark);
        background: var(--admin-bg);
        resize: vertical;
    }

    .detail-row {
        display: flex;
        gap: 6px;
        font-size: 13px;
        margin-bottom: 6px;
    }

    .detail-row .k {
        color: var(--admin-fg-muted);
        min-width: 78px;
    }

    .detail-msg {
        white-space: pre-wrap;
        font-size: 13px;
        line-height: 1.6;
        color: var(--admin-dark);
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Contact Messages</h1>
        <p>Enquiries sent from the storefront contact form. Open one to read it and reply.</p>
    </div>
</div>

@include('admin.partials.flash')

<div class="stat-strip">
    <div class="stat-chip">
        <b>{{ number_format($totals['count']) }}</b>
        <span>Total</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($totals['new']) }}</b>
        <span>New</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($totals['replied']) }}</b>
        <span>Replied</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($totals['archived']) }}</b>
        <span>Archived</span>
    </div>
</div>

<div class="data-card">
    <form method="GET" action="{{ route('admin.contact-messages') }}" class="filter-bar">
        <div class="filter-field">
            <label for="search">Search</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] }}"
                placeholder="Name, email, subject or message">
        </div>
        <div class="filter-field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Everything</option>
                <option value="new" @selected($filters['status']==='new' )>New</option>
                <option value="replied" @selected($filters['status']==='replied' )>Replied</option>
                <option value="archived" @selected($filters['status']==='archived' )>Archived</option>
            </select>
        </div>
        <button type="submit" class="btn-primary-admin">Filter</button>
        <a href="{{ route('admin.contact-messages') }}" class="btn-ghost-admin" style="text-decoration:none;">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>From</th>
                    <th>Subject</th>
                    <th>Status</th>
                    <th>Received</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($messages as $message)
                <tr>
                    <td>
                        <div class="strong">{{ $message->name }}</div>
                        <div class="muted">{{ $message->email }}</div>
                        @if ($message->phone)
                        <div class="muted">{{ $message->phone }}</div>
                        @endif
                    </td>
                    <td class="msg-body">
                        <div class="strong">{{ $message->subject ?: '— no subject —' }}</div>
                    </td>
                    <td>
                        <span class="status-badge status-{{ $message->status->value }}">{{ $message->status->value }}</span>
                    </td>
                    <td class="muted">{{ $message->created_at->format('j M Y') }}</td>
                    <td>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <button type="button" class="btn-history"
                                onclick="openMessage({{ $message->id }})">View &amp; reply</button>
                            <form method="POST" action="{{ route('admin.contact-messages.destroy', $message) }}"
                                onsubmit="return confirm('Delete this message permanently?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger-admin">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="empty-cell">No message matches this filter.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.partials.pager', ['items' => $messages])
</div>

<div class="drawer-overlay" id="drawer-overlay" onclick="closeMessage()"></div>
<div class="drawer" id="drawer">
    <div class="drawer-header">
        <h2 id="drawer-title">Message</h2>
        <button class="drawer-close" onclick="closeMessage()" aria-label="Close">&#10005;</button>
    </div>
    <div class="drawer-body">
        <div class="drawer-card" id="message-context"></div>
        <form id="reply-form" method="POST" class="reply-form">
            @csrf
            @method('PATCH')
            <div class="field">
                <label for="reply">Your reply</label>
                <textarea id="reply" name="reply" maxlength="5000" required
                    placeholder="Write your answer. It is saved on this enquiry (use the buyer's email or phone above to send it)."></textarea>
            </div>
            <button type="submit" class="btn-primary-admin" style="width:fit-content;">Save reply</button>
        </form>
    </div>
</div>

@php
$rows = $messages->getCollection()->keyBy('id')->map(fn ($message) => [
'id' => $message->id,
'name' => $message->name,
'email' => $message->email,
'phone' => $message->phone,
'subject' => $message->subject,
'message' => $message->message,
'reply' => $message->reply,
'status' => $message->status->value,
'received' => $message->created_at->format('j M Y, H:i'),
'replier' => $message->repliedBy?->name,
'repliedAt' => $message->replied_at?->format('j M Y, H:i'),
])->all();
@endphp

<script>
    const messages = @json($rows);

    function esc(value) {
        return String(value ?? '').replace(/[&<>"]/g, (c) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;'
        } [c]));
    }

    function detailRow(key, value) {
        if (!value) return '';
        return '<div class="detail-row"><span class="k">' + key + '</span><span>' + esc(value) + '</span></div>';
    }

    function openMessage(id) {
        const m = messages[id];
        if (!m) return;

        document.getElementById('drawer-title').textContent = m.name;

        let html = detailRow('Email', m.email) + detailRow('Phone', m.phone) +
            detailRow('Subject', m.subject) + detailRow('Received', m.received);
        html += '<div style="margin-top:10px;"><span class="k" style="color:var(--admin-fg-muted);font-size:12px;">Message</span>' +
            '<div class="detail-msg">' + esc(m.message) + '</div></div>';
        if (m.reply) {
            html += '<div class="msg-reply" style="margin-top:12px;"><b>Replied by ' +
                esc(m.replier || 'staff') + ' · ' + esc(m.repliedAt || '') + '</b>' + esc(m.reply) + '</div>';
        }
        document.getElementById('message-context').innerHTML = html;

        document.getElementById('reply').value = m.reply ?? '';
        document.getElementById('reply-form').action = `/admin/contact-messages/${id}`;

        document.getElementById('drawer-overlay').classList.add('active');
        document.getElementById('drawer').classList.add('active');
    }

    function closeMessage() {
        document.getElementById('drawer-overlay').classList.remove('active');
        document.getElementById('drawer').classList.remove('active');
    }
</script>
@endsection