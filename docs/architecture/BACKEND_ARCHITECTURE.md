# Backend 实际架构

本次实施依据项目已批准的 TP8、模块化单体、独立三仓库和双库约束，以及本次工程基础任务授权。工作区旧 `BACKEND_ARCHITECTURE_PROPOSAL.md` 仍是提案，未整体转为批准决策。

## 实际目录

```text
app/
  controller/             # Index 原入口、Health 存活检查
  Modules/
    User/
      Domain/Repository/  # User 与 UserSession 持久化契约
      Infrastructure/Persistence/Model/     # TP8 ORM 表映射
      Infrastructure/Persistence/           # Repository ORM 适配器、事务
    README.md             # 模块边界说明
  Shared/
    Http/ApiResponse.php  # HTTP 技术响应工厂
    Exception/BusinessException.php # 无框架依赖的失败载体
  BaseController.php      # 保留骨架原生验证入口
  ExceptionHandle.php     # 统一 HTTP 异常映射与安全错误日志
  middleware.php          # 保留 TP8 全局中间件注册机制
  provider.php            # Request、异常 Handle 的容器绑定
config/                   # 环境变量在此映射为 TP8 配置
route/app.php             # 原路由及 GET /health
tests/Unit/               # 通用能力、配置、自动加载
tests/Integration/        # TP8 HTTP 管线、验证、异常、日志
tests/Database/           # 独立库真实双库技术探针
tests/Fixtures/Module/    # 非业务模块命名空间 fixture，仅测试加载
```

## 模块与依赖

已实现的首个业务模块为 `app/Modules/User/`，消费者认证 API、持久化边界、会话轮换与未完成项见 [USER_MODULE](USER_MODULE.md)。后续模块按 `app/Modules/<Module>/` 纵向组织，经需求批准才创建。Presentation 接收 HTTP、校验和转换响应；Application 编排用例、协调跨领域对象和事务；Domain 保存必要业务规则，不依赖 TP8、HTTP、ORM 或数据库；Infrastructure 实现必要的应用/业务契约和技术适配。

依赖方向为 Presentation → Application → Domain；Infrastructure 依赖并实现 Domain Repository 契约，在组合入口接线。模块持久化使用 Repository + ThinkPHP Model：Model 仅在模块 Infrastructure/Persistence/Model 内映射数据库表和 ORM 能力；Repository 是 Application/Domain 的唯一持久化入口，并把 ORM 结果转换为既定数组或 Domain Entity 契约。Application/Domain 不直接调用 Model、Db facade 或 SQL；Domain 不依赖 ThinkPHP。禁止循环依赖。简单 CRUD 可省略不必要的实体和抽象，但已确定需要持久化时仍经 Repository；事务归用例边界，隔离具体连接使用有实际用途的契约。

其他模块只通过明确公开的应用能力/契约协作，禁止直接引用对方内部 ORM、Infrastructure 或私有领域实现。新增调用时记录提供方、调用方及接口，在代码评审中检查依赖和循环。现有模块直接使用显式路由和容器绑定，没有预建模块注册器、总线或自动扫描系统。

`Shared` 只容纳稳定通用技术能力。当前两项为全局 HTTP 边界的直接需求；不得把业务规则、模块私有 Repository 或流程搬入 Shared，不创建 Common/Helper/Service 杂物目录。

User 模块具体 Model 与 Repository 关系及本决策边界见 [USER_MODULE](USER_MODULE.md)。数据库访问架构的正式项目决策见根目录 [决策 006](../../docs/decisions/006-repository-thinkphp-model.md)。

Composer 已有 `app\\` → `app/` PSR-4，天然覆盖 Modules、Shared，不重复添加映射。模块 Controller 可通过 TP8 显式全限定类路由接入；当前 Health 已使用相同机制。测试 fixture 覆盖 Composer 前缀解析与显式模块类路由，但尚未实跑，不代表生产模块自动发现。

保留全局 `app/middleware.php` 和 TP8 控制器中间件机制，无实际需求时不增加空中间件。未改框架源码、运行入口、默认欢迎页、默认时区或骨架时间戳策略；后两者只是既有默认值，不是已批准的项目全局数据策略。

## Admin 业务模块

新增 `app/Modules/Admin/`，认证与授权分离为应用服务，六个 Model 对应既有后台表。AdminAccessService 是后续后台模块公开调用的授权入口；没有消费者 User 认证依赖。目录、路由声明与边界见 [ADMIN_MODULE](ADMIN_MODULE.md)。
