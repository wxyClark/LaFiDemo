<?php

use App\Modules\Address\Application\AddressService;
use App\Modules\Address\Infrastructure\Address;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * AddressService::mergeAddresses 增量合并语义（#15 移植新增）。
 *
 * 覆盖三类：新增 / 更新 / 已存在无需更新，并验证：
 * - 父级先于子级处理（按 level_num 分组），同批内父子关系可正确解析 parent_id；
 * - importAddresses(replace: true) 旧语义保持（清空重建）。
 */
function addressRow(string $code, string $name, string $level, int $levelNum, ?string $parentCode = null): array
{
    return [
        'code' => $code,
        'name' => $name,
        'level' => $level,
        'level_num' => $levelNum,
        'parent_code' => $parentCode,
        'pinyin' => null,
        'sort' => 0,
    ];
}

test('mergeAddresses 新增/更新/跳过三类且父级先于子级解析 parent_id', function (): void {
    /** @var TestCase $this */
    $service = app(AddressService::class);

    // 基线：北京（省级）+ 北京市辖区（市级）
    $service->importAddresses([
        addressRow('110000', '北京市', 'province', 1),
        addressRow('110100', '北京市辖区', 'city', 2, '110000'),
    ], 'mca');

    // 增量合并：
    //  - 110000 未变 -> 跳过
    //  - 110100 名称变了 -> 更新
    //  - 110101 新增（父 110100 在同批，且是"已存在"的子级）-> 新增，parent_id 应指向 110100
    [$inserted, $updated, $skipped] = $service->mergeAddresses([
        addressRow('110000', '北京市', 'province', 1),
        addressRow('110100', '北京市辖区（更新）', 'city', 2, '110000'),
        addressRow('110101', '东城区', 'district', 3, '110100'),
    ], 'mca');

    expect($inserted)->toBe(1)
        ->and($updated)->toBe(1)
        ->and($skipped)->toBe(1);

    $beijing = Address::query()->where('code', '110000')->first();
    $city = Address::query()->where('code', '110100')->first();
    $dongcheng = Address::query()->where('code', '110101')->first();

    expect($beijing->name)->toBe('北京市')
        ->and($city->name)->toBe('北京市辖区（更新）')
        ->and($dongcheng->parent_id)->toBe($city->id)
        ->and($city->parent_id)->toBe($beijing->id);
});

test('importAddresses 默认 replace 语义保持（清空重建）', function (): void {
    /** @var TestCase $this */
    $service = app(AddressService::class);

    $service->importAddresses([
        addressRow('110000', '北京市', 'province', 1),
    ], 'mca');

    // 第二次 replace 导入只含另一个省 -> 旧行应被清空
    $service->importAddresses([
        addressRow('310000', '上海市', 'province', 1),
    ], 'mca');

    expect(Address::count())->toBe(1)
        ->and(Address::query()->where('code', '110000')->exists())->toBeFalse()
        ->and(Address::query()->where('code', '310000')->exists())->toBeTrue();
});
