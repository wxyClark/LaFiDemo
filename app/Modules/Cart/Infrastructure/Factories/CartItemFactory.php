<?php

declare(strict_types=1);

namespace App\Modules\Cart\Infrastructure\Factories;

use App\Modules\Cart\Infrastructure\Cart;
use App\Modules\Cart\Infrastructure\CartItem;
use App\Modules\Catalog\Infrastructure\Sku;
use Illuminate\Database\Eloquent\Factories\Factory;

class CartItemFactory extends Factory
{
    protected $model = CartItem::class;

    public function definition(): array
    {
        return [
            'cart_id' => Cart::factory(),
            'sku_id' => Sku::factory(),
            'qty' => fake()->numberBetween(1, 5),
            'selected' => true,
        ];
    }
}
