<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\ProductReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reviews screen of the Blade admin panel.
 *
 * Moderates the product reviews the storefront writes and adds the reply thread
 * the panel shows, which buyers and stores use to answer them.
 */
class AdminWebReviewController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->value();
        $moderation = $request->string('moderation')->value();

        $reviews = ProductReview::query()
            ->with(['product:id,name,slug', 'user:id,name,email'])
            ->when($moderation === 'approved', fn($query) => $query->where('is_approved', true))
            ->when($moderation === 'pending', fn($query) => $query->where('is_approved', false))
            ->when($moderation === 'answered', fn($query) => $query->whereNotNull('reply'))
            ->when($moderation === 'unanswered', fn($query) => $query->whereNull('reply'))
            ->when($request->filled('rating'), fn($query) => $query->where('rating', $request->integer('rating')))
            ->when($search !== '', fn($query) => $query->where(
                fn($inner) => $inner
                    ->where('comment', 'like', "%{$search}%")
                    ->orWhereHas('product', fn($p) => $p->where('name', 'like', "%{$search}%")),
            ))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.reviews', [
            'reviews' => $reviews,
            'filters' => ['search' => $search, 'moderation' => $moderation, 'rating' => $request->string('rating')->value()],
            'totals' => [
                'count' => ProductReview::query()->count(),
                'pending' => ProductReview::query()->where('is_approved', false)->count(),
                'awaiting_reply' => ProductReview::query()->where('is_approved', true)->whereNull('reply')->count(),
                'average' => round((float) ProductReview::query()->avg('rating'), 2),
            ],
        ]);
    }

    public function approve(Request $request, ProductReview $review): RedirectResponse
    {
        $review->update(['is_approved' => $request->boolean('is_approved')]);

        return back()->with('status', $review->is_approved
            ? "The review of “{$review->product?->name}” is published."
            : "The review of “{$review->product?->name}” is hidden.");
    }

    public function reply(Request $request, ProductReview $review): RedirectResponse
    {
        $payload = $request->validate(['reply' => ['required', 'string', 'max:2000']]);

        $review->update([
            'reply' => $payload['reply'],
            'replied_at' => now(),
            'replied_by_user_id' => $request->user()->id,
        ]);

        return back()->with('status', 'Reply saved.');
    }

    public function destroy(ProductReview $review): RedirectResponse
    {
        $review->delete();

        return back()->with('status', 'Review deleted.');
    }
}
