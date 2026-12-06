<?php

declare(strict_types=1);

namespace App\Modules\Auth\Application;

use App\Modules\Auth\Infrastructure\Admin;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AdminRegistered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Admin $admin
    ) {}
}
