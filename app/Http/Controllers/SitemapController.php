<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    /**
     * Every public page in each language, with links between the language versions.
     */
    public function __invoke(): Response
    {
        $xml = Cache::remember('sitemap.xml', now()->addHour(), function (): string {
            $pages = collect([
                ['route' => 'home', 'parameters' => [], 'priority' => '1.0', 'updated' => null],
                ['route' => 'shop', 'parameters' => [], 'priority' => '0.9', 'updated' => null],
                ['route' => 'store', 'parameters' => [], 'priority' => '0.6', 'updated' => null],
                ['route' => 'quote', 'parameters' => [], 'priority' => '0.6', 'updated' => null],
            ]);

            Category::query()->active()->get()->each(fn (Category $category) => $pages->push([
                'route' => 'shop', 'parameters' => ['category' => $category->slug], 'priority' => '0.8', 'updated' => $category->updated_at,
            ]));

            Product::query()->published()->orderBy('id')->get(['id', 'slug', 'updated_at'])->each(fn (Product $product) => $pages->push([
                'route' => 'products.show', 'parameters' => ['product' => $product->slug], 'priority' => '0.7', 'updated' => $product->updated_at,
            ]));

            return view('sitemap', ['pages' => $pages, 'locales' => SetLocale::SUPPORTED])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
