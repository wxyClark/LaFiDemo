<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure;

use App\Modules\Order\Infrastructure\Order;

interface PaymentGateway
{
    public function type(): string;

    public function supports(string $gateway): bool;

    /**
     * 支付订单，成功返回流水，失败抛异常。
     */
    public function pay(Order $order): PaymentRecord;
}
