<?php

namespace App\Http\Middleware;

use App\Services\Analytics;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts storefront page views for the admin Analytics page: full page loads of the public store
 * only, not the admin, Livewire updates, redirects, errors or the sitemap. Google Analytics counts
 * its own page views in the browser, so nothing is sent to Google here.
 */
class RecordPageView
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $request->isMethod('GET')
            || $response->getStatusCode() !== 200
            || $request->is('admin', 'admin/*', 'admin-language/*', 'livewire*', 'up', 'sitemap.xml', 'media/*')
            || $request->hasHeader('X-Livewire')
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return;
        }

        Analytics::record('page_view', [
            'path' => '/'.ltrim($request->path(), '/'),
            'route' => $request->route()?->getName(),
            'referrer' => self::referrerHost($request),
        ]);
    }

    /**
     * Where the visitor came from (google.com, facebook.com, wa.me…), ignoring links within the store.
     */
    private static function referrerHost(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

        if (! $host || $host === $request->getHost()) {
            return null;
        }

        return preg_replace('/^www\./', '', mb_strtolower($host));
    }
}
