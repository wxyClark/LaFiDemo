<?php

use App\Models\User;
use App\Modules\AfterSale\Application\AfterSaleService;
use App\Modules\AfterSale\Domain\AfterSaleStatus;
use App\Modules\AfterSale\Domain\AfterSaleType;
use App\Modules\AfterSale\Infrastructure\AfterSale;
use App\Modules\Catalog\Infrastructure\Factories\ProductFactory;
use App\Modules\Catalog\Infrastructure\Factories\SkuFactory;
use App\Modules\Order\Domain\OrderStatus;
use App\Modules\Order\Infrastructure\Factories\OrderFactory;
use App\Modules\Order\Infrastructure\Factories\OrderItemFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * 阶段 2 守卫债清理行为锁：退货型售后 approve 回补 Sku 库存。
 *
 * AfterSaleService::approve 经 Catalog\Application\AdjustSkuStock 回补库存，
 * 该行为在把 Sku 访问改走 Catalog Application 用例后必须原样保持。
 */
test('return after-sale approve restocks the sku', function (): void {
    /** @var TestCase $this */
    $user = User::factory()->create();

    $product = ProductFactory::new()->create();
    $sku = SkuFactory::new()->create([
        'product_id' => $product->id,
        'price' => '100.00',
        'stock' => 8,
    ]);

    $order = OrderFactory::new()->create([
        'user_id' => $user->id,
        'status' => OrderStatus::PAID->value,
    ]);
    OrderItemFactory::new()->create([
        'order_id' => $order->id,
        'sku_id' => $sku->id,
        'qty' => 2,
    ]);

    $afterSale = new AfterSale;
    $afterSale->order_id = $order->id;
    $afterSale->user_id = $user->id;
    $afterSale->type = AfterSaleType::RETURN->value;
    $afterSale->status = AfterSaleStatus::PENDING->value;
    $afterSale->refund_amount = '100.00';
    $afterSale->save();

    app(AfterSaleService::class)->approve($afterSale);

    expect($sku->fresh()->stock)->toBe(10)
        ->and($afterSale->fresh()->status)->toBe(AfterSaleStatus::COMPLETED->value);
});
