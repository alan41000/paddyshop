# PaddyShop v2 Backend

本仓库是基于现有 ThinkPHP 8 骨架完善的独立后端工程，负责服务端用例、数据访问和 API。当前包含工程基础和首个 User 消费者账户/认证模块；其他商城业务模块尚未实现。

Windows 编辑源码，Linux 运行与测试；沿用现有部署流程，不重新初始化项目。HTTP Web 根目录为 `public/`，原 `think`、`public/index.php`、provider、中间件与原成功路由保留。

## 开发入口

先阅读 [AGENTS.md](AGENTS.md)，再阅读 [实际架构](docs/architecture/BACKEND_ARCHITECTURE.md)、[代码与配置](docs/standards/CODE_STANDARDS.md)、[API 候选机制](docs/standards/API_STANDARDS.md)、[异常日志](docs/standards/EXCEPTION_AND_LOGGING.md)、[双库要求](docs/standards/DATABASE_COMPATIBILITY.md) 和 [测试规范](docs/testing/TESTING_STANDARDS.md)。

当前 composer.json 声明 PHP >=8.0、TP ^8.0；现有 composer.lock 锁定 TP 8.1.4、ORM 4.0.51。锁定生产依赖实际要求 PHP >=8.2，完整开发依赖要求 >=8.4.1。这是现有依赖事实，不是已批准的项目 PHP 支持矩阵；本次没有升级依赖。不要使用 `--ignore-platform-reqs`。

## Linux 使用

依现有流程安装锁定依赖；首次建立本地配置时从 `.env.example` 复制 `.env`，已有 `.env` 不覆盖。设置 DB_DRIVER=mysql 或 pgsql，并配置所选数据库的 DB_*。旧 `.example.env` 保留为同步模板。真实凭据和 runtime 不进入 Git。

```sh
composer install
composer check-platform-reqs
composer lint
composer test
# 显式配置独立 DB_TEST_* 测试库后：
composer test:database
```

生产依赖安装按部署要求使用 `--no-dev`，在 Linux 执行，不改变既有 SSH/PhpStorm 配置。保留的上游 `.travis.yml` 不是本项目的测试或发布入口，不要执行其中旧依赖安装/发布步骤；CI 选型待定。

`GET /health` 仅作进程存活检查，返回 Backend 候选响应 `{"code":"OK","message":"Success","data":{"status":"ok"}}`，不检查数据库。`/`、`/think`、`/hello/:name` 原成功行为保留。异常统一返回安全 JSON，详情见 API 文档；响应尚未批准为 Web/Admin 正式合同。

User 模块路由、Repository + ThinkPHP Model 持久化、Session 轮换、错误状态、频率限制边界和未完成项见 [User 模块说明](docs/architecture/USER_MODULE.md)；全局决定见根目录决策 006。

## 当前验收状态

本次完成代码与静态检查；按用户回复未连接 Linux 或执行运行测试。MySQL 8.4.4 已安装为用户提供信息，新探针尚未实跑；PostgreSQL 部署未确认，全部运行验证待完成。不要将测试入口存在解释为测试通过。

详细审查、文件列表、命令证据、待决策与未完成项见 [实施报告](docs/architecture/BACKEND_FOUNDATION_IMPLEMENTATION_REPORT.md)。保留原 ThinkPHP Apache-2.0 许可，见 [LICENSE.txt](LICENSE.txt)。

Admin 管理员认证、独立会话、多角色 RBAC、权限/菜单管理和安全初始化见 [Admin 模块说明](docs/architecture/ADMIN_MODULE.md)、[Admin API](docs/api/ADMIN_API.md) 和 [开发报告](docs/architecture/ADMIN_IMPLEMENTATION_REPORT.md)。首次空安装使用 `php think admin:initialize <username>` 并隐藏输入密码。按用户要求，本次未执行 PHP/Composer/HTTP/数据库运行测试。
