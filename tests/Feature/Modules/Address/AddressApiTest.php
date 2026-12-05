<?php

use App\Modules\Address\Infrastructure\Address;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * 阶段 2 行为锁：Address 公开 API 与公共页。
 *
 * 折叠 Domains\Address 为四层模块时，这些行为必须原样保持
 * （ADR-0002 §3 锁① / §3.2 阶段 2：纯命名空间移动，逻辑不动）。
 */
test('open addresses index returns addresses', function (): void {
    /** @var TestCase $this */
    Address::create(['code' => 'CN', 'name' => '中国', 'level' => 'country']);

    $this->getJson('/open/addresses')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

test('open addresses children filters by parent', function (): void {
    /** @var TestCase $this */
    $parent = Address::create(['code' => 'CN', 'name' => '中国', 'level' => 'country']);
    Address::create(['code' => 'CN-BJ', 'name' => '北京', 'parent_id' => $parent->id, 'level' => 'province']);

    $this->getJson('/open/addresses/children?parent_id='.$parent->id)
        ->assertOk()
        ->assertJsonFragment(['name' => '北京']);
});

test('public-address page renders', function (): void {
    /** @var TestCase $this */
    $this->get('/public-address')->assertOk();
});
