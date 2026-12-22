# 模块边界

此目录仅为未来获准业务模块的入口，当前没有业务模块。
命名空间 `app\Modules\<Module>\...` 已由根 `app\` PSR-4 映射覆盖，大小写必须与 Linux 文件路径一致。
按需采用 Presentation、Application、Domain、Infrastructure，不预建四层空目录。
详细依赖规则见 `docs/architecture/BACKEND_ARCHITECTURE.md`。
