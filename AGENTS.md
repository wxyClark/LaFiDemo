# LaFiDemo 全局开发规则

本文件是仓库级强制约定，适用于所有代码、文档、测试、迁移和自动化变更。详细规范见 [`docs/rules/README.md`](docs/rules/README.md)。出现冲突时，依次遵循：安全/法律要求、本文规则、对应技术专项规则、模块既有约定；若确需偏离，先记录 ADR 并在 PR 中说明理由及风险。

## 项目基线

- **运行时基线**：PHP `^8.4.3`，生产运行 PHP 8.4 分支的最新安全补丁版。PHP 8.4.3 是 PHP-CGI 参数注入 CVE-2024-4577 的修复下限，不是推荐部署的旧补丁。生产部署不得使用 8.4.0–8.4.2；遇到受影响的 Windows PHP-CGI 部署，必须按 PHP 官方公告修补或迁离 CGI。保持 PHP/SAPI/扩展及时更新。
- **应用栈**：Laravel 13、Filament 5、MySQL 8.4 LTS、Redis、Pest 4；所有 Composer 约束须经依赖解析和 CI 验证。版本依据 `composer.json`/`composer.lock` 和官方兼容矩阵，不得臆造或无评审升级主版本。
- **架构**：模块化单体。API、Filament 页面与队列任务复用应用用例，不在各入口重复实现业务规则；禁止无评审新增微服务或通用抽象框架。当前实际模块布局（含 `Domains/`、`CrossSell/` 遗留扁平模块）以 [ADR-0002](docs/adr/0002-module-layout-alignment.md) 为准。
- **组件决策**：详见 `docs/architecture/architecture-components.md`。生产支付凭据仅通过 Secret 管理注入；支付 SDK 必须置于渠道适配器后并经沙箱验证。
- 需求涉及已决定的架构、领域模型或技术选择时，阅读 `docs/architecture/architecture.md`、`docs/architecture-blueprint.md`、`docs/technology-selection.md` 和 `docs/rules/`。

## 必须遵守

1. **租户隔离与授权**：租户 ID 必须来自可信 TenantContext/成员关系，不信任请求体、路由参数或客户端头。所有查询、写入、缓存键、队列任务、导出、Webhook、后台操作均验证租户和 Policy。增加跨租户拒绝测试。Filament 的隐藏按钮/页面不构成授权。
2. **业务边界**：控制器、Form Request、Filament Resource 保持薄；校验输入用 Form Request，权限用 Policy，业务用例放在模块 Application 层。禁止跨模块直接修改对方数据表或随意调用其内部 Eloquent 模型。
3. **数据正确性**：金额以最小货币单位整数 + ISO 4217 币种保存，使用 Brick Money 或经测试的精确计算策略；禁止浮点金额。时间存 UTC。订单行、金额、收货/履约信息保存下单快照。支付状态与订单状态分离并通过受控状态机转换。
4. **库存与交易**：库存由 MySQL 事务、行锁/条件更新、约束及只追加流水保障；Redis 锁不能作为唯一正确性机制。退款、下单、支付回调、库存调整等副作用必须幂等、可审计。
5. **异步可靠性**：不得在数据库事务/持锁期间请求支付或物流等外部网络服务。关键事务使用 Outbox；队列消费者按至少一次投递设计为幂等，重试有上限并可观测。
6. **安全与隐私**：不提交密钥、令牌、个人信息样本或生产数据。验证、授权、输出白名单、速率限制、Webhook 验签/防重放必须在服务端完成；日志脱敏。绝不存储银行卡 CVV 等敏感认证数据。
7. **测试优先**：新业务规则必须配 Pest 测试，覆盖成功、失败、权限/租户边界和幂等等相关路径。涉及迁移需验证空库安装及升级安全性；不得以跳过测试或放宽断言掩盖问题。
8. **依赖与变更**：依赖必须兼容基线并锁定；只加解决明确需求的依赖。提交 `composer.lock`（尚未生成时不得声称安装验证通过）。数据库迁移向前兼容，遵循 expand-and-contract。
9. **可观测性**：重要业务操作提供结构化日志/审计及 request/correlation ID，避免敏感数据。队列失败、支付异常和库存不变量破坏需能告警或追查。
10. **文档同步**：影响架构、API 契约、表结构、配置、运维或开发流程时更新对应文档；公开 API 的不兼容变更必须升级版本或提供弃用期。
11. **审查与放行**：审查意见按 Blocker / Must fix / Should fix / Nit 四级分级（唯一口径，见 `docs/rules/delivery-and-operations.md` 第 1 节）；Blocker/Must fix 清零前不得合并。安全/隐私审查（高风险领域强制）的放行条款见 `docs/rules/testing-security.md` "安全审查放行"。
12. **质量门禁**：门禁命令以 `composer.json` `scripts` 段为单一事实来源，CI 与本地统一调用；CI 中 Pest 测试与迁移须同跑 MySQL 引擎。规则承诺见 `docs/rules/testing-security.md` 第 2 节。
13. **Secret 扫描**：仓库须具备 secret 扫描门禁（gitleaks 类工具独立 CI job，落地前以 PR 自查清单兜底），误提交密钥须立即轮换。见 `docs/rules/testing-security.md` "Secret 扫描门禁"。
14. **ADR 规范**：重大取舍、不可逆数据模型与跨模块依赖须记录 ADR，章节结构以 `docs/adr/TEMPLATE.md` 为唯一模板；`Proposed` 状态不代表已批准。见 `docs/rules/delivery-and-operations.md` 第 2 节。

## 代码提交与验收

- 采用清晰、小范围、可审查的提交；变更说明包含动机、实现、风险、迁移/回滚和测试结果。
- 执行实际可用的 Composer 校验、Pint、Larastan/PHPStan、Pest 和迁移验证；环境不具备时明确说明未运行项，不能声称通过。
- 不提交构建产物、缓存、`.env`、真实凭据、用户数据、未经审查的自动生成大文件。
- 完成条件：实现与文档一致；授权及租户隔离有测试；核心业务不变量有测试；静态检查通过；迁移/配置可重复；无明文敏感信息。
