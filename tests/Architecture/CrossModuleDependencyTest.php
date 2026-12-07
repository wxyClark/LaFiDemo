<?php

declare(strict_types=1);

/*
 * ADR-0001 §e / ADR-0002 e 的静态兜底 —— 意图口径（业务模块边界）。
 *
 * 规则：`app/Modules/**` 内的业务代码，不得 use 其他模块（四层域模块
 * Tenancy/Catalog/Inventory）的 Infrastructure\ 持久化层；跨模块业务只允许
 * 经目标模块公开 Application\ 用例或只读查询接口。
 *
 * 范围说明（意图口径，ADR-0002 收敛清单）：
 * - 本测试只守「业务模块之间的边界」。**结构性/声明式**引用不在业务边界范围内，
 *   不作为违规（ADR-0001 §h 约束的是业务动作）：
 *   - Filament `$model` 绑定、组合根 Gate::policy 注册；
 *   - 导入方自身属 `Infrastructure/` 层（Eloquent 关联 `belongsTo`/`hasMany`、
 *     `newFactory()`/`::factory()`）——属数据映射，非业务动作。
 * - 业务动作（`Application/`、`Domain/`、`Http/` 层导入方）直取其他四层模块的
 *   `Infrastructure\` 仍违规；必须经目标模块公开 `Application\` 用例或只读查询接口。
 * - **Filament 入口层（`app/Filament/**`）不在本守卫范围**：本测试只扫 `app/Modules/**`。
 *   Filament 的约束口径见 ADR-0002 §6 判据 3（2026-12-07 裁定：只约束业务动作，
 *   `$model`/`::class`/类型提示等声明式引用豁免），当前为文档口径、未机器强制。
 * - 扁平遗留模块（Domains/*、CrossSell/*）的跨子域 Models\ 直取与跨容器引用属**遗留债**，
 *   已于阶段 2 折叠（PR #28/#30）收敛；跨模块 Catalog\Infrastructure\ 直取的 no-growth
 *   快照于 PR #33 清空，现为**零违规、空快照**。新增任何跨模块直取（非豁免）即阻断。
 *
 * 本测试为 lint 式架构守卫：扫描 app/Modules/ 下 PHP 文件的 use 语句，
 * 不依赖数据库/网络，可在任意顺序、任意引擎下运行。
 */

/**
 * ADR-0002 §f no-growth 快照：跨模块直取 Catalog\Infrastructure\* 的
 * **既有遗留债**（容忍；新增引用仍阻断）。
 *
 * 阶段 2 电商核心折叠后的 8 条遗留债已清零（5 条结构性引用归入 Infrastructure
 * 层豁免；3 条业务动作经 Catalog\Application 的 SkuQueries/AdjustSkuStock 用例）。
 * 快照现为空；新增任何跨模块 Infrastructure 直取（非豁免）即阻断。
 */
const LEGACY_INFRASTRUCTURE_REFS = [];

/**
 * 判断被 use 的命名空间是否命中「四层域模块」的持久化内部层。
 *
 * @return array{key: string, layer: string}|null
 */
function archFourLayerForbidden(string $namespace): ?array
{
    if (preg_match('#^App\\\\Modules\\\\(Tenancy|Catalog|Inventory)\\\\Infrastructure\\\\#', $namespace, $m)) {
        return ['key' => $m[1], 'layer' => 'Infrastructure'];
    }

    return null;
}

/** 由相对路径推导其所属四层模块 key；非四层模块代码返回 null。 */
function archFourLayerModuleKey(string $relPath): ?string
{
    if (preg_match('#app/Modules/(Tenancy|Catalog|Inventory)/#', $relPath, $m)) {
        return $m[1];
    }

    return null;
}

/**
 * 判断导入方是否属 Infrastructure 层（结构性数据映射：Eloquent 关联、工厂）。
 *
 * ADR-0001 §h 约束的是业务动作；Infrastructure 层的 `belongsTo`/`hasMany`
 * 关联与 `newFactory()`/`::factory()` 属数据映射，非业务动作 → 豁免。
 */
function archImporterIsInfrastructureLayer(string $relPath): bool
{
    return (bool) preg_match('#^app/Modules/[^/]+/Infrastructure/#', $relPath);
}

it('业务模块代码不得 use 其他四层域模块的 Infrastructure 层', function () {
    $violations = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Modules')));

    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $abs = $file->getPathname();
        $rel = ltrim(str_replace(base_path(), '', $abs), '/');
        $rel = str_replace('\\', '/', $rel);

        $src = file_get_contents($abs);
        if ($src === false) {
            continue;
        }

        preg_match_all(
            '#use\s+(?:function\s+|const\s+)?App\\\\Modules\\\\[A-Za-z0-9_\\\\]+\s*;#',
            $src,
            $matches
        );

        $importing = archFourLayerModuleKey($rel);

        foreach ($matches[0] as $stmt) {
            $namespace = rtrim(trim(preg_replace('#^use\s+(?:function\s+|const\s+)?#', '', $stmt)), ';');
            $target = archFourLayerForbidden($namespace);

            if ($target === null) {
                continue; // 目标非四层模块 Infrastructure -> 允许
            }

            if ($importing === $target['key']) {
                continue; // 本模块使用自己的 Infrastructure -> 允许
            }

            if (archImporterIsInfrastructureLayer($rel)) {
                continue; // 导入方属 Infrastructure 层（关联/工厂 = 结构性数据映射）-> 允许
            }

            $violations[] = sprintf('%s 依赖 %s（%s）', $rel, $namespace, $target['layer']);
        }
    }

    // no-growth（ADR-0002 §f）：快照内的既有遗留债容忍，快照外新增引用阻断。
    $unexpected = array_values(array_diff($violations, LEGACY_INFRASTRUCTURE_REFS));

    expect($unexpected)->toBe([]);
});
