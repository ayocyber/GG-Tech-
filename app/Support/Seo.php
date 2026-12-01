<?php

namespace App\Support;

use App\Enums\Market;
use App\Http\Middleware\SetLocale;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Setting;
use Illuminate\Support\Str;

/**
 * Search engine details shared by the storefront pages: canonical and language URLs, and schema.org data.
 */
class Seo
{
    /**
     * The address of the current page in a given language, without filters or tracking parameters.
     */
    public static function urlFor(string $locale): string
    {
        $route = request()->route();

        if (! $route?->getName() || ! array_key_exists('locale', $route->originalParameters())) {
            return route('home', ['locale' => $locale]);
        }

        return route($route->getName(), [...$route->originalParameters(), 'locale' => $locale]);
    }

    public static function canonicalUrl(): string
    {
        return self::urlFor(app()->getLocale());
    }

    /**
     * Every language version of the current page, plus the default for other languages.
     *
     * @return array<string, string>
     */
    public static function alternateUrls(): array
    {
        $urls = collect(SetLocale::SUPPORTED)->mapWithKeys(fn (string $locale) => [$locale => self::urlFor($locale)])->all();

        return [...$urls, 'x-default' => $urls[config('app.locale')] ?? reset($urls)];
    }

    public static function openGraphLocale(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'fr' ? 'fr_FR' : 'en_US';
    }

    /**
     * A search snippet of at most 160 characters.
     */
    public static function description(?string ...$parts): string
    {
        $text = collect($parts)
            ->map(fn (?string $part) => trim(strip_tags((string) $part)))
            ->filter()
            ->map(fn (string $part) => Str::finish($part, '.'))
            ->implode(' ');

        return Str::limit(preg_replace('/\s+/', ' ', $text) ?? '', 157);
    }

    /**
     * The store as a local business, for the home page.
     *
     * @return array<string, mixed>
     */
    public static function storeSchema(): array
    {
        $headOffice = ShopLocation::listed()->first();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'ElectronicsStore',
            '@id' => url('/').'#store',
            'name' => 'GG-TECH (Great God Technology)',
            'url' => route('home', ['locale' => app()->getLocale()]),
            'logo' => asset('images/gg-tech-logo-full.png'),
            'image' => asset('images/gg-tech-logo-full.png'),
            'description' => __('Toners, printers, networking, computers and power equipment. Genuine products, fast delivery across Togo, free in-store pickup in Lomé.'),
            'telephone' => Setting::value('phone'),
            'email' => Setting::value('email'),
            'currenciesAccepted' => 'XOF',
            'paymentAccepted' => 'Cash, Mobile money, Credit card',
            'areaServed' => 'TG',
            'address' => $headOffice?->address ? [
                '@type' => 'PostalAddress',
                'streetAddress' => $headOffice->address,
                'addressLocality' => 'Lomé',
                'addressCountry' => 'TG',
            ] : null,
            'hasMap' => $headOffice?->mapsUrl,
            'sameAs' => array_values(array_filter([Setting::value('google_business_url')])),
        ]);
    }

    /**
     * Lets search engines offer a search box that opens the shop search.
     *
     * @return array<string, mixed>
     */
    public static function websiteSchema(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => 'GG-TECH',
            'url' => route('home', ['locale' => app()->getLocale()]),
            'inLanguage' => app()->getLocale(),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => route('shop', ['locale' => app()->getLocale()]).'?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * A product with its photos, brand and prices, so it can appear as a rich result.
     *
     * @return array<string, mixed>
     */
    public static function productSchema(Product $product, Market $market): array
    {
        $url = route('products.show', ['locale' => app()->getLocale(), 'product' => $product]);
        $prices = $product->variants
            ->map(fn (ProductVariant $variant) => ['price' => $variant->priceFor($market), 'in_stock' => $variant->in_stock])
            ->filter(fn (array $variant) => $variant['price'] !== null && $variant['price'] > 0);

        $offers = match (true) {
            $product->price_on_request, $prices->isEmpty() => null,
            $prices->count() === 1 => [
                '@type' => 'Offer',
                'url' => $url,
                'priceCurrency' => $market->currency(),
                'price' => $prices->first()['price'],
                'availability' => $prices->first()['in_stock'] ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@id' => url('/').'#store'],
            ],
            default => [
                '@type' => 'AggregateOffer',
                'url' => $url,
                'priceCurrency' => $market->currency(),
                'lowPrice' => $prices->min('price'),
                'highPrice' => $prices->max('price'),
                'offerCount' => $prices->count(),
                'availability' => $prices->contains('in_stock', true) ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@id' => url('/').'#store'],
            ],
        };

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->translate('name'),
            'url' => $url,
            'description' => self::description($product->translate('short_description'), $product->translate('description')) ?: null,
            'image' => $product->images->map(fn (ProductImage $image) => $image->url(1200))->values()->all() ?: null,
            'sku' => $product->variants->first()?->sku ?: null,
            'mpn' => $product->model ?: null,
            'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->name] : null,
            'category' => $product->category?->translate('name'),
            'offers' => $offers,
        ]);
    }

    /**
     * @param  array<string, string>  $crumbs  Page name keyed by URL, from the home page down.
     * @return array<string, mixed>
     */
    public static function breadcrumbSchema(array $crumbs): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($crumbs)->keys()->values()->map(fn (string $url, int $index) => [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumbs[$url],
                'item' => $url,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function jsonLd(array $data): string
    {
        return '<script type="application/ld+json">'.json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG).'</script>';
    }
}
