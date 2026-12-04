<?php

declare(strict_types=1);

namespace App\Modules\Domains\ApiTesting\Services;

use App\Modules\Domains\ApiTesting\Models\ApiFunction;
use Illuminate\Support\Collection;

/**
 * API 功能引用数据查询（阶段 1：Filament 入口不直查扁平 Models）。
 *
 * 只读引用数据，供 Filament 表单/筛选下拉选项使用；查询集中于此，
 * 不改变 ApiFunction 模型或表结构（ADR-0002 §3 锁③ 冻结契约）。
 */
class ApiFunctionQueryService
{
    /**
     * 表单「所属功能」选项：{id: "模块 > 功能"}。
     */
    public function optionsWithModule(): Collection
    {
        return ApiFunction::with('module')->get()
            ->mapWithKeys(fn (ApiFunction $function) => [$function->id => $function->module->name.' > '.$function->name]);
    }

    /**
     * 筛选「功能」选项：{id: "功能名"}。
     */
    public function nameIdOptions(): Collection
    {
        return ApiFunction::pluck('name', 'id');
    }
}
