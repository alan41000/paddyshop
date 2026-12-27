# PaddyShop v2 数据库

本目录提供 MySQL 8.4.4 和 PostgreSQL 的全新空库完整结构 SQL。选择其中一个文件导入对应的空数据库，不要同时导入两份。SQL 不包含 V1 生产业务数据，也没有虚构的测试数据。本项目直接维护 SQL 文件，不使用数据库迁移框架。消费者表使用 `user` 前缀/名称，商品表使用 `goods` 前缀/名称；时间字段使用以 `_time` 结尾的 Unix 秒整数，并附有逐表、逐字段中文注释。

`user_session` 与 `admin_session` 分别维护消费者和后台员工的独立会话。数据库只保存随机 Token 的 SHA-256 摘要，并保留过期、撤销和轮换信息。

- MySQL：`mysql/paddyshop_v2.sql`（UTF-8 / InnoDB）
- PostgreSQL：`postgresql/paddyshop_v2.sql`（UTF-8）
- 设计说明：`docs/DATABASE_DESIGN.md`
- 表目录：`docs/DATABASE_TABLE_CATALOG.md`
- V1 映射：`docs/V1_TO_V2_DATABASE_MAPPING.md`
- 实施报告：`docs/IMPLEMENTATION_REPORT.md`

使用对应数据库的标准客户端，以 UTF-8 连接导入。当前仅完成静态检查，未连接数据库实例或执行 SQL，因此仍需在实际 MySQL 8.4.4 和 PostgreSQL 上验证导入结果。

