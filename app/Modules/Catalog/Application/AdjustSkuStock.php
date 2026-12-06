<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Infrastructure\Sku;

/**
 * Sku 库存调整（Catalog 模块公开写入口）。
 *
 * 供 Order（下单扣减）、AfterSale（退货回补）跨模块调整 Sku 库存，
 * 不直接依赖 Catalog\Infrastructure\Sku（ADR-0001 §e/§h：跨模块写入只能
 * 调用本用例）。
 *
 * 语义与原 Sku::decrementStock / Sku::where('id',..)->increment 一致：
 * 按 id 条件更新；qty <= 0 时 no-op。
 */
final class AdjustSkuStock
{
    public function decrement(int $skuId, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }

        Sku::where('id', $skuId)->decrement('stock', $qty);
    }

    public function increment(int $skuId, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }

        Sku::where('id', $skuId)->increment('stock', $qty);
    }
}
