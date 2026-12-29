# PaddyShop Backend 协作入口

本仓库负责 Backend，禁止修改 Web/Admin。必须先遵循工作区项目级 `../AGENTS.md`、`../docs/PROJECT_FOUNDATION.md`、全部已批准决策和 `../docs/ai-development/README.md` 及其相关 Rules/Skills。独立检出时如缺少这些材料，应取得项目约束来源，不得用本文替代上层决策。

修改前检查 Git 状态、实际代码及本文链接；保留用户改动。不重新初始化 TP8，不改 vendor，不创建未经批准的业务模块、表或架构能力。

- 架构：[BACKEND_ARCHITECTURE](docs/architecture/BACKEND_ARCHITECTURE.md)。模块纵向组织、按需分层，Linux 路径大小写严格匹配命名空间。
- 代码与验证：[CODE_STANDARDS](docs/standards/CODE_STANDARDS.md)。复用 TP8 原生验证及 BaseController；不让 HTTP 封装渗入业务层。
- HTTP：[API_STANDARDS](docs/standards/API_STANDARDS.md)。当前响应仅为 Backend 内部候选机制，跨仓库合同仍待批准；不得自行指定认证、API 版本。
- 异常日志：[EXCEPTION_AND_LOGGING](docs/standards/EXCEPTION_AND_LOGGING.md)。不返回内部异常；不记录凭据、请求体或原始 SQL。
- 数据库：[DATABASE_COMPATIBILITY](docs/standards/DATABASE_COMPATIBILITY.md)。同一实现支持两库；分别实测才能报告兼容。
- 持久化：遵循根目录已批准决策 006，采用 Domain Repository 接口 → Infrastructure Repository → 同模块 Infrastructure ThinkPHP Model。Model 不放 Domain、不承载业务逻辑，Application/Domain 不直接访问 Model/Db/SQL。
- 验收：[TESTING_STANDARDS](docs/testing/TESTING_STANDARDS.md)。Windows 编辑源码，Linux 运行测试；如未运行，如实列出原因。

现有 Linux 测试入口：`composer lint`、`composer test`、独立配置后 `composer test:database`。无 Composer 时可运行对应 `php tests/...` 脚本。不得以脚本存在代替测试通过；不得使用 `--ignore-platform-reqs` 掩盖版本不匹配。

完成后核查差异、敏感文件和验证证据。未经要求不提交、不部署；涉及业务语义、全局数据策略或未决依赖选择先澄清。
