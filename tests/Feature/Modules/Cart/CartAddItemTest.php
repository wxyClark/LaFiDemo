<?php

use App\Models\User;
use App\Modules\Cart\Application\CartService;
use App\Modules\Cart\Infrastructure\Cart;
use App\Modules\Catalog\Infrastructure\Factories\ProductFactory;
use App\Modules\Catalog\Infrastructure\Factories\SkuFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * 阶段 2 守卫债清理行为锁：Cart addItem 的 Sku 库存前置校验。
 *
 * CartService::addItem 经 Catalog\Application\SkuQueries 读 Sku 库存并前置拒绝，
 * 该行为在把 Sku 访问改走 Catalog Application 用例后必须原样保持。
 */
test('cart add item rejects when sku stock is insufficient', function (): void {
    /** @var TestCase $this */
    $user = User::factory()->create();

    $product = ProductFactory::new()->create();
    $sku = SkuFactory::new()->create([
        'product_id' => $product->id,
        'price' => '100.00',
        'stock' => 2,
    ]);

    $cart = app(CartService::class)->forUser($user->id);

    expect(fn () => app(CartService::class)->addItem($cart, $sku->id, 5))
        ->toThrow(RuntimeException::class)
        ->and($sku->fresh()->stock)->toBe(2)
        ->and(Cart::count())->toBe(1)
        ->and(Cart::firstOrFail()->items->count())->toBe(0);
});
