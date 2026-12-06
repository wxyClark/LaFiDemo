<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure;

use Illuminate\Support\Collection;

interface ProductRepositoryInterface
{
    public function findProductOrFail(int $id): Product;

    public function allActive(): Collection;
}
