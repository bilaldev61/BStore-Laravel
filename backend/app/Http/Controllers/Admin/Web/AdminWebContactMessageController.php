<?php

namespace App\Http\Controllers\Admin\Web;

use App\Enums\ContactMessageStatus;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Contact Messages screen of the Blade admin panel.
 *
 * Shows the enquiries the storefront contact form collects and lets an admin answer
 * one — the reply is stored on the message and the thread is marked replied.
 */
class AdminWebContactMessageController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->value();
        $status = $request->string('status')->value();

        $messages = ContactMessage::query()
            ->with('repliedBy:id,name')
            ->when(
                in_array($status, array_column(ContactMessageStatus::cases(), 'value'), true),
                fn($query) => $query->where('status', $status),
            )
            ->when($search !== '', fn($query) => $query->where(
                fn($inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%"),
            ))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.contact-messages', [
            'messages' => $messages,
            'filters' => ['search' => $search, 'status' => $status],
            'totals' => [
                'count' => ContactMessage::query()->count(),
                'new' => ContactMessage::query()->where('status', ContactMessageStatus::New)->count(),
                'replied' => ContactMessage::query()->where('status', ContactMessageStatus::Replied)->count(),
                'archived' => ContactMessage::query()->where('status', ContactMessageStatus::Archived)->count(),
            ],
        ]);
    }

    public function reply(Request $request, ContactMessage $contactMessage): RedirectResponse
    {
        $payload = $request->validate([
            'reply' => ['required', 'string', 'max:5000'],
        ]);

        $contactMessage->update([
            'reply' => $payload['reply'],
            'status' => ContactMessageStatus::Replied,
            'replied_at' => now(),
            'replied_by_user_id' => $request->user()->id,
        ]);

        return back()->with('status', "Reply saved for {$contactMessage->name}.");
    }

    public function updateStatus(Request $request, ContactMessage $contactMessage): RedirectResponse
    {
        $payload = $request->validate([
            'status' => ['required', new \Illuminate\Validation\Rules\Enum(ContactMessageStatus::class)],
        ]);

        $contactMessage->update(['status' => $payload['status']]);

        return back()->with('status', 'Message updated.');
    }

    public function destroy(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->delete();

        return back()->with('status', 'Message deleted.');
    }
}
