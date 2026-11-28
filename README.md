# topthink/think-gettext

ThinkPHP 8 的 gettext 式多语言：
- 代码里用 `translate()` 包裹英文原文；
- `php think gettext:extract` 从源码提取 POT；
- 用 Poedit 翻译成各语言的 .po；
- `php think gettext:compile` 把 .po 编译成 PHP 语言包。

语言按请求头 `Accept-Language` 逐个请求决定。think-swoole 等常驻进程下，并发请求之间的语言互不影响。

规则与前端的 `@topthink/gettext`、`@topthink/gettext-tools` 一致，包括语言代码、PO 约定、占位符和复数规则。前后端可以用同一套翻译流程。

## 安装

```bash
composer require topthink/think-gettext
```

安装后会自动执行 `service:discover`，注册服务和命令。执行 `php think vendor:publish` 可以生成 `config/gettext.php`。

在 `app/middleware.php` 里加上中间件，每个请求就会按 `Accept-Language` 设定语言：

```php
return [
    \think\gettext\middleware\DetectLanguage::class,
];
```

## 约定

- **源语言总是英文**：msgid 写英文原文。
- **英文也有语言包**（`en_US.po`）：和其它语言一样，在翻译时从 POT 更新，译文一般与 msgid 相同。改其中的译文就能单独调整英文文字，不用改 msgid，也不影响其它语言。
- 查不到译文时回退到 msgid。
- **extract 只维护 POT**。各语言的 .po 在翻译时用 Poedit「从 POT 更新」维护。
- **compile 输出所有有译文的条目**，跳过空译文、fuzzy 和已废弃（`#~`）的条目。

## 配置

`config/gettext.php`：

```php
return [
    // 支持的语言，写法与前端一致
    'languages' => ['en_US', 'zh_CN', 'ja_JP'],
    // 默认语言：请求没带语言、或带的语言不支持时使用；队列、命令行这类没有请求的场景也用它
    'default'   => 'en_US',
    // POT / PO 文件所在目录（相对项目根目录）
    'path'      => 'i18n',
    // 编译产物目录（相对项目根目录），需要提交到仓库。不要放在 app/lang
    'compiled'  => 'i18n/compiled',
    // gettext:extract 扫描的目录
    'sources'   => ['app', 'config'],
];
```

目录结构示例：

```
i18n/messages.pot                     ← gettext:extract 生成
i18n/en_US.po, zh_CN.po, ja_JP.po     ← 翻译时维护
i18n/compiled/en_us.php, zh_cn.php…   ← gettext:compile 生成，提交到仓库
```

## 用法

```php
translate('Save');
translate('Deleted %s', [$name]);
translate('Move %1$s to %2$s', [$from, $to]);   // 译文可以用 %2$s 调换顺序
translate('Open', [], 'verb');                   // 第三个参数是上下文（msgctxt）
translate_plural($count, '%d member', '%d members', [$count]);
```

- **原文必须是字符串字面量**，提取工具才能收集到。由字面量拼接而成的也可以，例如 `'a' . 'b'`。
- `translate("Hello $name")`、`translate('Hello ' . $name)` 这类现场拼出来的原文没法提取，提取工具会给出警告。请改写成 `translate('Hello %s', [$name])`。
- `translate($value)`、`translate(Subscribe::PLANS[$plan]['name'])` 这类引用变量的写法不会警告：它们引用的应该是在定义处用 `msgid()` 或 `#[Translatable]` 标记过的文字，见下一节。
- **占位符**：`%s`、`%d`、`%i`、`%f`、`%.1f`、`%%`、`%2$s`，支持宽度以及 `-`、`0` 两个标志。
  - 参数不够时，占位符保留原样，不抛异常。
  - 没有传参数时不做替换。
- **复数**按语言包里 `Plural-Forms` 的 `plural=` 表达式计算。
  - 表达式由自带的解析器解析，不用 eval。
  - 某种形式没有译文时，按 `n != 1` 在原文的单数和复数之间选。
- 用到 Formatter 处理多字节字符，需要 mbstring 扩展。

### 先定义、后显示的文字

如果文字写在数组、配置里，先定义、显示时才翻译：
- 在**定义处**做标记，让提取工具收集到；
- 在**使用处**调用 `translate()`。

```php
// config 文件、普通数组：msgid() 只做标记，原样返回
return ['title' => msgid('Web search')];

// 类常量、属性默认值里不能调用函数，改用 #[Translatable] 标记
use think\gettext\Translatable;

class Subscribe
{
    #[Translatable(keys: ['name', 'slogan'], context: 'plan')]   // 只收集 name、slogan 两个键的值
    const PLANS = ['free' => ['name' => 'Free', 'slogan' => 'For trying it out', 'price' => 0]];

    #[Translatable]
    protected $title = 'Fill in a form';
}

translate(Subscribe::PLANS[$plan]['name'], [], 'plan');
```

注意：config 文件在进程启动时就加载了，那时还没有请求的语言，所以 config 里**只能写 `msgid()`，不能写 `translate()`**。

### 给译者的说明

紧挨在调用上方的 `// translators:` 注释，会作为译者说明写进 POT（`#.`）：

```php
// translators: %s is the name of the bot
$message = translate('Deleted %s', [$bot->name]);
```

### 临时换语言

队列任务、给别人发的通知这类场景，需要按指定的语言生成文字：

```php
use think\gettext\Locale;

$text = Locale::using('ja_JP', fn() => translate('Your report is ready'));
```

没有经过中间件的场景（队列任务、命令行）默认使用配置里的默认语言。

## 命令

```bash
php think gettext:extract    # 扫描 sources，写出 {path}/messages.pot
php think gettext:compile    # 把 {path}/*.po 编译成 {compiled}/{语言代码小写}.php
```

- `gettext:extract` 的选项：
  - `--path`：POT 所在目录；
  - `--source`：要扫描的目录或文件，可以写多次。
- `gettext:compile` 的选项：
  - `--path`：.po 所在目录；
  - `--compiled`：输出目录。
- 不写选项时用配置里的值。
- `Plural-Forms` 表达式不合法时，`gettext:compile` 会报错，跳过这个文件，并以非零码退出。

如果项目没有执行服务发现，可以在 `config/console.php` 里手动注册：

```php
'commands' => [
    \think\gettext\command\Extract::class,
    \think\gettext\command\Compile::class,
],
```

提取工具认这几种写法：
- `translate`、`translate_plural`、`msgid` 三个函数的调用，支持命名参数；
- `#[Translatable]` 标记的类常量、属性默认值；
- 紧挨在调用上方的 `// translators:` 注释。

原文是插值、拼接出来的，或上下文不是字面量时，跳过并输出「文件:行号」形式的警告；原文是变量、数组元素时直接跳过（应在定义处标记）。

## 与前端对接

前端把界面语言放进 `Accept-Language` 请求头，值把 `_` 换成 `-`，例如 `zh-CN`。中间件按 q 值从高到低挑选支持的语言，匹配规则与前端的 `detectLanguage` 相同：
- 不区分大小写，也不区分 `-` 和 `_`；
- 每个标签先找完全匹配，再按主语言匹配。例如 `zh-TW` 匹配 `zh_CN`。

## 常驻进程（think-swoole）下的请求隔离

当前语言是一个**不可变**的 `think\gettext\Locale` 对象，记在**当前请求的容器**里，`translate()` 每次都从容器取：

- 中间件在每个请求开始时，往当前容器里绑定一个新的 Locale。
  - think-swoole 每个请求会克隆一份容器，这次绑定只影响本请求；
  - 请求里新开的子协程用的也是同一份。
- `Locale::using()` 同样只临时替换当前容器里的那一份，执行完换回。
- 换语言总是生成新对象，不修改原对象。所以即使某个 Locale 被多个请求共享，也不会互相影响。

因此**不需要**把它加进 `swoole.instances`。请不要在单例、服务对象里保存 Locale，需要时用 `Locale::current()` 或 `translate()` 获取。

语言包按进程缓存：重新编译后要重启 worker 才会生效。

## 测试

```bash
composer install
vendor/bin/phpunit
```

## 许可

Apache-2.0
