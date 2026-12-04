<?php

namespace App\Services;

use App\Enums\Market;
use App\Models\AnalyticsEvent;
use App\Models\ProductVariant;
use Livewire\Livewire;
use Throwable;

/**
 * Shopper-journey events. Each one is saved in analytics_events for the admin Analytics page and,
 * when GA_MEASUREMENT_ID is set, also sent to Google Analytics 4 from the shopper's browser
 * (the store layout loads gtag and fires them).
 */
class Analytics
{
    /**
     * Events waiting for the next store page the shopper opens.
     */
    public const Queue = 'analytics.queue';

    /**
     * Records a shopper action and sends it to Google Analytics, for example
     * Analytics::track('add_to_cart', ['items' => [Analytics::item($variant)]]).
     * Never put names, emails, phone numbers or addresses in $properties.
     *
     * @param  array<string, mixed>  $properties
     * @param  bool  $nextPage  Send it to Google on the next page, for actions that end in a redirect.
     */
    public static function track(string $name, array $properties = [], bool $nextPage = false): void
    {
        self::trackAndReturnId($name, $properties, $nextPage);
    }

    /**
     * Like track(), returning the saved event's id so it can be replaced later.
     *
     * @param  array<string, mixed>  $properties
     */
    public static function trackAndReturnId(string $name, array $properties = [], bool $nextPage = false): ?int
    {
        $id = self::record($name, $properties);
        self::toGoogle($name, $properties, $nextPage);

        return $id;
    }

    /**
     * Records an event for the admin Analytics page only, such as page views, which Google counts itself.
     *
     * @param  array<string, mixed>  $properties
     */
    public static function record(string $name, array $properties = []): ?int
    {
        try {
            return AnalyticsEvent::query()->create([
                'name' => $name,
                'session_id' => session()->getId(),
                'locale' => app()->getLocale(),
                'properties' => $properties ?: null,
                'created_at' => now(),
            ])->id;
        } catch (Throwable $exception) {
            report($exception); // Analytics must never get in the way of shopping.

            return null;
        }
    }

    /**
     * A product option in Google Analytics' ecommerce "items" shape, priced in FCFA.
     *
     * @return array{item_id: string, item_name: string, item_variant: ?string, item_brand: ?string, item_category: ?string, price: int, quantity: int}
     */
    public static function item(ProductVariant $variant, int $quantity = 1): array
    {
        $variant->loadMissing('product.brand', 'product.category');
        $product = $variant->product;

        return [
            'item_id' => (string) ($variant->sku ?: $product->slug),
            'item_name' => (string) $product->translate('name', 'fr'),
            'item_variant' => $variant->displayLabel(),
            'item_brand' => $product->brand?->name,
            'item_category' => $product->category?->translate('name', 'fr'),
            'price' => (int) ($variant->priceFor(Market::current()) ?? 0),
            'quantity' => $quantity,
        ];
    }

    public static function googleEnabled(): bool
    {
        return filled(config('services.google_analytics.measurement_id'));
    }

    /**
     * Events queued for this page; the store layout prints them as gtag calls.
     *
     * @return array<int, array{name: string, params: array<string, mixed>}>
     */
    public static function drain(): array
    {
        return (array) session()->pull(self::Queue, []);
    }

    /**
     * A Livewire update sends the event straight to the browser; a full page load or a redirect
     * queues it for the store layout to print.
     *
     * @param  array<string, mixed>  $params
     */
    private static function toGoogle(string $name, array $params, bool $nextPage): void
    {
        if (! self::googleEnabled() || (app()->runningInConsole() && ! app()->runningUnitTests())) {
            return;
        }

        try {
            if (! $nextPage && Livewire::isLivewireRequest() && ($component = Livewire::current())) {
                $component->dispatch('analytics', name: $name, params: (object) $params);

                return;
            }

            session()->push(self::Queue, ['name' => $name, 'params' => $params]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
