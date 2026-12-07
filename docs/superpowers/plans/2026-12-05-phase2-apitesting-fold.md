# 阶段 2 ApiTesting 子域折叠实施计划

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 把扁平 `Domains\ApiTesting` 折叠为四层域模块 `app/Modules/ApiTesting/`，纯命名空间/移动、逻辑不动（ADR-0002 §4 阶段 2）。

**Architecture:** `Models`→`Infrastructure`、`Services`→`Application`（含阶段 1 的 3 个查询服务）、`Enums`→`Domain`。**逻辑不动**（锁④），仅改命名空间与 `use`。无路由/控制器/迁移依赖（较 Address 更简单）。

**Tech Stack:** PHP 8.4 / Laravel 13 / Filament 5 / Pest 4 / MySQL 8.4（Docker 测试库）。

**Spec:** `docs/superpowers/specs/2026-12-05-phase2-crosssell-ownership-design.md`（§6.4 / §7.2 自包含子域）

## Global Constraints

- 折叠 = 纯命名空间/移动，**逻辑不动**；不新增/删除迁移（冻结）、不改表结构/契约（锁③）。
- 验收用 Docker `lafi-php-dev` + 测试库 `lafidemo_test`（**不触开发库**），测试须 `-e CACHE_STORE=array`（容器 shell 泄漏 redis，phpunit.xml 不覆盖）。
- 每 Task 独立可回滚 commit（锁④）；行为锁已由阶段 1 的查询服务测试提供（锁①）。

## Review Focus

- 折叠后 5 个 Filament 资源（ApiEnvironment/ApiInterface/ApiModule/ApiTestCase/ApiTestResult）仍渲染（AdminPanelSmokeTest + 查询服务行为锁）。
- 阶段 1 的 3 个查询服务测试（ApiFunctionQueryServiceTest / ApiTestCaseQueryServiceTest）折叠后原样绿。
- 旧命名空间 `App\Modules\Domains\ApiTesting\*` 零残留（grep）。

---

### Task 1: 折叠 ApiTesting 为四层模块（命名空间移动）

**Files:**
- Move `Domains/ApiTesting/Models/{ApiEnvironment,ApiFunction,ApiInterface,ApiModule,ApiTestBatch,ApiTestCase,ApiTestResult}.php` → `app/Modules/ApiTesting/Infrastructure/`（namespace → `App\Modules\ApiTesting\Infrastructure`）
- Move `Domains/ApiTesting/Services/{ApiEnvironmentQueryService,ApiFunctionQueryService,ApiInterfaceQueryService,TestExecutorService}.php` → `app/Modules/ApiTesting/Application/`（namespace → `App\Modules\ApiTesting\Application`）
- Move `Domains/ApiTesting/Enums/{AuthType,HttpMethod,TestStatus}.php` → `app/Modules/ApiTesting/Domain/`（namespace → `App\Modules\ApiTesting\Domain`）
- Modify（仅 `use`/namespace 更新）: `app/Filament/Admin/Resources/{ApiEnvironmentResource,ApiInterfaceResource,ApiModuleResource,ApiTestCaseResource,ApiTestResultResource}.php`、`tests/Feature/Filament/{ApiFunctionQueryServiceTest,ApiTestCaseQueryServiceTest}.php`

**Interfaces:**
- Consumes: 无
- Produces: `App\Modules\ApiTesting\Infrastructure\*`、`Application\*QueryService`、`Application\TestExecutorService`、`Domain\*`

- [ ] **Step 1: git mv + 更新命名空间**

```bash
mkdir -p app/Modules/ApiTesting/{Infrastructure,Application,Domain}
# 每个文件 git mv 后，namespace 改为对应四层层名（perl 批量替换）：
#   App\Modules\Domains\ApiTesting\Models\  → App\Modules\ApiTesting\Infrastructure\
#   App\Modules\Domains\ApiTesting\Services\ → App\Modules\ApiTesting\Application\
#   App\Modules\Domains\ApiTesting\Enums\    → App\Modules\ApiTesting\Domain\
# 文件内 use App\Modules\Domains\ApiTesting\{Models,Services,Enums}\ 同步替换。
```

- [ ] **Step 2: 更新外部引用（5 Filament 资源 + 2 测试）**

`Api*Resource.php` 与 `ApiFunctionQueryServiceTest`/`ApiTestCaseQueryServiceTest` 中 `App\Modules\Domains\ApiTesting\*` → 新命名空间（仅 `use` 行，逻辑不动）。

- [ ] **Step 3: 运行行为锁测试（折叠后原样绿）**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test -- tests/Feature/Filament/ApiFunctionQueryServiceTest.php tests/Feature/Filament/ApiTestCaseQueryServiceTest.php tests/Feature/Filament/AdminPanelSmokeTest.php`
Expected: 全部通过（行为未变）

- [ ] **Step 4: 全量门禁**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test` 与 `composer run analyse -- --memory-limit=512M --debug` 与 `composer run style`
Expected: 全绿（58 passed 基线不减）、`[OK] No errors`、`PASS`

- [ ] **Step 5: 确认旧命名空间零残留**

Run: `grep -rn 'Domains\\\\ApiTesting' app routes database config resources tests`
Expected: 无输出

- [ ] **Step 6: Commit**

```bash
git add -A app/Modules/ApiTesting app/Modules/Domains/ApiTesting app/Filament/Admin/Resources tests/Feature/Filament
git commit -m "refactor(phase2): 折叠 Domains\\ApiTesting 为四层域模块 app/Modules/ApiTesting

纯命名空间/移动（逻辑不动）：Models→Infrastructure、Services→Application、
Enums→Domain。含阶段 1 的 3 个查询服务。5 个 Filament 资源与 2 个查询
服务测试的 use 同步更新。无路由/控制器/迁移依赖。"
```

---

### Task 2: 空库安装验证 + 收尾

**Files:**
- 无（仅验证）

**Interfaces:**
- Consumes: Task 1 产物

- [ ] **Step 1: 空库安装 + 种子**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev php artisan migrate:fresh --seed`
Expected: 成功（表结构零变化）

- [ ] **Step 2: 架构守卫 + 全量门禁**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test`
Expected: 全绿（58 passed 基线不减）

- [ ] **Step 3: Commit（如无代码改动则跳过）**

```bash
git status --short
```
Expected: 无未提交改动（Task 1 已含全部代码改动）

---

## 备注

- `Domains\ApiTesting` 折叠后，其余自包含子域（Xinfutong/Base/Logging）与后续子域（Auth/User/Catalog/Cart/Order/Payment/AfterSale/Fulfillment/CrossSell）各为独立计划。
- 与 Address 不同，ApiTesting **无冻结迁移依赖**，故旧命名空间可完全清零。

---

## 执行结果（PR #22，已合并）

ApiTesting 折叠为 `app/Modules/ApiTesting/`（四层）。纯命名空间/移动，无逻辑变化。门禁 62 passed / 227 assertions、PHPStan `[OK]`、Pint `PASS`。
