# 阶段 2 Address 子域折叠实施计划

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 把扁平 `Domains\Address` 折叠为四层域模块 `app/Modules/Address/`，纯命名空间/移动、逻辑不动（ADR-0002 §4 阶段 2）。

**Architecture:** `Models`→`Infrastructure`、`Services`→`Application`、枚举/值对象→`Domain`、`Http` 保留。**逻辑不动**（锁④），仅改命名空间与 `use`。迁移冻结（AGENTS.md）→ 为 `CanonicalCode` 留旧命名空间兼容别名（expand-and-contract）。

**Tech Stack:** PHP 8.4 / Laravel 13 / Filament 5 / Pest 4 / MySQL 8.4（Docker 测试库）。

**Spec:** `docs/superpowers/specs/2026-12-05-phase2-crosssell-ownership-design.md`（§6.4 / §7.2 自包含子域）

## Global Constraints

- 折叠 = 纯命名空间/移动，**逻辑不动**；不新增/删除迁移（冻结）、不改表结构/契约（锁③）。
- 验收用 Docker `lafi-php-dev` + 测试库 `lafidemo_test`（**不触开发库**）。
- 每 Task 独立可回滚 commit（锁④）；先补行为契约测试（锁①）。
- 迁移冻结：**不得编辑** `database/migrations/*`；因 migration 引用 `CanonicalCode`，须留旧命名空间兼容别名。

## Review Focus

- 折叠后 `migrate:fresh --seed` 是否仍绿（migration 引用 `CanonicalCode`，靠兼容别名解析）——Task 3 必须实跑 `migrate:fresh --seed`。
- 路由 `open/addresses/*` 与 `/public-address` 折叠后是否仍 200（行为锁测试覆盖）。
- 旧命名空间 `App\Modules\Domains\Address\*` 是否被 `class_alias` 兜底（迁移引用），无遗漏。

---

### Task 1: 补 Address 行为契约测试（锁①）

**Files:**
- Create: `tests/Feature/Modules/Address/AddressApiTest.php`

**Interfaces:**
- Consumes: 无（先锁现行为）
- Produces: 行为锁测试（折叠后原样绿）

- [ ] **Step 1: 写行为锁测试（公开地址 API + 公共页）**

```php
<?php

use App\Modules\Domains\Address\Models\Address;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('open addresses index returns addresses', function (): void {
    Address::create(['name' => '中国', 'level' => 'country']);
    $this->getJson('/open/addresses')->assertOk()->assertJsonStructure(['data']);
});

test('open addresses children filters by parent', function (): void {
    $parent = Address::create(['name' => '中国', 'level' => 'country']);
    Address::create(['name' => '北京', 'parent_id' => $parent->id, 'level' => 'province']);
    $this->getJson('/open/addresses/children?parent_id='.$parent->id)
        ->assertOk()->assertJsonFragment(['name' => '北京']);
});

test('public-address page renders', function (): void {
    $this->get('/public-address')->assertOk();
});
```

- [ ] **Step 2: 运行确认通过（锁行为）**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test lafi-php-dev composer run test -- tests/Feature/Modules/Address/AddressApiTest.php`
Expected: 全部通过（锁住当前行为）

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Modules/Address/AddressApiTest.php
git commit -m "test(phase2): 锁 Address 公开 API / 公共页行为契约（折叠前）"
```

---

### Task 2: 折叠 Address 为四层模块（命名空间移动）

**Files:**
- Move `app/Modules/Domains/Address/Models/Address.php` → `app/Modules/Address/Infrastructure/Address.php`（namespace → `App\Modules\Address\Infrastructure`）
- Move `app/Modules/Domains/Address/Services/AddressService.php` → `app/Modules/Address/Application/AddressService.php`
- Move `app/Modules/Domains/Address/Enums/AddressLevel.php` → `app/Modules/Address/Domain/AddressLevel.php`
- Move `app/Modules/Domains/Address/Support/CanonicalCode.php` → `app/Modules/Address/Domain/CanonicalCode.php`
- Move `app/Modules/Domains/Address/Http/*` → `app/Modules/Address/Http/*`（namespace 同步）
- Modify（仅 `use` 更新）: `app/Filament/Admin/Pages/ViewAddressList.php`, `app/Modules/Exports/QueryExport.php`, `routes/laf/open.php`, `routes/laf/public-address.php`
- Create: `app/Modules/Domains/Address/Support/CanonicalCode.php`（**兼容别名**，供冻结 migration 解析）

**Interfaces:**
- Consumes: 无
- Produces: `App\Modules\Address\Infrastructure\Address`、`Application\AddressService`、`Domain\AddressLevel`、`Domain\CanonicalCode`

- [ ] **Step 1: 移动文件并更新命名空间**

用 `git mv` 移动，`declare(strict_types=1)` 下 namespace 改为对应四层层名；类名不变。`CanonicalCode` 兼容别名文件内容：

```php
<?php
declare(strict_types=1);
namespace App\Modules\Domains\Address\Support;
class_alias(\App\Modules\Address\Domain\CanonicalCode::class, __NAMESPACE__.'\\CanonicalCode');
```

- [ ] **Step 2: 更新外部 `use` 引用**

`ViewAddressList.php` / `QueryExport.php` / `open.php` / `public-address.php` 中 `App\Modules\Domains\Address\*` → 新命名空间（仅 `use` 行，逻辑不动）。

- [ ] **Step 3: 运行 Address 行为锁测试（折叠后原样绿）**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test lafi-php-dev composer run test -- tests/Feature/Modules/Address/AddressApiTest.php`
Expected: 全部通过（行为未变）

- [ ] **Step 4: 全量测试 + PHPStan**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test lafi-php-dev composer run test` 与 `composer run analyse -- --memory-limit=512M --debug`
Expected: 全绿（55 passed 基线不减）与 `[OK] No errors`

- [ ] **Step 5: Commit**

```bash
git add -A app/Modules/Address app/Modules/Domains/Address app/Filament/Admin/Pages/ViewAddressList.php app/Modules/Exports/QueryExport.php routes/laf/open.php routes/laf/public-address.php
git commit -m "refactor(phase2): 折叠 Domains\\Address 为四层域模块 app/Modules/Address

纯命名空间/移动（逻辑不动）：Models→Infrastructure、Services→Application、
枚举/值对象→Domain、Http 保留。迁移冻结 → CanonicalCode 留旧命名空间
兼容别名（expand-and-contract）。"
```

---

### Task 3: 空库安装验证 + 收尾

**Files:**
- 无（仅验证）

**Interfaces:**
- Consumes: Task 2 产物

- [ ] **Step 1: 空库安装 + 种子**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test lafi-php-dev php artisan migrate:fresh --seed`
Expected: 成功（migration 引用 CanonicalCode 经兼容别名解析，表结构零变化）

- [ ] **Step 2: 架构守卫 + 全量门禁**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test lafi-php-dev composer run test`（含 Architecture）与 `composer run analyse -- --memory-limit=512M --debug` 与 `composer run style`
Expected: 全绿

- [ ] **Step 3: Commit（如无代码改动则跳过）**

```bash
git status --short
```
Expected: 无未提交改动（Task 2 已含全部代码改动）

---

## 备注

- `Domains\Address` 折叠后，其余自包含子域（ApiTesting/Xinfutong/Base/Logging）与后续子域各为独立计划。
- 兼容别名 `Domains\Address\Support\CanonicalCode` 为临时保留（冻结迁移依赖），待迁移退役后再清理（记录为 deferred）。

---

## 执行结果（PR #21，已合并）

3 个 Task 全部完成：Address 折叠为 `app/Modules/Address/`（四层），行为契约测试先补锁、后重构原样绿；`migrate:fresh --seed` 空库安装通过（migration 引用的 `CanonicalCode` 靠兼容别名解析）。门禁 62 passed / 227 assertions、PHPStan `[OK]`、Pint `PASS`。

**Deferred**：`Address\Support\CanonicalCode` 因冻结迁移代码引用保持原位，不在本批删除。

**Deferred 已解决（PR 后续，2026-12-07）**：`CanonicalCode` 已收敛为 `App\Modules\Address\Domain\CanonicalCode`，`app/Modules/Domains/` 容器**彻底移除**（ADR-0002 §6 判据 1 满足）。

与上文 Step 计划的实现差异（实际实现更优，特此更正）：

- 计划原写「在旧位置 `Domains/Address/Support/` 留转发文件做兼容别名」——但该文件必须留在 `Domains/` 下，会与「消除 `Domains/` 容器」的目标自相矛盾。
- 实际改为：把 `class_alias()` 放进组合根 `App\Providers\AppServiceProvider::register()`，旧 FQCN 仍解析、但**不再需要任何 `Domains/` 目录**。
- 附带修正：`class_alias` **必须幂等**（`if (! class_exists(..., false))`）。测试进程内每个用例都重建应用实例并重跑 provider，第二次调用会对已存在别名抛 `Cannot redeclare class` 致命错误；单独跑测试文件不触发，仅全量套件暴露。
