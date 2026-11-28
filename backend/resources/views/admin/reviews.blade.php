@extends('layouts.admin')

@section('title', 'Manage Reviews')

@section('styles')
@include('admin.partials.list-styles')
<style>
    .stars {
        color: var(--admin-warning);
        letter-spacing: 2px;
        font-size: 14px;
    }

    .stars .off {
        color: var(--admin-line);
    }

    .comment-cell {
        max-width: 380px;
        font-size: 13px;
        color: var(--admin-dark);
        line-height: 1.5;
    }

    .reply-box {
        margin-top: 8px;
        padding: 10px 12px;
        background: var(--admin-primary-soft);
        border: 1px solid var(--admin-line);
        border-radius: 10px;
        font-size: 12px;
        color: var(--admin-fg-muted);
        line-height: 1.5;
    }

    .reply-box b {
        display: block;
        color: var(--admin-primary-ink);
        margin-bottom: 3px;
    }

    .reply-form {
        display: flex;
        flex-direction: column;
        gap: 8px;
        margin-top: 8px;
    }

    .reply-form textarea {
        width: 100%;
        min-height: 70px;
        padding: 10px 12px;
        border: 1px solid var(--admin-line);
        border-radius: 10px;
        font-family: inherit;
        font-size: 13px;
        color: var(--admin-dark);
        background: var(--admin-bg);
        resize: vertical;
    }
</style>
@endsection

@section('content')
<div class="page-header">
    <div class="page-title">
        <h1>Reviews</h1>
        <p>Moderate what buyers published and answer the ones that are still waiting.</p>
    </div>
</div>

@include('admin.partials.flash')

<div class="stat-strip">
    <div class="stat-chip">
        <b>{{ number_format($totals['count']) }}</b>
        <span>Reviews</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($totals['pending']) }}</b>
        <span>Hidden</span>
    </div>
    <div class="stat-chip">
        <b>{{ number_format($totals['awaiting_reply']) }}</b>
        <span>Awaiting a reply</span>
    </div>
    <div class="stat-chip">
        <b>{{ $totals['average'] or '—' }}</b>
        <span>Average rating</span>
    </div>
</div>

<div class="data-card">
    <form method="GET" action="{{ route('admin.reviews') }}" class="filter-bar">
        <div class="filter-field">
            <label for="search">Search</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] }}"
                placeholder="Review text or product">
        </div>
        <div class="filter-field">
            <label for="moderation">State</label>
            <select id="moderation" name="moderation">
                <option value="">Everything</option>
                <option value="approved" @selected($filters['moderation']==='approved' )>Published</option>
                <option value="pending" @selected($filters['moderation']==='pending' )>Hidden</option>
                <option value="answered" @selected($filters['moderation']==='answered' )>Answered</option>
                <option value="unanswered" @selected($filters['moderation']==='unanswered' )>Unanswered</option>
            </select>
        </div>
        <div class="filter-field">
            <label for="rating">Rating</label>
            <select id="rating" name="rating">
                <option value="">Any</option>
                @for ($star = 5; $star >= 1; $star--)
                <option value="{{ $star }}" @selected((string) $filters['rating']===(string) $star )>{{ $star }} stars
                </option>
                @endfor
            </select>
        </div>
        <button type="submit" class="btn-primary-admin">Filter</button>
        <a href="{{ route('admin.reviews') }}" class="btn-ghost-admin" style="text-decoration:none;">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Rating</th>
                    <th>Product / buyer</th>
                    <th>Review</th>
                    <th>Published</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reviews as $review)
                <tr>
                    <td>
                        <span class="stars">{!! str_repeat('★', (int) $review->rating) .
                            '<span class="off">' . str_repeat('★', 5 - (int) $review->rating) . '</span>' !!}</span>
                    </td>
                    <td>
                        <div class="strong">{{ $review->product?->name ?? 'Product removed' }}</div>
                        <div class="muted">{{ $review->user?->name ?? 'Deleted buyer' }} ·
                            {{ $review->created_at->format('j M Y') }}
                        </div>
                    </td>
                    <td class="comment-cell">
                        {{ $review->comment ?: '— no text, rating only —' }}
                        @if ($review->reply)
                        <div class="reply-box">
                            <b>Reply {{ $review->replied_at?->diffForHumans() }}</b>
                            {{ $review->reply }}
                        </div>
                        @endif
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.reviews.approve', $review) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="is_approved" value="{{ $review->is_approved ? 0 : 1 }}">
                            <button type="submit" class="{{ $review->is_approved ? 'btn-ok-admin' : 'btn-warn-admin' }}">
                                {{ $review->is_approved ? 'Published' : 'Hidden' }}
                            </button>
                        </form>
                    </td>
                    <td>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <button type="button" class="btn-history"
                                onclick="openReply({{ $review->id }})">{{ $review->reply ? 'Edit reply' : 'Reply' }}</button>
                            <form method="POST" action="{{ route('admin.reviews.destroy', $review) }}"
                                onsubmit="return confirm('Delete this review permanently?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger-admin">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="empty-cell">No review matches this filter.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.partials.pager', ['items' => $reviews])
</div>

<div class="drawer-overlay" id="drawer-overlay" onclick="closeReply()"></div>
<div class="drawer" id="drawer">
    <div class="drawer-header">
        <h2 id="drawer-title">Reply</h2>
        <button class="drawer-close" onclick="closeReply()" aria-label="Close">&#10005;</button>
    </div>
    <div class="drawer-body">
        <div class="drawer-card" id="reply-context"></div>
        <form id="reply-form" method="POST" class="reply-form">
            @csrf
            @method('PATCH')
            <div class="field">
                <label for="reply">Your reply</label>
                <textarea id="reply" name="reply" maxlength="2000" required
                    placeholder="Answer the buyer, or thank them for the feedback."></textarea>
            </div>
            <button type="submit" class="btn-primary-admin" style="width:fit-content;">Save reply</button>
        </form>
    </div>
</div>

@php
$reviewRows = $reviews->getCollection()->keyBy('id')->map(fn ($review) => [
'id' => $review->id,
'product' => $review->product?->name ?? 'Product removed',
'buyer' => $review->user?->name ?? 'Deleted buyer',
'rating' => $review->rating,
'comment' => $review->comment,
'reply' => $review->reply,
])->all();
@endphp

<script>
    const reviews = @json($reviewRows);

    function openReply(id) {
        const review = reviews[id];
        if (!review) return;

        document.getElementById('drawer-title').textContent = review.buyer + ' on ' + review.product;
        document.getElementById('reply-context').innerHTML =
            '<div class="strong">' + '★'.repeat(review.rating) + '</div>' +
            '<div style="font-size:13px; margin-top:6px; line-height:1.5;">' + (review.comment || '—') + '</div>';
        document.getElementById('reply').value = review.reply ?? '';
        document.getElementById('reply-form').action = `/admin/reviews/${id}`;

        document.getElementById('drawer-overlay').classList.add('active');
        document.getElementById('drawer').classList.add('active');
    }

    function closeReply() {
        document.getElementById('drawer-overlay').classList.remove('active');
        document.getElementById('drawer').classList.remove('active');
    }
</script>
@endsection