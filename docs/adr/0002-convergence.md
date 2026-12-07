# ADR-0002 收敛方案

> 状态：**已执行（2026-12-07，阶段 0–3 全部完成，§6 四条完成判据满足）**
> 起草：2026-11-28
> 关联：[ADR-0002 模块布局对齐](0002-module-layout-alignment.md)（Accepted）
> 目的：把 `app/Modules/` 下并存的两套模块结构收敛为统一的四层域模块，兑现 ADR-0001 §e / ADR-0002 e 的模块边界。

---

## 1. 现状盘点（评审时点实测）

| 类别 | 规模 | 说明 |
|---|---|---|
| **四层域模块** | 3 个（Tenancy/Catalog/Inventory，27 文件） | 符合 ADR-0001 §b 标准，边界清晰 |
| **扁平遗留模块 `Domains/*`** | 15 子域 / 132 文件 | `Services/Models/Enums/Database/Http/Repositories` 扁平布局 |
| **扁平遗留模块 `CrossSell/*`** | 7 子域 / 38 文件 | 同上，且跨入 `Domains/*`（如 Notification→CrossSell） |
| **共享/支撑** | `Infrastructure/`(5)、`Dev/`(18)、`Exports/`(1)、`Jobs/`(1) | `Infrastructure/` 即 Shared Kernel 实际位置（ADR-0002 c） |
| **跨子域 `Models` use** | **100+ 处** | 扁平栈内部相互直取对方 `Models`；如 Order\Models 被 Payment/AfterSale/Fulfillment 引用 |
| **Filament 引用扁平栈** | **71 个文件** | Admin/Tenant 资源直接 `use` 子域 `Models`/`Enums`/`Services`（ADR-0001 §h 要求走 Application 用例，此处未满足） |
| **四层 Infrastructure 外部引用** | 4 文件 / 6 处 | Filament Tenant 3 资源 + `AppServiceProvider`；已在架构测试白名单（阶段 0） |

**结论**：遗留债集中在**扁平栈内部**（`Models` 直取）与 **Filament 入口直取**，规模远大于「少量白名单」。收敛必须分阶段、可回滚、每阶段可测。

### 1.1 遗留扁平结构（`Domains/*`、`CrossSell/*`）的优缺点

> 说明：遗留结构为「**域容器内按层平铺**」——每个子域下是 `Services/ Models/ Enums/ Database/ Http/ Repositories/` 扁平包，**无** `Domain/Application/Infrastructure/Http` 垂直分层；`Domains/` 与 `CrossSell/` 两个容器并列（故呈"两层"）。

**优点（为何它曾被采用）**：
1. **上手门槛低**：贴近框架默认习惯，无需学习四层分层（ADR-0001 §b「方案 B」代价的反面）。
2. **简单 CRUD 少仪式**：简单模块直接 `Services`+`Models` 即可，不用机械四层（与 rules「简单模块可省略 Domain 层」精神相容）。
3. **横向检索快**：同类文件（所有 `Services`、所有 `Models`）集中，按概念横向 grep 快。
4. **导航短**：嵌套层级少，快速定位。
5. **适合快速原型/早期迭代**：加一个模型/服务的摩擦小，落地快。

**缺点（为何它撑不起电商 SaaS 不变量）**：
1. **无领域边界**：`Services` 可直取他子域 `Models`（正是 100+ 处跨子域直取），"边界"无从表达，ADR-0001「目录即边界」失效。
2. **业务规则无唯一归属**：用例可被 Filament/Controller/API 任意复用或重复实现，逻辑易漂移（违反 AGENTS.md:16）。
3. **层间穿透**：持久化与领域逻辑混杂，无法脱离 DB 测领域规则、无法换持久化实现。
4. **不可机器校验**：无目录级规则，PHPStan/架构测试无从 hook（ADR-0001「命名空间级约定审查成本高」）。
5. **可测试性差**：金额/库存/状态机不变量未隔离到纯层，Unit 测试难，退化为集成测试。
6. **难演进/难拆服务**：无干净模块接缝，日后抽取域 = 穿越纠缠的 Models/Services。
7. **租户隔离/审计/Policy 难就近强制**：无模块级归属，被分散或跳过（当前跨租户/权限散落各入口）。
8. **命名与领域纠缠**：`Order` 同时在 `Domains` 与 `CrossSell`（命名重叠，权威不明）；`Base/Logging` 与 `Logging` 重复日志栈即症状。
9. **与既有规范冲突**：违反 ADR-0001（模块清单/四层/Shared 位置），文档与代码脱节，评审需特判。
10. **并行开发易冲突**：无目录即边界，多团队改同域更易冲突（ADR-0001 §a 反面）。
11. **技术债累积的根因**：正是它产生了本次 100+ 直取、71 处 Filament 耦合、重复日志栈。

### 1.2 调整后目标形态（与 ADR-0001 §a 目标清单一致）

```
app/Modules/
├─ Tenancy/  Catalog/  Inventory/            ← 已合规（四层）
├─ Order/  Payment/  Cart/  Checkout/        ← 由 Domains/* 折叠（四层）
├─ AfterSale/  Fulfillment/  Promotion/  Store/  Distribution/
├─ Infrastructure/    ← Shared Kernel（Money/Clock/ID/通用结果/BaseRepository）
├─ Dev/  Exports/  Jobs/                      ← 支撑模块
（不再有 Domains/、CrossSell/ 两套扁平结构）
```

每个业务模块 = 自包含四层：`Domain/`（实体/值对象/不变量）· `Application/`（用例/Policy，唯一对外入口）· `Infrastructure/`（Eloquent 模型/持久化/队列适配）· `Http/`（薄入口）。

关键行为变化：

| 维度 | 现状 | 调整后 |
|---|---|---|
| 模块结构 | 两套并存（四层 + 扁平 Domains/CrossSell） | **唯一**四层标准 |
| Filament | 71 个文件直接 `use` 子域 `Models`/`Enums` | 只经模块公开 `Application` 用例 |
| 跨模块访问 | 100+ 处直取对方 `Models` | 仅公开接口 / 只读查询投影 |
| 边界兜底 | 无自动化 | `tests/Architecture/` **CI 强制**（四层硬拦 + no-growth 快照） |
| 行为一致性 | 测试 15 文件、覆盖不足 | 行为契约测试锁定每个模块可观察行为 |
| 迁移 | 命名混杂 | 保留 `database/migrations/` 单目录，模块序前缀，表结构零变化 |
| 遗留债 | `Base/Logging` 与 `Logging` 重复日志栈 | 合并 |

### 1.3 这套规范的优点

1. **目录即边界，且被机器强制执行**：`tests/Architecture/` 在 CI 硬拦跨模块 `use` 对方 `Infrastructure`/`Models`，把 ADR-0001 §a 从"口头原则"升级为"可执行不变量"。
2. **业务规则只有一个家**：下单/扣库存/退款/支付回调集中在模块 `Application` 用例，API/Filament/Job/命令复用同一用例，杜绝逻辑漂移（AGENTS.md:16）。
3. **重构可逆、改动安全**：模块行为被契约测试锁死（§3 五道锁），改结构后原样通过即证明行为未变。
4. **可测试/可观测性提升**：跨租户拒绝、幂等、库存不变量、审计在模块内就近验证；配合 structured log + request ID 可定位到模块与订单。
5. **维护成本与认知负荷下降**：读一个功能 = 读一个模块（四层清晰），不用跨 Domains/CrossSell/Filament 追同一概念；新人 onboarding 成本低（ADR-0001 §a）。
6. **并行开发、少冲突**：按模块分工，目录即边界，减少合并冲突与误改（ADR-0001 §a）。
7. **演进灵活性**：边界干净，未来某模块可低成本抽成服务（模块化单体 → 服务，AGENTS.md:9 按需）。
8. **消灭遗留债与死代码**：合并重复日志栈、移除 100+ 直取与 71 处 Filament 耦合、清空白名单。
9. **文档与代码不再脱节**：代码完全符合 ADR-0001/0002 与目标清单，`AGENTS.md`/`docs/rules/` 所述即所得。
10. **质量门禁有意义**：`composer run ci`（audit+style+analyse+test+迁移）在真实 MySQL 引擎 + 架构守卫 + 行为契约测试，绿 = 真的绿。

---

## 2. 架构测试的当前可执行范围（本方案先决）

- **立即硬拦（意图口径）**：`app/Modules/**` 业务代码不得 `use` 其他**四层**域模块 `Infrastructure\`。当前无违规、**无白名单**。→ `tests/Architecture/CrossModuleDependencyTest.php` 已按此实现。
- **结构性引用不作违规**（单点记全，便于后续查阅）：ADR-0001 §h 约束的是业务动作，以下非业务动作：
  - Filament `$model` 绑定、组合根 `Gate::policy` 注册（声明式/结构性）；
  - **导入方自身属 `Infrastructure/` 层**（Eloquent 关联 `belongsTo`/`hasMany`、`newFactory()`/`::factory()`）—— 属数据映射，非业务动作。
  - 故 `Infrastructure/` 层导入方豁免；业务动作层（`Application/`/`Domain/`/`Http/`）直取其他四层模块 `Infrastructure\` 仍阻断。
- **遗留债已清零（2026-12-07）**：扁平模块 `Domains/*`、`CrossSell/*` 的 `Models\` 跨子域直取，以及跨容器（如 `Catalog ↔ Domains\Catalog`），在阶段 2 电商核心折叠（PR #28）与 CrossSell 折叠（PR #30）后已全部收敛；跨模块 `Catalog\Infrastructure\` 直取的 no-growth 快照于 PR #33 清空，守卫现为**零违规、空快照**。新增任何跨模块 `Infrastructure\` 直取（非豁免）即阻断。
- **Filament 入口层不在本守卫范围**：`tests/Architecture/CrossModuleDependencyTest.php` 只扫 `app/Modules/**`。Filament 入口层的约束口径见 §6 判据 3 与 §2 豁免清单（当前为文档口径，未机器强制）。

> ✅ 评审要点（已关闭，2026-12-07）：同意「结构性引用（Filament `$model`/组合根 Policy、`Infrastructure/` 层导入方的 Eloquent 关联与工厂）不作为违规、只守业务模块边界」。字面严格执行 §e 需一次侵入性 Filament 重构（`$model` 无法在不重写资源前提下避开模型类引用），风险高、收益低，故不采纳。

---

## 3. 行为一致性保障机制（重构前提）

> 重构 = **改变结构、不改行为**。证明方式是：**重构前用行为契约测试锁定可观察行为，重构后同一批测试原样通过**。可观察行为 = 外部可感知输出（HTTP 状态/JSON 结构、数据库最终行与字段、发出的队列 Job/事件、Webhook 响应、Filament 表单提交结果、租户/权限拒绝）。**不得用内部实现做断言**（"调用了某类/方法"），否则重构时测试先碎、产生假信号。

### 3.1 五道锁

1. **锁① 先补行为测试，再动代码**：每阶段动手前，按 `docs/rules/testing-security.md` §1「必测业务矩阵」给该阶段涉及模块补齐行为测试（成功/失败/越权/幂等/并发）；未覆盖行为用快照/golden 测试补齐。该步骤是阶段 0 的**前置交付**。
2. **锁② 先加接缝，后移实现（strangler fig）**：改边界时先新增公开接口/用例 → 让现有调用者改走新接口（纯机械接线，逻辑不动）→ 验证绿 → 再删除旧直取路径/移动实现。对应项目既有 expand-and-contract（`delivery-and-operations.md` §3）。
3. **锁③ 冻结对外契约**：重构期间不得改变 HTTP 路由/JSON 字段、DB 表列、事件负载、Webhook 签名、OpenAPI；契约变更 = 非重构，单独 PR 并走版本/弃用期。
4. **锁④ 每阶段独立小步、可回滚、CI 绿**：阶段 0→3 均为独立 PR，`composer run ci`（MySQL 引擎）绿 + 架构测试绿 + 该阶段行为测试原样绿才合并，失败即回滚，不做 big-bang。
5. **锁⑤ 覆盖率不下降**：重构前后对比覆盖率；下降即视为有行为未测住，未完成。

### 3.2 分阶段行为验证

| 阶段 | 行为一致性验证 |
|---|---|
| **0** | 改前给 Filament 3 资源 + `AppServiceProvider` 加行为测试（资源列表/表单提交/绑定解析）；改后同测试原样绿 + `AdminPanelSmokeTest`/`TenantPanelTest`/`TenantScopingTest` 绿；`git diff` 仅见"改走 Application 用例"，无逻辑变更 |
| **1** | 每批（按资源）先加该资源行为测试（表单提交/列表/导出/权限），改后原样绿；分批 PR 每批可回滚；用查询接口/投影保持 `Model::query()` 行为（Filament 依赖 `$model`/`$query`，为最高风险接缝） |
| **2** | 纯命名空间/移动（`Models`→`Infrastructure`、`Services`→`Application`、枚举→`Domain`），**逻辑不动**；验证 = 对应子域行为测试绿 + `git diff` 仅 import/namespace 变化 + **迁移/表结构零变化**（ADR-0001 d）；`migrate:fresh --seed` 空库安装验证 |
| **3** | no-growth 快照 + 全量行为测试 |

### 3.3 边界与诚实声明

- 行为测试只覆盖"被测到"的行为；未覆盖部分靠快照/golden、Filament 冒烟与必要的人工冒烟（面板渲染、关键 API 手测）。
- 最高风险：**Filament**（UI + Eloquent 强耦合）与 **`CrossSell`/`Domains` 命名重叠归属**——须先决策、后移动，阶段 2 用行为测试兜底。
- 本方案不提供运行期验证；阶段验收须在具备 PHP 8.4 的 CI（MySQL 引擎）执行，**未运行不得声称通过**。

---

## 4. 分阶段收敛计划

### 阶段 0 — 架构守卫范围细化（意图口径，小、可控、先做）
- **目标**：架构测试按「业务模块边界」口径落地，无白名单、无需改业务代码。
- **动作**：
  1. `tests/Architecture/CrossModuleDependencyTest.php`：只拦 `app/Modules/**` 业务代码 `use` 其他四层模块 `Infrastructure\`；Filament `$model` 绑定、组合根 `Gate::policy` 归为结构性引用，不作违规（意图口径）。
  2. 核对 4 个 Filament/Provider 文件：其业务动作已调用 Application 用例（`AdjustStock`、`UpdateVariantStatus`），无需改代码；仅保留结构性模型引用。
- **判据**：架构测试通过且**无白名单**；`composer run analyse|test` 绿；行为一致性（§3.2 阶段 0）满足。
- **风险**：低。仅测试范围与文档，无生产代码变更。
- **回滚**：还原测试文件。

### 阶段 1 — Filament 入口解耦（大，按资源分批）
- **目标**：Filament 不再直接 `use` 扁平模块 `Models`/`Enums`。
- **动作**：把 71 个 Filament 资源/页面改为经对应子域公开 `Services`/用例访问；`Enums` 可保留（只读、稳定），重点解耦 `Models`。
- **判据**：Filament 无直接 `use` `Domains|CrossSell\...\Models`；相关 Filament 测试绿；行为一致性（§3.2 阶段 1）满足。
- **风险**：中。Filament 资源常依赖 `$model`/`$query` 与 `Model::query()`，需引入查询接口/投影；分批 PR，每批独立可回滚。
- **建议顺序**：先低风险只读资源（Logging/Address/ApiTesting），后写资源（Order/Payment/Inventory）。

### 阶段 2 — 扁平子域折叠为四层域模块（按依赖拓扑）
- **目标**：`Domains/*`、`CrossSell/*` 折叠为 `app/Modules/<Domain>/` 四层结构。
- **原则**：一次一个子域、可回滚、有测试（ADR-0002 b）；迁移仍在 `database/migrations/`（ADR-0001 d）；`Models` → `Infrastructure/`，`Services` → `Application/` 用例，业务枚举 → `Domain/`。
- **建议顺序**（低耦合 → 高耦合）：
  1. 自包含：`Address`、`ApiTesting`、`Logging`（合并 `Base/Logging` 重复栈）、`Xinfutong`；
  2. 认证/用户：`Auth`、`User`（含 `Domains\Base\Logging` 与 `Domains\Logging` 重复 `LogService`/`LogLevel`/`Log` 合并）；
  3. 电商核心：`Catalog`、`Cart`、`Order`、`Payment`、`AfterSale`、`Fulfillment`（相互 `Models` 依赖最重，最后处理）；
  4. `CrossSell/*`：与 `Domains/*` 重叠（如 Order/Product/Tenant/Warehouse），需先定其去向（并入对应域或保留独立域），评审后决定。
- **判据**：每子域折叠后架构测试（届时含 no-growth 守卫）绿；对应 Pest 测试绿；迁移不破坏空库安装；行为一致性（§3.2 阶段 2）满足。
- **风险**：高。改动面大，需 MySQL 集成测试；`CrossSell` 与 `Domains` 命名重叠需先决策归属。

### 阶段 3 — 收紧守卫
- 把扁平 `Models` 直取纳入**no-growth 快照**测试（新增引用即 fail），随收敛逐步清零，最终移除快照。
- ✅ **已完成（2026-12-07）**：阶段 2 折叠（PR #28/#30）清零扁平 `Models` 跨子域直取；跨模块 `Catalog\Infrastructure\` 直取的快照于 PR #33 清空；守卫现为**零违规、空快照**。新增任何跨模块 `Infrastructure\` 直取（非豁免）即阻断。

---

## 5. 优先级与工作量建议

| 优先级 | 阶段 | 相对工作量 | 备注 |
|---|---|---|---|
| P0 | 阶段 0 | 小（2-3 文件） | 立即做，解锁白名单清零 |
| P1 | 阶段 1 | 中-大（71 文件） | 分批 PR，每批独立可回滚 |
| P2 | 阶段 2 | 大（170 文件） | 按依赖拓扑推进；先自包含子域 |
| P3 | 阶段 3 | 小 | 随阶段 2 穿插 |

---

## 6. 完成判据（收敛完成的定义）

> ✅ **四条判据全部满足（2026-12-07，PR #37 / #38）**

1. `app/Modules/` 下仅存在四层域模块（+ `Infrastructure` 共享 + 支撑 `Dev/Exports/Jobs`）；无**扁平遗留容器**（`Domains/`）。
   - `CrossSell/` 已按归属决策方案（`docs/superpowers/specs/2026-12-05-phase2-crosssell-ownership-design.md`）§6.1 方案 A 收敛为独立四层域模块，属**目标形态**，不再算遗留（判据原表述「无 `CrossSell/`」已过期，见文末裁定）。
   - `Domains/` 已彻底移除（PR #37）：`CanonicalCode` 收敛为 `Address\Domain\CanonicalCode`，冻结迁移的旧 FQCN 靠组合根 `class_alias` 兼容别名解析。
2. 架构测试：四层 `Infrastructure` 零违规、无白名单；扁平 `Models` 直取为零（no-growth 快照清空）。
3. **Filament 业务动作不得直取模块 `Infrastructure\`**（验收口径见 §2，2026-12-07 裁定）。
   - 与 §2 一致：`$model` 绑定、`::class` 引用、类型提示属**声明式/结构性** → 豁免；业务动作（写、事务、状态转换）必须走模块公开 `Application\` 用例。
   - 实测时点（2026-12-07）：40 个 Filament 文件引用模块 `Infrastructure\`，其中 **38 个**为纯声明式（`$model`/`::class`/`?Model $record` 类型提示），**2 个**（`CrossSellInventoryResource`、`CrossSellProductResource`）仅含 `::pluck()` 下拉选项读查询，**无业务写动作**。
4. `composer run ci` 绿；迁移空库安装 + 升级路径验证通过。
   - 空库安装：CI `migrate:fresh --seed`（MySQL 8.4）。
   - **升级路径**（PR #38）：`tests/Feature/Database/SchemaUpgradePathTest.php` 断言「回退到中期基线再增量推进」复现空库安装的 schema。

> **评审裁定（2026-12-07）**：判据 3 原表述「Filament 不直接 `use` 任何模块 `Models`」与 §2 豁免口径冲突——Filament `$model` 绑定必须引用模型类，无法在不重写全部资源的前提下规避。故按 §2 口径裁定为**业务动作层面**的约束（原 §2 评审要点关闭），不再要求字面零直取。判据 1 同步修正 `CrossSell/` 表述。

---

## 7. 风险与回滚总则

- 每阶段一个 PR，PR 说明阶段、影响模块、测试结果、回滚。
- 涉及表结构/模型归属的折叠遵循 expand-and-contract（`delivery-and-operations.md` §3），不破坏回滚历史。
- 未运行 PHP 环境的阶段**不得声称通过**；须在 CI（MySQL 引擎）验证后才合并。
