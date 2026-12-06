<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application;

use App\Modules\Auth\Infrastructure\Admin;
use App\Modules\Notification\Infrastructure\AdminNotification;

class SendOrderStatusNotification
{
    public function handle(OrderStatusChanged $event): void
    {
        $admins = Admin::pluck('id');

        foreach ($admins as $adminId) {
            AdminNotification::notifyOrderStatusChanged(
                adminId: $adminId,
                orderNo: $event->order->order_no,
                oldStatus: $event->oldStatus,
                newStatus: $event->newStatus,
            );
        }
    }
}
