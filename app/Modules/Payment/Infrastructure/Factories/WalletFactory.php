<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Factories;

use App\Modules\Payment\Infrastructure\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

class WalletFactory extends Factory
{
    protected $model = Wallet::class;

    public function definition(): array
    {
        return [
            'user_id' => fake()->unique()->numberBetween(1, 100000),
            'balance' => fake()->randomFloat(2, 0, 1000),
        ];
    }
}
