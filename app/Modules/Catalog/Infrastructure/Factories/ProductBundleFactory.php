<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Factories;

use App\Modules\Catalog\Domain\ProductStatus;
use App\Modules\Catalog\Infrastructure\ProductBundle;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProductBundleFactory extends Factory
{
    protected $model = ProductBundle::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true).'套餐',
            'price' => fake()->randomFloat(2, 10, 999),
            'status' => ProductStatus::ACTIVE->value,
        ];
    }
}
