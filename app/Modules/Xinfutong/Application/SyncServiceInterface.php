<?php

declare(strict_types=1);

namespace App\Modules\Xinfutong\Application;

use App\Modules\Xinfutong\Infrastructure\SyncLog;

/**
 * 同步服务接口
 */
interface SyncServiceInterface
{
    public function syncEmployees(): SyncLog;

    public function syncIncremental(): SyncLog;

    public function getSyncStatus(): ?SyncLog;

    public function getLastSyncTime(): ?string;
}
