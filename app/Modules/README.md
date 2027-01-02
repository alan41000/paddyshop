# 模块边界

现有业务模块包括 `User` 消费者认证和 `Admin` 后台管理员认证/RBAC。Admin 的公开入口、权限声明、表映射和安全边界见 [模块说明](../../docs/architecture/ADMIN_MODULE.md)。
命名空间 `app\Modules\<Module>\...` 已由根 `app\` PSR-4 映射覆盖，大小写必须与 Linux 文件路径一致。
按需采用 Presentation、Application、Domain、Infrastructure，不预建四层空目录。
详细依赖规则见 `docs/architecture/BACKEND_ARCHITECTURE.md`。
