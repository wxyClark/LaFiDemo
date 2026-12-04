<?php

use App\Modules\Domains\ApiTesting\Models\ApiEnvironment;
use App\Modules\Domains\ApiTesting\Models\ApiFunction;
use App\Modules\Domains\ApiTesting\Models\ApiInterface;
use App\Modules\Domains\ApiTesting\Models\ApiModule;
use App\Modules\Domains\ApiTesting\Services\ApiEnvironmentQueryService;
use App\Modules\Domains\ApiTesting\Services\ApiInterfaceQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * 阶段 1 行为锁：ApiTestCaseResource 表单的接口/环境选项数据源。
 *
 * 重构 Filament 直查扁平 Models 时，接口下拉（模块 > 功能 > 接口）、
 * 环境下拉与默认环境必须不变（ADR-0002 §3 锁① / §3.2 阶段 1）。
 */
test('api interface options are labelled with module and function prefix', function (): void {
    $module = ApiModule::create(['name' => 'Users', 'sort_order' => 1]);
    $function = ApiFunction::create(['module_id' => $module->id, 'name' => 'Login', 'sort_order' => 1]);
    $interface = ApiInterface::create([
        'function_id' => $function->id,
        'name' => 'POST Login',
        'method' => 'POST',
        'path' => '/api/login',
        'sort_order' => 1,
    ]);

    $options = app(ApiInterfaceQueryService::class)->optionsWithModule();

    expect($options->get($interface->id))->toBe('Users > Login > POST Login');
});

test('api environment name/id options list environment names', function (): void {
    $environment = ApiEnvironment::create([
        'name' => 'Staging',
        'base_url' => 'https://staging.example.com',
        'is_default' => false,
    ]);

    $options = app(ApiEnvironmentQueryService::class)->nameIdOptions();

    expect($options->get($environment->id))->toBe('Staging');
});

test('api environment default id returns the default environment', function (): void {
    ApiEnvironment::create(['name' => 'Prod', 'base_url' => 'https://prod.example.com', 'is_default' => false]);
    $default = ApiEnvironment::create(['name' => 'Staging', 'base_url' => 'https://staging.example.com', 'is_default' => true]);

    expect(app(ApiEnvironmentQueryService::class)->defaultId())->toBe($default->id);
});
