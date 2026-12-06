<?php

declare(strict_types=1);

namespace App\Modules\Fulfillment\Infrastructure\Factories;

use App\Modules\Fulfillment\Domain\FulfillmentType;
use App\Modules\Fulfillment\Infrastructure\Fulfillment;
use App\Modules\Order\Infrastructure\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

class FulfillmentFactory extends Factory
{
    protected $model = Fulfillment::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'type' => fake()->randomElement([FulfillmentType::ENTITY, FulfillmentType::VIRTUAL])->value,
            'status' => 'pending',
        ];
    }
}
