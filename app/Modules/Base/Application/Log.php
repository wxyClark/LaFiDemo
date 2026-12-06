<?php

declare(strict_types=1);

namespace App\Modules\Base\Application;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \App\Modules\Base\Infrastructure\BusinessLog info(string $message, array $context = [])
 * @method static \App\Modules\Base\Infrastructure\BusinessLog warning(string $message, array $context = [])
 * @method static \App\Modules\Base\Infrastructure\BusinessLog error(string $message, array $context = [])
 * @method static \App\Modules\Base\Infrastructure\BusinessLog critical(string $message, array $context = [])
 * @method static \App\Modules\Base\Infrastructure\BusinessLog debug(string $message, array $context = [])
 * @method static array getLogsByRequestId(string $requestId)
 * @method static array getStats(int $hours = 24)
 */
class Log extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LogService::class;
    }
}
