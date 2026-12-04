<?php

namespace App\Livewire;

use App\Actions\PlaceOrder;
use App\Enums\FulfilmentMethod;
use App\Enums\Market;
use App\Enums\PaymentProvider;
use App\Http\Controllers\PaymentRetryController;
use App\Models\DeliveryCountry;
use App\Models\DeliveryZone;
use App\Services\Analytics;
use App\Services\Baskets\BasketLine;
use App\Services\Baskets\Cart;
use App\Services\Currency\DisplayCurrency;
use App\Services\Delivery\InternationalDeliveryPricing;
use App\Services\Payments\PaymentGateways;
use App\Services\Payments\PaymentSettings;
use App\Support\PhoneCountries;
use App\Support\ShopLocation;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class CheckoutForm extends Component
{
    public string $first_name = '';

    public string $last_name = '';

    public string $email = '';

    public string $phone_country = PhoneCountries::Default;

    public string $phone = '';

    public string $fulfilment = '';

    public string $pickup_shop = '';

    public ?int $delivery_zone_id = null;

    public string $delivery_country = '';

    public string $address = '';

    public string $city = '';

    public string $region = '';

    public string $postal_code = '';

    public string $landmark = '';

    public string $notes = '';

    public string $payment_option = self::PayLater;

    public const PayOnline = 'online';

    public const PayLater = 'later';

    public function mount(): void
    {
        $this->fulfilment = FulfilmentMethod::Pickup->value;
        $this->pickup_shop = ShopLocation::listed()->first()?->shop->value ?? '';
        $this->payment_option = $this->onlinePaymentsEnabled ? self::PayOnline : self::PayLater;

        $cart = app(Cart::class);
        $lines = $cart->lines(Market::current());

        Analytics::track('begin_checkout', [
            'currency' => 'XOF',
            'value' => $cart->subtotal($lines),
            'items' => $lines->map(fn (BasketLine $line) => Analytics::item($line->variant, $line->quantity))->values()->all(),
        ]);
    }

    /**
     * Records how shoppers choose to receive their order: pickup, delivery in Togo or abroad.
     */
    public function updatedFulfilment(string $method): void
    {
        Analytics::track('select_fulfilment', ['method' => $method]);
    }

    /**
     * A customer ordering for delivery abroad most likely has a phone number from that country.
     */
    public function updatedDeliveryCountry(string $country): void
    {
        if (blank($this->phone) && PhoneCountries::exists($country)) {
            $this->phone_country = $country;
        }
    }

    /**
     * A full international number typed or pasted into the field moves to the matching country code.
     */
    public function updatedPhone(string $number): void
    {
        $country = PhoneCountries::countryOf($this->phone_country, $number);

        if ($country !== $this->phone_country || str_starts_with(trim($number), '+') || str_starts_with(trim($number), '00')) {
            $this->phone_country = $country;
            $this->phone = PhoneCountries::localDigits($country, $number);
        }
    }

    /**
     * @return Collection<string, array{name: string, dial: string, flag: string}>
     */
    #[Computed]
    public function phoneCountries(): Collection
    {
        return PhoneCountries::options();
    }

    /**
     * Keeps the payment choice valid as the delivery changes: a delivery our team still has to price
     * is paid after confirmation, and a priced delivery in Togo is paid online.
     */
    public function updated(): void
    {
        $cart = app(Cart::class);

        if ($this->payment_option === self::PayOnline && ($this->deliveryFeeIsPending($cart) || $this->exceedsInternationalCardLimit($cart))) {
            $this->payment_option = self::PayLater;
        }

        if ($this->payment_option === self::PayLater && ! $this->canPayLater($cart)) {
            $this->payment_option = self::PayOnline;
        }
    }

    /**
     * There is no payment on delivery: customers pay at pickup, online, or, when the total
     * is not known yet or online payment is off, after our team confirms the order.
     */
    protected function canPayLater(Cart $cart): bool
    {
        return $this->fulfilment !== FulfilmentMethod::Delivery->value
            || ! $this->onlinePaymentsEnabled
            || $this->deliveryFeeIsPending($cart);
    }

    #[Computed]
    public function onlinePaymentsEnabled(): bool
    {
        return app(PaymentSettings::class)->canTakeOnlinePayments();
    }

    #[Computed]
    public function paymentProvider(): PaymentProvider
    {
        return app(PaymentSettings::class)->activeProvider();
    }

    #[Computed]
    public function zones(): Collection
    {
        return DeliveryZone::query()->activeFor(Market::current())->get();
    }

    #[Computed]
    public function selectedZone(): ?DeliveryZone
    {
        return $this->zones->firstWhere('id', $this->delivery_zone_id);
    }

    /**
     * Countries staff enabled under International delivery, in their chosen order; empty means checkout offers Togo only.
     *
     * @return Collection<int, DeliveryCountry>
     */
    #[Computed]
    public function countries(): Collection
    {
        return DeliveryCountry::query()->active()->get();
    }

    #[Computed]
    public function selectedCountry(): ?DeliveryCountry
    {
        return $this->countries->firstWhere('country_code', $this->delivery_country);
    }

    protected function isInternational(): bool
    {
        return $this->fulfilment === FulfilmentMethod::International->value;
    }

    /**
     * Removes a Togo-only product from the cart so the rest of the order can be sent abroad.
     */
    public function removeFromCart(Cart $cart, int $variantId): void
    {
        $cart->remove($variantId);
        $this->resetErrorBag('delivery_country');
        $this->dispatch('basket-updated');
    }

    /**
     * Keeps the cart as it is and switches the order to a delivery within Togo.
     */
    public function deliverInTogo(): void
    {
        $this->fulfilment = FulfilmentMethod::Delivery->value;
        $this->resetErrorBag('delivery_country');
    }

    /**
     * The cart sidebar can empty the cart while this page is open; totals update through the re-render.
     */
    #[On('basket-updated')]
    public function leaveWhenCartIsEmpty(Cart $cart): void
    {
        if ($cart->isEmpty()) {
            $this->redirectRoute('cart');
        }
    }

    public function placeOrder(PlaceOrder $placeOrder, Cart $cart, PaymentGateways $gateways): void
    {
        if ($cart->isEmpty()) {
            $this->redirectRoute('cart');

            return;
        }

        $market = Market::current();
        $validated = $this->validate($this->checkoutRules($market));

        $validated['pay_online'] = $validated['payment_option'] === self::PayOnline;
        $validated['phone_country'] = PhoneCountries::countryOf($validated['phone_country'], $validated['phone']);
        $validated['phone'] = PhoneCountries::format($validated['phone_country'], $validated['phone']);
        unset($validated['payment_option']);

        try {
            $order = $placeOrder->handle($validated, $market);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        }

        $order->loadMissing('items');

        Analytics::track('purchase', [
            'transaction_id' => $order->number,
            'currency' => 'XOF',
            'value' => $order->total,
            'shipping' => (int) ($order->delivery_fee ?? 0),
            'payment_type' => $order->paysOnline() ? 'online' : ($order->fulfilment === FulfilmentMethod::Pickup ? 'at_pickup' : 'after_confirmation'),
            'fulfilment' => $order->fulfilment->value,
            'country' => $order->delivery_country ?? 'TG',
            'items' => $order->items->map(fn ($item) => [
                'item_name' => $item->product_name,
                'item_variant' => $item->variant_label,
                'price' => $item->unit_price,
                'quantity' => $item->quantity,
            ])->all(),
        ], nextPage: true);

        if ($order->paysOnline()) {
            Analytics::track('payment_attempted', [
                'transaction_id' => $order->number,
                'payment_type' => $this->paymentProvider->value,
                'value' => $order->total,
            ], nextPage: true);

            $this->redirect(PaymentRetryController::paymentPageFor($order, $gateways));

            return;
        }

        $this->redirect(URL::signedRoute('orders.thanks', ['order' => $order]));
    }

    /**
     * @return array<string, mixed>
     */
    protected function checkoutRules(Market $market): array
    {
        $isDelivery = $this->fulfilment === FulfilmentMethod::Delivery->value;
        $isInternational = $this->isInternational();
        $methods = collect(FulfilmentMethod::cases())
            ->reject(fn (FulfilmentMethod $method) => $method === FulfilmentMethod::International && $this->countries->isEmpty());

        return [
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:190'],
            'phone_country' => ['required', Rule::in(array_keys(PhoneCountries::DialCodes))],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-.]{6,}$/'],
            'fulfilment' => ['required', Rule::in($methods->map->value)],
            'pickup_shop' => [
                Rule::requiredIf(! $isDelivery),
                'nullable',
                Rule::in(ShopLocation::listed()->map(fn (ShopLocation $location) => $location->shop->value)),
            ],
            'delivery_zone_id' => [
                Rule::requiredIf($isDelivery),
                'nullable',
                Rule::exists('delivery_zones', 'id')->where(
                    fn (Builder $query) => $query->where('market', $market->value)->where('is_active', true),
                ),
            ],
            'delivery_country' => [
                Rule::requiredIf($isInternational),
                'nullable',
                Rule::in($this->countries->pluck('country_code')),
                function (string $attribute, ?string $value, Closure $fail) use ($isInternational) {
                    $restricted = app(Cart::class)->linesSoldInTogoOnly(app(Cart::class)->lines(Market::current()));

                    if ($isInternational && $restricted->isNotEmpty()) {
                        $fail(__('Some products in your cart can only be delivered in Togo. Remove them or choose a delivery in Togo.'));
                    }
                },
            ],
            'address' => [Rule::requiredIf($isDelivery || $isInternational), 'nullable', 'string', 'max:255'],
            'city' => [Rule::requiredIf($isDelivery || $isInternational), 'nullable', 'string', 'max:120'],
            'region' => [Rule::requiredIf($isInternational), 'nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_option' => [
                'required',
                Rule::in($this->onlinePaymentsEnabled ? [self::PayOnline, self::PayLater] : [self::PayLater]),
                function (string $attribute, string $value, Closure $fail) {
                    if ($value === self::PayOnline && $this->deliveryFeeIsPending(app(Cart::class))) {
                        $fail(__('Online payment opens once our team has confirmed the delivery fee. Choose to pay after confirmation for now.'));
                    }

                    if ($value === self::PayOnline && $this->exceedsInternationalCardLimit(app(Cart::class))) {
                        $fail(__('Card payments from abroad are limited to :limit. Choose to pay after confirmation: we will send you our bank transfer details.', [
                            'limit' => Market::current()->format((int) config('store.international_card_limit')),
                        ]));
                    }

                    if ($value === self::PayLater && ! $this->canPayLater(app(Cart::class))) {
                        $fail(__('Deliveries in Togo are paid online. Choose online payment, or pick up your order in store and pay there.'));
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'first_name' => __('first name'),
            'last_name' => __('last name'),
            'email' => __('email'),
            'phone_country' => __('country code'),
            'phone' => __('phone'),
            'pickup_shop' => __('pickup shop'),
            'delivery_zone_id' => __('delivery zone'),
            'delivery_country' => __('delivery country'),
            'region' => __('region / state'),
            'postal_code' => __('postal code'),
            'address' => __('address'),
            'city' => __('city'),
            'payment_option' => __('payment method'),
        ];
    }

    /**
     * A delivery that our team still has to price cannot be paid online yet.
     */
    protected function deliveryFeeIsPending(Cart $cart): bool
    {
        if ($this->isInternational()) {
            return $this->selectedCountry === null;
        }

        if ($this->fulfilment !== FulfilmentMethod::Delivery->value) {
            return false;
        }

        $zone = $this->selectedZone;

        return $zone === null || $zone->isQuoted() || $cart->needsDeliveryQuote($cart->lines(Market::current()));
    }

    /**
     * The delivery fee for the current choice, or null while it still has to be chosen or confirmed.
     */
    protected function deliveryFee(Cart $cart): ?int
    {
        $lines = $cart->lines(Market::current());
        $zone = $this->selectedZone;
        $country = $this->selectedCountry;

        return match (true) {
            $this->fulfilment === FulfilmentMethod::Pickup->value => 0,
            $this->isInternational() => $country === null ? null : app(InternationalDeliveryPricing::class)->feeFor($country, $lines),
            $zone === null => null,
            $zone->isQuoted(), $cart->needsDeliveryQuote($lines) => null,
            default => $zone->fee,
        };
    }

    /**
     * FedaPay caps card payments from abroad (50,000 FCFA per payment), so larger orders
     * from abroad are paid after confirmation, by direct transfer.
     */
    protected function exceedsInternationalCardLimit(Cart $cart): bool
    {
        $limit = config('store.international_card_limit');

        if (! $this->isInternational() || $limit === null || $this->paymentProvider !== PaymentProvider::FedaPay) {
            return false;
        }

        $total = $cart->subtotal($cart->lines(Market::current())) + ($this->deliveryFee($cart) ?? 0);

        return $total > $limit;
    }

    public function render(Cart $cart): View
    {
        $market = Market::current();
        $lines = $cart->lines($market);
        $subtotal = $cart->subtotal($lines);
        $isPickup = $this->fulfilment === FulfilmentMethod::Pickup->value;
        $isInternational = $this->isInternational();
        $zone = $this->selectedZone;
        $deliveryFee = $this->deliveryFee($cart);

        return view('livewire.checkout-form', [
            'market' => $market,
            'displayCurrency' => app(DisplayCurrency::class),
            'lines' => $lines,
            'subtotal' => $subtotal,
            'deliveryFee' => $deliveryFee,
            'deliveryPending' => ! $isPickup && ! $isInternational && $zone !== null && $deliveryFee === null,
            'total' => $subtotal + ($deliveryFee ?? 0),
            'isPickup' => $isPickup,
            'isInternational' => $isInternational,
            'restrictedLines' => $isInternational ? $cart->linesSoldInTogoOnly($lines) : collect(),
            'shopLocations' => ShopLocation::listed(),
            'canPayOnline' => $this->onlinePaymentsEnabled && ! $this->deliveryFeeIsPending($cart) && ! $this->exceedsInternationalCardLimit($cart),
            'exceedsCardLimit' => $this->exceedsInternationalCardLimit($cart),
            'cardLimit' => config('store.international_card_limit'),
            'paysOnline' => $this->payment_option === self::PayOnline,
            'canPayLater' => $this->canPayLater($cart),
        ]);
    }
}
