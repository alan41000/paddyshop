# 测试与代码质量入口

Windows 仅编辑源码，Linux 执行运行验证；本次按用户回复不再连接检查既有 Linux/SSH 环境。以下命令是已建立的入口，尚未在本次执行，不是通过记录。

## 运行方式

在 Backend 的 Linux 部署目录运行：

```sh
composer validate --strict
composer check-platform-reqs
composer dump-autoload
php think version
composer lint
composer test
# 专用测试库已配置 DB_TEST_* 后执行，一次选一个真实驱动
composer test:database
```

`composer lint` 调用 `php tests/lint.php`，检查 app/config/route/tests 的 PHP 语法，不能代替 PSR-12 或静态分析。`composer test` 调用 `php tests/run.php`，退出码 0 才算成功；失败非零。不依赖 php.ini assert，使用显式检查函数。每个 case 独立子进程，隔离 TP8 容器、facade 与请求；依赖 passthru 未被禁用。测试日志写入独立 runtime/tests 随机目录，人工按需清理，不修改生产 runtime 配置缓存。

## 覆盖与局限

| 层次 | 入口与内容 |
| --- | --- |
| Unit/基础 | tests/Unit/foundation.php：响应、分页边界、两驱动配置、PSR-4 根映射及非业务模块 fixture；tests/Unit/user_auth.php：User 用例、Token 哈希/轮换/重放、会话撤销/过期、密码哈希与输入验证（内存 fake，不证明数据库行为） |
| Integration/HTTP | tests/Integration/http.php：真实 TP8 Http::run、旧路由、健康检查、验证成功/失败、业务/401/403/404/429/500、提前响应、错误日志实际落盘、秘密不泄漏 |
| Database | tests/Database/run.php：真实驱动和专用测试库的临时 schema、CRUD、分页、唯一性、事务 |

HTTP 管线测试不启动网络服务器，不能替代 Nginx/FPM/网络部署验证。数据库异常映射用 PDOException 哨兵，仅测 HTTP 边界，不是数据库兼容测试。模块 fixture 仅注册测试路径，没有生产业务模块。暂无领域业务逻辑，不制造空单元测试。

数据库入口缺显式配置退出 2（未执行），失败退出 1；不把未运行记为通过。先配置 MySQL 测试库运行并保存实际版本与输出，再在 PostgreSQL 可用时切换 DB_TEST_DRIVER、端口及凭据运行同一入口。不得使用业务库凭据或把秘密写进命令历史。`.env` 使用 DB_TEST_*，系统进程环境遵循 TP8 的 PHP_DB_TEST_* 前缀。

Migration 运行器未选型，正式迁移验收待完成；当前只测临时建表/删除。NULL/JSON/日期/ID/collation/锁等按以后实际改动增加真实双库用例。

## 工具选择

骨架没有测试框架和可用 `think unit`，旧 `.travis.yml` 属于上游发布配置（旧 PHP 版本、动态安装 think-testing、忽略平台约束），不能作为本项目验收入口，本次未执行它。CI 平台与 PHP 支持矩阵确认后再替换，禁止直接用于发布。

本阶段使用无新增依赖的轻量 smoke runner，足以保护少量工程边界。长期建议 PHPUnit；例如确认 PHP ≥8.3 后可评估仍受维护的 PHPUnit 12 `^12.5`，但当前 PHP 下限未批准，故不安装、不把该版本作为项目事实。正式接入时重新核对维护周期、PHP 兼容、许可证及传递依赖，并迁移现有有价值用例。格式工具可评估 PHP_CodeSniffer/PSR-12，静态分析可评估 PHPStan；本次均未安装。

每次交付记录实际命令、退出码、数据库实际版本、覆盖与缺口。未执行的测试必须列为待验证；只连接成功、脚本存在或静态阅读均不算功能验收通过。

## Admin 测试入口（本次未运行）

- `php tests/Unit/admin.php`：内存 Repository 验证认证、过期/撤销/轮换、RBAC、禁用、越权、自我提权拒绝、超级管理员、菜单、输入、关联批次回滚及文件限流。失败 CAS 回滚为模拟测试，不等于真实并发。
- `php tests/Integration/admin_http.php <case>`：真实 TP8 Http::run 配合内存 Repository，覆盖登录、401/403、无路由声明、路径后缀、分页和嵌套输入、JSON PUT、路由 ID 防覆盖、no-store 与日志脱敏。13 个 HTTP 场景已加入 `composer test`。
- `php tests/Database/admin.php`：单独选择 MySQL 或 PostgreSQL，要求 DB_TEST_DRIVER/NAME/USER/PASS，DB_TEST_NAME 必须不同于 DB_NAME，并显式 DB_TEST_ADMIN_ALLOW_DDL=1。脚本读取对应完整 SQL，仅在专用测试库创建随机 admtest_ 前缀的六张表及约束，finally 逆序删除。不会对正式业务表建表/删表，不是 Migration。被强制终止时可能遗留本次随机前缀测试表，应由测试库维护者按报告表名清理。

数据库入口运行共享业务场景及两个独立 PHP 进程的并发刷新：双方先验证旧 Token，再一起释放，断言只有一个刷新成功、没有多余替代会话。需要 proc_open；不可用退出 2，不记为通过。子进程凭据来自 DB_TEST_*，Token 仅通过 stdin，不出现在命令参数。缺配置退出 2，失败退出 1。两库必须分别实测，脚本存在不证明通过。

按用户本次回复，全部 PHP/Composer/HTTP/数据库运行验证由用户自行完成；本次只进行静态检查。
