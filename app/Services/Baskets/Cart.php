<?php

namespace App\Services\Baskets;

use App\Enums\Market;
use App\Models\ProductVariant;
use App\Services\Analytics;
use Illuminate\Support\Collection;

class Cart extends SessionBasket
{
    protected function sessionKey(): string
    {
        return 'cart';
    }

    public function add(ProductVariant $variant, int $quantity = 1): void
    {
        parent::add($variant, $quantity);

        $quantity = max(1, $quantity);

        Analytics::track('add_to_cart', [
            'currency' => 'XOF',
            'value' => (int) ($variant->priceFor(Market::current()) ?? 0) * $quantity,
            'items' => [Analytics::item($variant, $quantity)],
        ]);
    }

    public function remove(int $variantId): void
    {
        $quantity = $this->quantities()[$variantId] ?? null;

        parent::remove($variantId);

        if ($quantity !== null && ($variant = ProductVariant::query()->with('product.brand', 'product.category')->find($variantId))) {
            Analytics::track('remove_from_cart', [
                'currency' => 'XOF',
                'value' => (int) ($variant->priceFor(Market::current()) ?? 0) * $quantity,
                'items' => [Analytics::item($variant, $quantity)],
            ]);
        }
    }

    /**
     * @param  Collection<int, BasketLine>  $lines
     */
    public function subtotal(Collection $lines): int
    {
        return (int) $lines->sum(fn (BasketLine $line) => $line->lineTotal() ?? 0);
    }

    /**
     * Heavy items (copiers, racks, UPS) need a delivery fee confirmed by staff.
     *
     * @param  Collection<int, BasketLine>  $lines
     */
    public function needsDeliveryQuote(Collection $lines): bool
    {
        return $lines->contains(fn (BasketLine $line) => $line->product()->is_heavy);
    }

    /**
     * The lines that cannot leave Togo because their product is sold for Togo only.
     *
     * @param  Collection<int, BasketLine>  $lines
     * @return Collection<int, BasketLine>
     */
    public function linesSoldInTogoOnly(Collection $lines): Collection
    {
        return $lines->reject(fn (BasketLine $line) => $line->product()->shipsAbroad())->values();
    }
}
