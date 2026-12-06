<?php

declare(strict_types=1);

namespace App\Modules\AfterSale\Application;

use App\Modules\AfterSale\Domain\AfterSaleStatus;
use App\Modules\AfterSale\Domain\AfterSaleType;
use App\Modules\AfterSale\Infrastructure\AfterSale;
use App\Modules\Catalog\Application\AdjustSkuStock;
use App\Modules\Catalog\Domain\ProductType;
use App\Modules\Order\Infrastructure\Order;
use App\Modules\Payment\Application\PaymentService;
use Illuminate\Support\Facades\DB;

class AfterSaleService
{
    public function __construct(
        private readonly PaymentService $payment,
        private readonly AdjustSkuStock $stock,
    ) {}

    public function request(Order $order, AfterSaleType $type, float $refundAmount): AfterSale
    {
        if ($order->statusEnum()->value !== 'paid' && $order->statusEnum()->value !== 'completed') {
            throw new \RuntimeException('仅已支付或已完成订单可申请售后');
        }

        if ($type === AfterSaleType::RETURN && $order->load('items.sku.product')->items->contains(
            fn ($item) => $item->sku && $item->sku->product
                && $item->sku->product->type === ProductType::VIRTUAL->value
        )) {
            throw new \RuntimeException('虚拟商品不支持退货，仅退款');
        }

        $afterSale = new AfterSale;
        $afterSale->order_id = $order->id;
        $afterSale->user_id = $order->user_id;
        $afterSale->type = $type->value;
        $afterSale->status = AfterSaleStatus::PENDING->value;
        $afterSale->refund_amount = $refundAmount;
        $afterSale->save();

        return $afterSale;
    }

    public function approve(AfterSale $afterSale): void
    {
        DB::transaction(function () use ($afterSale) {
            $order = Order::lockForUpdate()->findOrFail($afterSale->order_id);

            $this->payment->refund($afterSale->user_id, (float) $afterSale->refund_amount, $order->id);

            if ($afterSale->isReturn()) {
                foreach ($order->load('items.sku')->items as $item) {
                    if ($item->sku) {
                        $this->stock->increment($item->sku_id, $item->qty);
                    }
                }
            }

            $afterSale->complete();
        });
    }
}
