<?php

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Baskets\Cart;

/**
 * @return list<array<string, mixed>>
 */
function structuredData(string $html): array
{
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

    return array_map(fn (string $json) => json_decode($json, true), $matches[1]);
}

it('points search engines at one canonical address with its language versions', function () {
    $product = Product::factory()->priced()->create(['slug' => 'hp-26a']);

    $this->get('/fr/products/hp-26a?utm_source=whatsapp')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.url('/fr/products/hp-26a').'">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/products/hp-26a').'">', false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/fr/products/hp-26a').'">', false)
        ->assertSee('<meta property="og:type" content="product">', false);
});

it('describes a product with its price, stock, brand and photo for rich results', function () {
    $product = Product::factory()->priced(45000)->create([
        'slug' => 'hp-26a',
        'model' => '26A',
        'brand_id' => Brand::factory()->create(['name' => 'HP'])->id,
    ]);
    $image = ProductImage::factory()->create(['product_id' => $product->id, 'processed_at' => now()]);

    $html = $this->get('/fr/products/hp-26a')->assertOk()->getContent();
    $schema = collect(structuredData($html))->keyBy('@type');

    expect($schema['Product'])
        ->toMatchArray(['name' => $product->translate('name'), 'mpn' => '26A', 'brand' => ['@type' => 'Brand', 'name' => 'HP']])
        ->and($schema['Product']['offers'])->toMatchArray(['@type' => 'Offer', 'priceCurrency' => 'XOF', 'price' => 45000, 'availability' => 'https://schema.org/InStock'])
        ->and($schema['Product']['image'])->toBe([$image->url(1200)])
        ->and($schema['BreadcrumbList']['itemListElement'])->toHaveCount(4)
        ->and($html)->toContain('<meta property="og:image" content="'.e($image->url(1200)).'">');
});

it('leaves out the price of a product sold on request', function () {
    Product::factory()->priced()->create(['slug' => 'copier', 'price_on_request' => true]);

    $schema = collect(structuredData($this->get('/fr/products/copier')->getContent()))->keyBy('@type');

    expect($schema['Product'])->not->toHaveKey('offers');
});

it('presents the store as a local business on the home page', function () {
    $schema = collect(structuredData($this->get('/fr')->assertOk()->getContent()))->keyBy('@type');

    expect($schema)->toHaveKeys(['ElectronicsStore', 'WebSite'])
        ->and($schema['ElectronicsStore']['currenciesAccepted'])->toBe('XOF');
});

it('keeps the cart and checkout out of search results', function (string $path) {
    app(Cart::class)->add(Product::factory()->priced()->create()->variants->first());

    $this->get($path)
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertDontSee('rel="canonical"', false);
})->with(['cart' => '/fr/cart', 'checkout' => '/fr/checkout']);

it('lists every published product and category in both languages in the sitemap', function () {
    Product::factory()->priced()->create(['slug' => 'on-the-site']);
    Product::factory()->priced()->draft()->create(['slug' => 'still-a-draft']);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('<loc>'.url('/fr/products/on-the-site').'</loc>', false)
        ->assertSee('<loc>'.url('/en/products/on-the-site').'</loc>', false)
        ->assertSee('hreflang="x-default"', false)
        ->assertDontSee('still-a-draft');
});
