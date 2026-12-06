<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Infrastructure\Sku;

/**
 * Sku 只读投影（跨模块读模型）。
 *
 * Catalog 模块对外的公开只读出口：其他模块（Cart/Order/AfterSale）经
 * SkuQueries 取得本投影，不直接依赖 Catalog\Infrastructure\Sku
 * （ADR-0001 §e/§h：跨模块访问走目标模块公开 Application 用例/只读查询）。
 *
 * price 保留 decimal:2 字符串（与 Sku 模型 decimal:2 cast 一致），避免浮点
 * 金额语义变化；stock 为整数。
 */
readonly class SkuSnapshot
{
    public function __construct(
        public int $id,
        public int $stock,
        public string $price,
        public int $productId,
    ) {}

    public static function from(Sku $sku): self
    {
        return new self(
            id: (int) $sku->id,
            stock: (int) $sku->stock,
            price: (string) $sku->price,
            productId: (int) $sku->product_id,
        );
    }
}
