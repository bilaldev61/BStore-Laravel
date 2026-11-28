<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Http\Resources\ContactMessageResource;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Public contact form endpoint. Guests and buyers post enquiries here; an admin
 * reads and answers them on the Contact Messages screen of the panel.
 */
class ContactController extends Controller
{
    public function store(StoreContactMessageRequest $request): JsonResponse
    {
        $message = ContactMessage::create($request->validated());

        return ContactMessageResource::make($message)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
