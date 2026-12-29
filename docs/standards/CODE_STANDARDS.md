# 代码、验证与配置

新增 PHP 遵循 PSR-12、PSR-4；单类单文件，路径大小写与命名空间一致。新增文件使用 `declare(strict_types=1)`，尽可能声明参数和返回类型，不为了类型整洁重写骨架。不引入未使用接口、基类、依赖或复杂全局静态服务。`ApiResponse` 是 HTTP 纯工厂；业务层不得引用它。数据库访问遵循决策 006：Domain Repository interface → Infrastructure Repository → 同模块 Infrastructure ThinkPHP Model；禁止 Application/Domain 直接访问 ORM，Model 不承载业务规则且不跨层泄漏。

## Controller 与请求验证

Controller 仅负责读取白名单输入、调用验证、调用用例、转换响应。不得承担复杂业务规则、跨模块协调、复杂 SQL；不得将整份 Request 或 ORM Model 作为跨层对象传递。Application 接受经过明确转换的用例参数，业务不变量仍由业务层保证。

优先复用 `BaseController::validate()`，支持规则数组、验证器完整类名及 TP8 scene；重复规则放所属模块 Presentation 下的 `think\Validate` 子类，用场景复用，禁止复制到多个 Controller 或依赖前端验证。示例：

```php
$input = $this->request->only(['name']);
$this->validate($input, ['name' => 'require|string|alpha|max:40']);
// 验证后再按用例要求转换类型，只向下传递白名单字段。
```

每项输入明确必填、标量/数组类型、范围、长度、格式、允许值；数值规则可能接受数字字符串，验证不等于类型转换，数组及嵌套输入必须单独覆盖。不要用强制转换掩盖错误输入。标准验证失败抛 `ValidateException`，统一返回 HTTP 422，不返回输入值或任意验证器原文。当前不提供字段级错误详情；若要增加，先定义字段白名单和安全消息映射。测试用原生验证器走 HTTP 异常管线，不创建生产验证演示端点。

## 配置与依赖

- 环境相关参数仅经 `config/*.php` 与 TP8 `env()` 接入；应用代码通过注入配置或 `config()` 读取，不解析 `.env`，不硬编码地址/凭据。
- `.env.example` 是主模板，兼容保留 `.example.env` 同内容；复制后填入本地 `.env`，真实凭据不入 Git。两模板必须同步维护。
- 当前 TP8 Env 支持 `.env` 与 `$_ENV`；系统环境通过其 `getenv('PHP_' . NAME)` 回退机制读取。例如系统进程使用 `PHP_DB_DRIVER`，模板使用 `DB_DRIVER`。部署时确认 PHP-FPM 环境传递，不在本任务改部署配置。
- 模板 `APP_DEBUG=false`；生产必须关闭调试，不依赖错误处理器代替部署安全配置。SQL 监听默认关闭。
- 提交现有 `composer.lock` 保证应用依赖可复现；不手改锁文件，不忽略平台要求。不在本次改动升级依赖或提高 PHP 最低版本。

实际锁定依赖生产需要 PHP ≥8.2（think-filesystem），含开发依赖需要 ≥8.4.1（symfony/var-dumper）。这与根约束 `>=8.0.0` 有差距，属于待决策问题；部署应执行 `composer check-platform-reqs`（生产可加 `--no-dev`），不得宣称 PHP 8.0 可运行当前锁文件。
