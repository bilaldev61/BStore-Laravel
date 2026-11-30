<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Services\AdminNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON feed behind the bell in the admin top bar.
 *
 * The Blade layout renders the same payload server-side on first paint, so this
 * endpoint exists only to keep an already-open panel current while an operator works.
 * Both staff and administrators may poll it; the payload itself is filtered by role
 * inside AdminNotificationService.
 */
class AdminWebNotificationController extends Controller
{
    public function __construct(private readonly AdminNotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->notifications->summary($request->user()));
    }

    /**
     * Called when the bell is opened. Returns the now-empty summary so the browser can
     * clear the badge without a second round trip.
     */
    public function seen(Request $request): JsonResponse
    {
        $this->notifications->markSeen();

        return response()->json($this->notifications->summary($request->user()));
    }
}
