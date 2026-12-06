<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Infrastructure\Sku;

/**
 * Sku 只读查询（Catalog 模块公开只读出口）。
 *
 * 供 Cart/Order/AfterSale 跨模块读取 Sku（库存检查、价格、商品归属）。
 * lockForUpdateOrFail 用于事务内行锁读取（下单扣减库存路径）。
 */
final class SkuQueries
{
    public function findOrFail(int $id): SkuSnapshot
    {
        return SkuSnapshot::from(Sku::findOrFail($id));
    }

    public function lockForUpdateOrFail(int $id): SkuSnapshot
    {
        return SkuSnapshot::from(Sku::lockForUpdate()->findOrFail($id));
    }
}
