<?php

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 升级路径验证（ADR-0002 §6 完成判据 4）
 *
 * 此前 CI 只跑 `migrate:fresh --seed`（空库安装），**升级路径从未被验证**。
 * 折叠期间迁移目录冻结（只增不改不删）是刻意保护，但没有任何测试守住
 * 「从旧 schema 增量推进到 head 仍能复现 head schema」。
 *
 * 方法：
 *   A. 空库 `migrate:fresh` -> schema 快照 A（空库安装基准）
 *   B. 清空后，先只应用**前一半**迁移（中期基线），再让 `migrate` 增量应用其余
 *      -> schema 快照 B
 *   C. 断言 A === B
 *
 * 为何手动分批：`migrate:fresh` 把全部迁移打进**单个批次**，`--step` 无法
 * 切出中期基线，故直接驱动 Migrator API 分两批。
 *
 * 守住的未来风险：某个新迁移的 `up()` 只在空库状态下成立（例如依赖表尚不存在、
 * 或 `Schema::hasColumn` 条件判断走错分支），空库安装测不出、升级时才会炸。
 */
/** Laravel 自身记账表，非业务 schema，从快照中排除。 */
const BOOKKEEPING_TABLES = ['migrations'];

/**
 * 当前连接**所在数据库**的基表清单（排除记账表）。
 *
 * 两点坑：
 * - 不用 `Schema::getTableListing()`——本库下它返回跨 schema 的限定名
 *   （如 `lafidemo_dev.*`），会把开发库的表混进来。
 * - 不用 `array_column(select('SHOW TABLES'), 0)`——Laravel 默认 `PDO::FETCH_OBJ`，
 *   结果行是 stdClass，数字索引取不到，恒返回空数组。
 */
function upgradePathTables(): array
{
    $dbName = DB::connection('mysql')->getDatabaseName();

    $rows = DB::connection('mysql')->select(
        'SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = ? ORDER BY table_name',
        [$dbName, 'BASE TABLE'],
    );

    $tables = [];
    foreach ($rows as $row) {
        // 结果行的键大小写由服务端决定（实测为 TABLE_NAME），故取第一个值而非按名取值
        $tables[] = current((array) $row);
    }

    return array_values(array_diff($tables, BOOKKEEPING_TABLES));
}

/** 快照当前连接 schema（表 -> 列/索引/外键的规范化数组），按表名排序。 */
function upgradePathSchemaSnapshot(): array
{
    $builder = Schema::connection('mysql');
    $snapshot = [];

    foreach (upgradePathTables() as $name) {
        $snapshot[$name] = [
            'columns' => array_map(static fn ($c) => (array) $c, $builder->getColumns($name)),
            'indexes' => array_map(static fn ($i) => (array) $i, $builder->getIndexes($name)),
            'foreign_keys' => array_map(static fn ($f) => (array) $f, $builder->getForeignKeys($name)),
        ];
    }

    ksort($snapshot);

    return $snapshot;
}

test('增量升级从中期基线可复现空库安装的 schema', function (): void {
    $fresh = upgradePathSchemaSnapshotAfterFresh();
    expect($fresh)->not->toBeEmpty('空库安装未产生任何表，检查迁移路径配置');

    try {
        $upgraded = upgradePathSchemaSnapshotFromBaseline();
    } finally {
        // 本测试会 wipe/rollback 共享测试库；无论断言成败都要留在 head 状态，
        // 否则同进程的后续用例（RefreshDatabase 每进程只 migrate 一次）会踩空库。
        Artisan::call('migrate', ['--force' => true]);
    }

    $mismatched = [];
    foreach ($fresh as $table => $structure) {
        if (($upgraded[$table] ?? null) !== $structure) {
            $mismatched[] = $table;
        }
    }

    $missing = array_diff_key($fresh, $upgraded);
    $extra = array_diff_key($upgraded, $fresh);

    $problems = [];
    if ($missing !== []) {
        $problems[] = '升级后缺失表：'.implode(', ', array_keys($missing));
    }
    if ($extra !== []) {
        $problems[] = '升级后多出表：'.implode(', ', array_keys($extra));
    }
    if ($mismatched !== []) {
        $problems[] = '升级后结构不一致的表：'.implode(', ', $mismatched);
    }

    if ($problems !== []) {
        throw new RuntimeException(implode('；', $problems));
    }
})->group('database');

/** 空库安装后的 schema 快照（同时作为基准，且留在 head 状态供后续测试使用）。 */
function upgradePathSchemaSnapshotAfterFresh(): array
{
    expect(Artisan::call('migrate:fresh', ['--force' => true]))->toBe(0);

    return upgradePathSchemaSnapshot();
}

/** 清空 -> 只应用前一半迁移（中期基线）-> 增量应用其余，返回升级后的 schema 快照。 */
function upgradePathSchemaSnapshotFromBaseline(): array
{
    expect(Artisan::call('migrate:rollback', ['--force' => true]))->toBe(0);
    expect(upgradePathTables())->toBe([]);

    /** @var array<string, string> $all name => 文件路径，按迁移名排序 */
    $all = app(Migrator::class)->getMigrationFiles([database_path('migrations')]);
    $names = array_keys($all);
    $count = count($names);

    expect($count)->toBeGreaterThan(1);

    $baseline = array_slice($names, 0, intdiv($count, 2));
    $baselineFiles = array_map(static fn (string $name): string => $all[$name], $baseline);

    /** @var int $batch Migrator::run 返回批次号 */
    $batch = app(Migrator::class)->run($baselineFiles);
    expect($batch)->toBeGreaterThan(0);

    // 机制级断言：基线必须是**部分** schema（否则"两阶段"退化为空转，测试失去意义）
    $baselineCount = count(upgradePathTables());
    expect($baselineCount)->toBeGreaterThan(0);

    expect(Artisan::call('migrate', ['--force' => true]))->toBe(0);

    expect(count(upgradePathTables()))->toBeGreaterThan($baselineCount);

    return upgradePathSchemaSnapshot();
}
