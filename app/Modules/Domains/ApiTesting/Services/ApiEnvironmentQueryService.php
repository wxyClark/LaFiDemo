<?php

declare(strict_types=1);

namespace App\Modules\Domains\ApiTesting\Services;

use App\Modules\Domains\ApiTesting\Models\ApiEnvironment;
use Illuminate\Support\Collection;

/**
 * API 环境引用数据查询（阶段 1：Filament 入口不直查扁平 Models）。
 *
 * 只读引用数据，供 Filament 表单/筛选下拉选项与默认值使用；查询集中于此，
 * 不改变 ApiEnvironment 模型或表结构（ADR-0002 §3 锁③ 冻结契约）。
 */
class ApiEnvironmentQueryService
{
    /**
     * 表单「测试环境」选项：{id: "环境名"}。
     */
    public function nameIdOptions(): Collection
    {
        return ApiEnvironment::pluck('name', 'id');
    }

    /**
     * 默认环境 id（无默认返回 null）。
     */
    public function defaultId(): ?int
    {
        return ApiEnvironment::where('is_default', true)->first()?->id;
    }
}
