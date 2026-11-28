<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Public marketplace branding.
 *
 * The SPA reads the site name from here for the header, footer, and public pages.
 */
class SiteController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => ['name' => site_name()]]);
    }
}
