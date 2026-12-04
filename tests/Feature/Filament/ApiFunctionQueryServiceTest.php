<?php

use App\Modules\Domains\ApiTesting\Models\ApiFunction;
use App\Modules\Domains\ApiTesting\Models\ApiModule;
use App\Modules\Domains\ApiTesting\Services\ApiFunctionQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * 阶段 1 行为锁：ApiInterfaceResource 表单/筛选的功能选项数据源。
 *
 * 重构 Filament 直查扁平 Models 时，功能下拉必须保持「模块 > 功能」标签
 * 与「功能名」筛选标签不变（ADR-0002 §3 锁① / §3.2 阶段 1）。
 */
test('api function options are labelled with their module prefix', function (): void {
    $module = ApiModule::create(['name' => 'Users', 'sort_order' => 1]);
    $function = ApiFunction::create([
        'module_id' => $module->id,
        'name' => 'Login',
        'sort_order' => 1,
    ]);

    $options = app(ApiFunctionQueryService::class)->optionsWithModule();

    expect($options->get($function->id))->toBe('Users > Login');
});

test('api function name/id filter options list function names', function (): void {
    $module = ApiModule::create(['name' => 'Users', 'sort_order' => 1]);
    $function = ApiFunction::create([
        'module_id' => $module->id,
        'name' => 'Login',
        'sort_order' => 1,
    ]);

    $options = app(ApiFunctionQueryService::class)->nameIdOptions();

    expect($options->get($function->id))->toBe('Login');
});
