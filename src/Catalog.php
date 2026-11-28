<?php

namespace think\gettext;

use Closure;

/**
 * 一种语言的语言包：gettext:compile 生成的 PHP 数组文件。
 *
 * 只读，按「目录 + 语言」在进程内缓存，常驻进程（Swoole）里各请求共享同一份；
 * 语言包改动后需要重启进程才会生效
 */
final class Catalog
{
    /** @var array<string, Catalog> */
    private static array $loaded = [];

    private Closure $plural;

    /**
     * @param array<string, array<string, string|string[]>> $contexts 上下文 => [msgid => 译文]
     */
    public function __construct(
        private string $language,
        private array $contexts = [],
        ?string $plural = null
    ) {
        $this->plural = ($plural !== null ? Plural::compile($plural) : null) ?? Plural::default();
    }

    /**
     * 读取编译好的语言包，文件名是语言代码的小写形式（zh_CN → zh_cn.php）；文件不存在时是空语言包
     */
    public static function load(string $directory, string $language): self
    {
        $key = $directory . '|' . $language;
        if (!isset(self::$loaded[$key])) {
            $file = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . strtolower($language) . '.php';
            $data = $directory !== '' && is_file($file) ? include $file : [];
            $data = is_array($data) ? $data : [];

            self::$loaded[$key] = new self($language, $data['contexts'] ?? [], $data['plural'] ?? null);
        }
        return self::$loaded[$key];
    }

    /**
     * 清空进程内缓存（测试、重新编译后使用）
     */
    public static function flush(): void
    {
        self::$loaded = [];
    }

    public function language(): string
    {
        return $this->language;
    }

    public function translate(string $message, array $args = [], string $context = ''): string
    {
        $text = $this->contexts[$context][$message] ?? $message;
        if (is_array($text)) {
            $text = $text[0] ?? '';
        }
        if ($text === '') {
            $text = $message;
        }
        return Formatter::format($text, $args);
    }

    /**
     * 复数：按语言包的 Plural-Forms 算出形式序号。序号超出已有形式时取最后一种；
     * 这一形式没有译文时，按 n != 1 在原文单复数之间选
     */
    public function translatePlural(int $n, string $singular, string $plural, array $args = [], string $context = ''): string
    {
        $forms = $this->contexts[$context][$singular] ?? null;
        $text  = '';
        if (is_array($forms) && $forms !== []) {
            $index = ($this->plural)($n);
            $index = max(0, min($index, count($forms) - 1));
            $text  = (string) ($forms[$index] ?? '');
        } elseif (is_string($forms)) {
            $text = $forms;
        }
        if ($text === '') {
            $text = $n != 1 ? $plural : $singular;
        }
        return Formatter::format($text, $args);
    }
}
