<?php

declare(strict_types=1);

namespace App\Modules\Domains\ApiTesting\Services;

use App\Modules\Domains\ApiTesting\Models\ApiInterface;
use Illuminate\Support\Collection;

/**
 * API 接口引用数据查询（阶段 1：Filament 入口不直查扁平 Models）。
 *
 * 只读引用数据，供 Filament 表单/筛选下拉选项使用；查询集中于此，
 * 不改变 ApiInterface 模型或表结构（ADR-0002 §3 锁③ 冻结契约）。
 */
class ApiInterfaceQueryService
{
    /**
     * 表单「所属接口」选项：{id: "模块 > 功能 > 接口"}。
     */
    public function optionsWithModule(): Collection
    {
        return ApiInterface::with('function.module')->get()
            ->mapWithKeys(fn (ApiInterface $interface) => [
                $interface->id => $interface->function->module->name.' > '.$interface->function->name.' > '.$interface->name,
            ]);
    }
}
