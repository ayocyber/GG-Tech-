<?php

namespace App\Http\Controllers;

use App\Services\Analytics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Counts clicks on WhatsApp buttons for the admin Analytics page. The browser reports only the
 * page path and which button was used, never the message or the visitor's number.
 */
class WhatsAppClickController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $validated = $request->validate([
            'path' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', 'string', 'max:40', 'alpha_dash'],
        ]);

        Analytics::record('whatsapp_click', array_filter([
            'path' => '/'.ltrim((string) parse_url((string) ($validated['path'] ?? ''), PHP_URL_PATH), '/'),
            'source' => $validated['source'] ?? null,
        ]));

        return response()->noContent();
    }
}
