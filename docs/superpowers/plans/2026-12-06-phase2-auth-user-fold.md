# 阶段 2 Auth / User 子域折叠实施计划

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 把扁平 `Domains\Auth` 与 `Domains\User` 折叠为独立四层域模块 `app/Modules/Auth/` 与 `app/Modules/User/`，纯命名空间/移动、逻辑不动（ADR-0002 §4 阶段 2）。

**Architecture:** `Models`→`Infrastructure`、`Repositories`（接口+实现）→`Infrastructure`（持久化端口与实现同层，避免 Domain→Infrastructure 倒置与 Infrastructure→Application 倒置）、`Services`/`Data`/`Events`→`Application`、`Enums`→`Domain`（保持纯）、`Http` 保留。**逻辑不动**（锁④），仅改命名空间与 `use`。无迁移依赖。

**Tech Stack:** PHP 8.4 / Laravel 13 / Filament 5 / Pest 4 / MySQL 8.4（Docker 测试库）。

**Spec:** `docs/superpowers/specs/2026-12-05-phase2-crosssell-ownership-design.md`（§6.4 / §7.2）

## Global Constraints

- 折叠 = 纯命名空间/移动，**逻辑不动**；不新增/删除迁移（冻结）、不改表结构/契约（锁③）。
- 验收用 Docker `lafi-php-dev` + 测试库 `lafidemo_test`（**不触开发库**），测试须 `-e CACHE_STORE=array`。
- 每 Task 独立可回滚 commit（锁④）；**先补行为契约测试**（锁①）。
- `Domains\Auth\Models\Admin`、`Domains\User\Models\Customer` 被 `config/auth.php`、`AppServiceProvider`、Filament 资源、Seeder 声明式引用 → 仅更新 `use`/类名字符串。

## Review Focus

- 折叠后 JWT 认证（`/api/register`、`/api/login`）仍返回 token（行为锁）。
- `/api/users` 未认证仍 401/403（路由+中间件锁）。
- Filament Admin 面板仍渲染（AdminPanelSmokeTest）；`config/auth.php` 的 guard/model 绑定仍生效。
- 旧命名空间 `App\Modules\Domains\Auth\*` / `Domains\User\*` 零残留（grep）。

---

### Task 1: 补 Auth + User 行为契约测试（锁①）

**Files:**
- Create: `tests/Feature/Modules/Auth/AuthApiTest.php`
- Create: `tests/Feature/Modules/User/UserApiTest.php`

**Interfaces:**
- Consumes: 无（先锁现行为）
- Produces: 行为锁测试（折叠后原样绿）

- [ ] **Step 1: 写 Auth 行为锁**

```php
<?php

use App\Modules\Auth\Infrastructure\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('api register creates admin and returns token', function (): void {
    $this->postJson('/api/register', [
        'name' => 'Admin', 'email' => 'a@x.dev', 'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertSuccessful()->assertJsonStructure(['data' => ['user', 'token', 'token_type', 'expires_in']]);
});

test('api login returns token for valid credentials', function (): void {
    Admin::create(['name' => 'Admin', 'email' => 'b@x.dev', 'password' => 'password123']);

    $this->postJson('/api/login', ['email' => 'b@x.dev', 'password' => 'password123'])
        ->assertSuccessful()->assertJsonStructure(['data' => ['user', 'token', 'token_type', 'expires_in']]);
});
```

- [ ] **Step 2: 写 User 行为锁**

```php
<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('api users index requires admin-api auth', function (): void {
    $this->getJson('/api/users')->assertStatus(401);
});
```

- [ ] **Step 3: 运行确认通过（锁行为）**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test -- tests/Feature/Modules/Auth/AuthApiTest.php tests/Feature/Modules/User/UserApiTest.php`
Expected: 全部通过。若 `/api/users` 实际状态非 401（如 403），以实测值修正断言（锁住真实行为）。

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Modules
git commit -m "test(phase2): 锁 Auth JWT 认证与 User 路由授权行为契约（折叠前）"
```

---

### Task 2: 折叠 Auth 为四层模块（命名空间移动）

**Files:**
- Move `Models/Admin` → `Infrastructure/`；`Repositories/{AdminRepositoryInterface,AdminRepository}` → `Infrastructure/`
- Move `Services/AuthService`、`Data/{AuthResult,LoginData,RegisterData}`、`Events/AdminRegistered` → `Application/`
- Move `Enums/AdminRole` → `Domain/`
- Move `Http/**` → `app/Modules/Auth/Http/**`
- Modify（仅 `use` 更新）: `app/Filament/Admin/Concerns/HasExportAction.php`、`app/Modules/Base/Infrastructure/AdminAuditLog.php`、`app/Modules/Domains/Notification/Listeners/{SendLowStockNotification,SendOrderStatusNotification}.php`、`app/Modules/Domains/Notification/Models/AdminNotification.php`、`app/Providers/AppServiceProvider.php`、`config/auth.php`、`database/seeders/DemoAccountsSeeder.php`、`routes/laf/api.php`、`tests/Feature/Modules/Auth/AuthApiTest.php`

**Interfaces:**
- Consumes: 无
- Produces: `App\Modules\Auth\{Infrastructure\*,Application\*,Domain\*,Http\*}`

- [ ] **Step 1: git mv + 更新命名空间**（perl，`\\` 匹配字面反斜杠）

```bash
mkdir -p app/Modules/Auth/{Infrastructure,Application,Domain,Http/Controllers,Http/Requests,Http/Resources}
# Domains\Auth\Models\  → Auth\Infrastructure\
# Domains\Auth\Repositories\ → Auth\Infrastructure\
# Domains\Auth\Services\ → Auth\Application\
# Domains\Auth\Data\    → Auth\Application\
# Domains\Auth\Events\  → Auth\Application\
# Domains\Auth\Enums\   → Auth\Domain\
# Domains\Auth\Http\    → Auth\Http\
```

- [ ] **Step 2: 更新外部引用（`use` + 类名字符串）**

`config/auth.php` 的 guard/model、`AppServiceProvider`、Filament、Seeder、routes、Notification 监听器。

- [ ] **Step 3: 运行 Auth 行为锁 + 全量门禁**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test` 与 `composer run analyse -- --memory-limit=512M --debug` 与 `composer run style`
Expected: 全绿（58 passed 基线不减）、`[OK] No errors`、`PASS`

- [ ] **Step 4: 确认旧命名空间零残留**

Run: `grep -rn 'Domains\\Auth' app routes database config resources tests`
Expected: 无输出

- [ ] **Step 5: Commit**

```bash
git add -A app/Modules/Auth app/Modules/Domains/Auth app/Providers config database/seeders routes tests
git commit -m "refactor(phase2): 折叠 Domains\\Auth 为四层域模块 app/Modules/Auth

纯命名空间/移动（逻辑不动）：Models/Repositories→Infrastructure、
Services/Data/Events→Application、Enums→Domain、Http 保留。
config/auth.php、AppServiceProvider、Filament、Seeder、routes、
Notification 监听器 use 同步更新。无迁移依赖。"
```

---

### Task 3: 折叠 User 为四层模块（命名空间移动）

**Files:**
- Move `Models/Customer` → `Infrastructure/`；`Repositories/{CustomerRepositoryInterface,CustomerRepository}` → `Infrastructure/`
- Move `Services/CustomerService`、`Data/{4}`、`Events/{3}` → `Application/`
- Move `Enums/CustomerStatus` → `Domain/`
- Move `Http/**` → `app/Modules/User/Http/**`
- Modify（仅 `use` 更新）: `app/Filament/Admin/Resources/CustomerResource.php`、`app/Filament/Admin/Resources/CustomerResource/CustomerExporter.php`、`app/Providers/AppServiceProvider.php`、`config/auth.php`、`routes/laf/user.php`、`tests/Feature/Modules/User/UserApiTest.php`

**Interfaces:**
- Consumes: 无
- Produces: `App\Modules\User\{Infrastructure\*,Application\*,Domain\*,Http\*}`

- [ ] **Step 1: git mv + 更新命名空间**

```bash
mkdir -p app/Modules/User/{Infrastructure,Application,Domain,Http/Controllers,Http/Requests,Http/Resources}
# Domains\User\Models\ → User\Infrastructure\
# Domains\User\Repositories\ → User\Infrastructure\
# Domains\User\Services\ → User\Application\
# Domains\User\Data\ → User\Application\
# Domains\User\Events\ → User\Application\
# Domains\User\Enums\ → User\Domain\
# Domains\User\Http\ → User\Http\
```

- [ ] **Step 2: 更新外部引用**

CustomerResource/CustomerExporter、AppServiceProvider、config/auth.php、routes/laf/user.php。

- [ ] **Step 3: 运行 User 行为锁 + 全量门禁**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test` 与 `composer run analyse -- --memory-limit=512M --debug` 与 `composer run style`
Expected: 全绿（基线不减）、`[OK] No errors`、`PASS`

- [ ] **Step 4: 确认旧命名空间零残留**

Run: `grep -rn 'Domains\\User' app routes database config resources tests`
Expected: 无输出

- [ ] **Step 5: Commit**

```bash
git add -A app/Modules/User app/Modules/Domains/User app/Providers config routes tests
git commit -m "refactor(phase2): 折叠 Domains\\User 为四层域模块 app/Modules/User

纯命名空间/移动（逻辑不动）：Models/Repositories→Infrastructure、
Services/Data/Events→Application、Enums→Domain、Http 保留。
CustomerResource/CustomerExporter、AppServiceProvider、config/auth.php、
routes/laf/user.php use 同步更新。无迁移依赖。"
```

---

### Task 4: 空库安装验证 + 收尾

**Files:** 无（仅验证）

**Interfaces:** Consumes: Task 2/3 产物

- [ ] **Step 1: 空库安装 + 种子**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev php artisan migrate:fresh --seed`
Expected: 成功（表结构零变化）

- [ ] **Step 2: 架构守卫 + 全量门禁**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test`
Expected: 全绿（58+ passed 基线不减）

- [ ] **Step 3: Commit（如无代码改动则跳过）**

```bash
git status --short
```
Expected: 无未提交改动

---

## 备注

- **Repositories 放 Infrastructure 的裁定**：接口与实现同层——接口签名引用 Eloquent 模型，放 Domain 会造成 Domain→Infrastructure 倒置；放 Application 又会让 Infrastructure 实现 Application 端口（反方向倒置）。两者皆在 Infrastructure，Application 服务从该处 import（与 Eloquent 模型同层，符合现有 Application→Infrastructure 模式）。
- **Data/Events 放 Application**：AuthResult/CustomerData/各 Event 均引用 Eloquent 模型，放 Domain 会造成倒置；Domain 仅保留纯枚举（与 Catalog/Inventory 惯例一致）。
- Auth/User 是阶段 2 第一个**非自包含**子域（有 config/provider/Filament/Seeder 声明式引用）；下一步为电商核心（Catalog/Cart/Order/Payment/AfterSale/Fulfillment）与 CrossSell。

## 执行结果与后续发现（2026-12-06）

PR #23 已合并（merge commit `6ac3309`），main 门禁绿：62 passed / 227 assertions、analyse `[OK]`、style `PASS`、空库 `migrate:fresh --seed` 成功。

### Deferred：`Base` 日志孤岛（待下一批次清理，独立 PR）

#17 把 Logging 折叠进 `Base` 时留下了**两套并行实现**，其中 `Base` 那套是无人引用的重复代码：

| | 活跃实现（被引用） | 孤岛副本（无外部引用） |
|---|---|---|
| 业务日志模型 | `Domains\Logging\Models\BusinessLog`（`business_logs`） | `Base\Infrastructure\BusinessLog`（同表） |
| 请求日志模型 | `Domains\Logging\Models\RequestLog`（`request_logs`） | `Base\Infrastructure\RequestLog`（同表） |
| 日志枚举 | `Domains\Logging\Enums\LogLevel` | `Base\Domain\LogLevel` |
| 日志服务 | `Domains\Logging\Services\LogService` | `Base\Application\LogService` |
| Facade | `Domains\Logging\Facades\Log` | `Base\Application\Log` |

- 活跃实现被 `BusinessLogResource`、`LoggingResource`、`app/Modules/helpers.php` 引用；孤岛副本仅被 `Base/` 内部自身引用（含 `Factories\{BusinessLog,RequestLog}Factory`），`composer.json` 无 Facade 别名把它挂进容器。
- `Base\Infrastructure\AdminAuditLog` 与 `Base\Infrastructure\Factories` 之外的其余部分构成自闭环。
- **处置建议**：单独 PR 删除 `Base` 日志孤岛（`Application/{Log,LogService}`、`Domain/LogLevel`、`Infrastructure/{BusinessLog,RequestLog}`、`Infrastructure/Factories/*`），保留 `Domains\Logging\*` 为 Logging 折叠时的活跃源；或在 `Domains\Logging` 折叠时改以 `Base` 为规范位置并回改 3 处引用。**不可与本次纯命名空间折叠混合**（违反锁④）。
