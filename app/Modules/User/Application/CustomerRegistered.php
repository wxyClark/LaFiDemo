<?php

declare(strict_types=1);

namespace App\Modules\User\Application;

use App\Modules\User\Infrastructure\Customer;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CustomerRegistered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Customer $customer
    ) {}
}
