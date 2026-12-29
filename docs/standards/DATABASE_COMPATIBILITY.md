# MySQL / PostgreSQL 兼容要求

同一套业务代码支持两库；不得把 PostgreSQL 当作未来可选项。当前仅新增配置与真实测试入口，不代表已通过双库验证。

## 数据访问分层

依已批准决策 006，模块数据访问统一使用 Repository + ThinkPHP Model。Domain 定义实际需要的 Repository 接口；Infrastructure Repository 调用同模块 Infrastructure Model。Model 只配置表名、主键、字段 schema/类型、时间戳及 ORM 持久化能力，不承载业务规则。Repository 对外维持数组或明确的 Domain Entity 返回契约，不能泄漏 Model。Application/Domain 不得直接使用 `think\facade\Db`、实例化 Model 或编写 SQL。复杂查询可以留在 Infrastructure Repository 中，并说明数据库兼容性及验证证据。

TP8 Model 通过配置的默认连接访问当前 DB_DRIVER 对应连接；禁止在通用 Model 中写 MySQL 专属语法。采用 Model 只确立 ORM 入口，不构成 MySQL/PostgreSQL 兼容验证证据。

## 配置

`config/database.php` 提供固定类型 `mysql` 与 `pgsql` 连接，DB_DRIVER 选择当前连接，未设置时兼容旧 DB_TYPE；统一 DB_HOST/NAME/USER/PASS/PORT/CHARSET/PREFIX 配置选中的库。切换时需同时确认端口、编码和凭据，MySQL 默认 3306/utf8mb4，PostgreSQL 默认 5432/utf8。不要求同时连接两库，不引入额外 ORM。PostgreSQL 驱动来自现有 think-orm，运行主机仍须具备 pdo_pgsql；配置存在不证明驱动或服务器可用。

## 代码评审与验证门槛

- 优先 TP8 ORM，参数绑定；专有 SQL 必须证明必要性、隔离技术差异并分别实测，不能分叉业务实现。
- 每项 Schema/迁移附两库字段映射、up/down 及数据回滚风险说明；分别运行迁移。MySQL DDL 可能隐式提交，PostgreSQL 很多 DDL 可事务化，不以事务包装假设通用回滚。
- JSON 操作符、JSON 索引、时间类型/默认值、布尔返回、自增/序列、无符号整数不能机械互译。金额、ID、时间/时区、JSON 全局规则未定，不在本次临时探针中替项目决定。
- 唯一约束须明确大小写、排序规则和 NULL 行为；显式验证重复插入失败后数据不变。包含 NULL 的唯一性、字符串大小写比较须另测，不从当前纯 ASCII 非空 fixture 推断。
- 排序/分页必须显式稳定排序，加入唯一的次序键；NULL 排序、collation 和分页边界分别测试。
- 事务范围由用例定义，检查真实引擎、隔离级别、提交、回滚、约束失败及重试。PostgreSQL 事务内语句失败后需回滚或 savepoint 才能继续；MySQL 不同错误的事务行为不同。嵌套事务、锁和死锁按真实用例分别验证，不做默认等价承诺。

## 测试组织与现状

`tests/Database/run.php` 必须显式 DB_TEST_* 配置，绝不回退应用数据库名/账号。使用隔离测试库账号，可创建连接级临时技术表；随机表名，只有 VARCHAR/INTEGER 技术字段，非商城表、非 ID 全局规范。共享 ORM 流程验证 CRUD、稳定分页、唯一约束、事务提交/回滚、临时建表/删除。MySQL fixture 显式 ENGINE=InnoDB，PostgreSQL fixture 省略该专有子句；这是技术 Schema 差异，不是两套业务实现。

此临时 schema up/down 是验证准备，**不是正式 Migration 工具或生产迁移验证**。尚无业务迁移，也未安装迁移包。Migration 工具、版本和持久化 migration 组织方式在真正变更 Schema 前另行批准；届时两库从空库升级、重复执行行为、降级/恢复及数据保留均须实测。

用户说明 MySQL 8.4.4 已安装；本次未远程连接或执行新探针，版本与 CRUD 没有本次实测证据。PostgreSQL 部署未确认，连接、Schema/迁移、CRUD、分页、唯一性和事务全部待验证。不得用 Mock、SQLite 或一库成功代替另一库证据。
