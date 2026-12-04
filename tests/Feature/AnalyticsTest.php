<?php

use App\Enums\Market;
use App\Filament\Pages\Analytics;
use App\Livewire\CheckoutForm;
use App\Livewire\ShopCatalog;
use App\Models\AnalyticsEvent;
use App\Models\Product;
use App\Models\User;
use App\Services\Baskets\Cart;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

function eventNames(): array
{
    return AnalyticsEvent::query()->orderBy('id')->pluck('name')->all();
}

it('counts storefront page views but not the admin', function () {
    $this->get('/fr')->assertOk();
    $this->actingAs(User::factory()->create())->get('/admin')->assertOk();

    expect(AnalyticsEvent::query()->where('name', 'page_view')->pluck('properties')->pluck('path')->all())->toBe(['/fr']);
});

it('records product views with the product details', function () {
    $product = Product::factory()->priced(45000)->create(['slug' => 'hp-26a']);

    $this->get('/fr/products/hp-26a')->assertOk();

    $event = AnalyticsEvent::query()->where('name', 'view_item')->sole();
    expect($event->properties['value'])->toBe(45000)
        ->and($event->properties['items'][0]['item_name'])->toBe($product->translate('name', 'fr'));
});

it('records items added to and removed from the cart', function () {
    $variant = Product::factory()->priced(20000)->create()->variants->first();

    app(Cart::class)->add($variant, 2);
    app(Cart::class)->remove($variant->id);

    expect(eventNames())->toBe(['add_to_cart', 'remove_from_cart'])
        ->and(AnalyticsEvent::query()->where('name', 'add_to_cart')->sole()->properties['value'])->toBe(40000);
});

it('counts only the final term while a shopper is still typing a search', function () {
    Product::factory()->priced()->create(['name' => ['fr' => 'Toner HP 26A', 'en' => 'HP 26A toner']]);

    Livewire::test(ShopCatalog::class)
        ->set('search', 'hp')
        ->set('search', 'hp 26')
        ->set('search', 'zzzz');

    expect(AnalyticsEvent::query()->where('name', 'search')->get()->pluck('properties.search_term')->all())->toBe(['hp 26', 'zzzz'])
        ->and(AnalyticsEvent::query()->where('name', 'search_no_results')->get()->pluck('properties.search_term')->all())->toBe(['zzzz']);
});

it('records checkout steps and the order placed, without personal details', function () {
    Mail::fake();
    app(Cart::class)->add(Product::factory()->priced(30000)->create()->variants->first());

    Livewire::test(CheckoutForm::class)
        ->set('first_name', 'Ama')->set('last_name', 'Koffi')
        ->set('email', 'ama@example.com')
        ->set('phone', '90 12 34 56')
        ->set('payment_option', 'later')
        ->call('placeOrder')
        ->assertHasNoErrors();

    $purchase = AnalyticsEvent::query()->where('name', 'purchase')->sole();

    expect(eventNames())->toContain('begin_checkout', 'purchase')
        ->and($purchase->properties)->toMatchArray(['value' => 30000, 'payment_type' => 'at_pickup', 'fulfilment' => 'pickup', 'country' => 'TG'])
        ->and(json_encode($purchase->properties))->not->toContain('Koffi', 'ama@example.com', '90 12 34 56');
});

it('counts WhatsApp clicks with the page they came from', function () {
    $this->post('/analytics/whatsapp', ['path' => '/fr/products/hp-26a', 'source' => 'product'])->assertNoContent();

    expect(AnalyticsEvent::query()->where('name', 'whatsapp_click')->sole()->properties)
        ->toBe(['path' => '/fr/products/hp-26a', 'source' => 'product']);
});

it('loads Google Analytics only when a measurement id is set', function () {
    $this->get('/fr')->assertDontSee('googletagmanager.com', false);

    config(['services.google_analytics.measurement_id' => 'G-TEST123']);

    $this->get('/fr')->assertSee('googletagmanager.com/gtag/js?id=G-TEST123', false);
});

it('shows the analytics page to staff with the period figures', function () {
    AnalyticsEvent::query()->create(['name' => 'page_view', 'session_id' => 'a', 'properties' => ['path' => '/fr'], 'created_at' => now()]);
    AnalyticsEvent::query()->create(['name' => 'search_no_results', 'session_id' => 'a', 'properties' => ['search_term' => 'canon 054'], 'created_at' => now()]);
    AnalyticsEvent::query()->create(['name' => 'purchase', 'session_id' => 'a', 'properties' => ['value' => 45000, 'fulfilment' => 'international', 'country' => 'NG'], 'created_at' => now()]);
    AnalyticsEvent::query()->create(['name' => 'page_view', 'session_id' => 'old', 'properties' => ['path' => '/en'], 'created_at' => now()->subDays(40)]);

    $this->actingAs(User::factory()->create());

    Livewire::test(Analytics::class)
        ->assertOk()
        ->assertSee('canon 054')
        ->assertSee(Market::Togo->format(45000))
        ->assertSee('Nigeria')
        ->assertViewHas('visitors', 1)
        ->set('days', 90)
        ->assertViewHas('visitors', 2);
});
