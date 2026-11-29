<?php

namespace think\gettext;

use think\Container;

/**
 * 当前语言。
 *
 * 不可变：换语言用 withLanguage() 得到一个新对象，原对象从不修改。
 * 当前请求用哪个对象，记在当前请求的容器里（Locale::class），翻译函数每次都从容器取：
 * - 中间件 DetectLanguage 在每个请求开始时往当前容器里绑定一个新的 Locale；
 * - think-swoole 每个请求克隆一份容器，这次绑定只影响本请求，请求里新开的子协程用的也是同一份；
 * - 队列、通知这类要临时换语言的地方用 Locale::using()，同样只替换当前容器里的那一份。
 *
 * 所以即使某个 Locale 对象被多个请求共享，也不会互相影响。不要在单例、服务对象里保存 Locale
 */
final class Locale
{
    private string $language;

    /** @var string[] */
    private array $languages;

    /**
     * @param string   $language  当前语言；不在支持列表里时用默认语言
     * @param string   $default   默认语言
     * @param string[] $languages 支持的语言
     * @param string   $directory 编译好的语言包所在目录
     */
    public function __construct(string $language, private string $default = 'en_US', array $languages = [], private string $directory = '')
    {
        $this->languages = array_values(array_unique(array_merge($languages, [$default])));
        $this->language  = $this->match($language) ?? $this->default;
    }

    /**
     * 按 config/gettext.php 创建，当前语言是默认语言
     */
    public static function fromConfig(array $config, string $root = ''): self
    {
        $default   = (string) ($config['default'] ?? 'en_US');
        $languages = (array) ($config['languages'] ?? [$default]);
        $compiled  = (string) ($config['compiled'] ?? 'i18n/compiled');

        return new self($default, $default, $languages, self::resolvePath($compiled, $root));
    }

    /**
     * 当前请求的 Locale
     */
    public static function current(): self
    {
        return Container::getInstance()->make(self::class);
    }

    /**
     * 在指定语言下执行回调，执行完（包括抛出异常时）换回原来的语言。
     * 只替换当前容器里的 Locale，不影响其它请求
     */
    public static function using(string $language, callable $callback): mixed
    {
        $container = Container::getInstance();
        $previous  = $container->make(self::class);
        $container->instance(self::class, $previous->withLanguage($language));

        try {
            return $callback();
        } finally {
            $container->instance(self::class, $previous);
        }
    }

    /**
     * 换成另一种语言：返回新对象；语言不支持时用默认语言
     */
    public function withLanguage(string $language): self
    {
        return new self($language, $this->default, $this->languages, $this->directory);
    }

    public function language(): string
    {
        return $this->language;
    }

    public function default(): string
    {
        return $this->default;
    }

    /**
     * @return string[]
     */
    public function languages(): array
    {
        return $this->languages;
    }

    public function catalog(): Catalog
    {
        return Catalog::load($this->directory, $this->language);
    }

    public function translate(string $message, array $args = [], string $context = ''): string
    {
        return $this->catalog()->translate($message, $args, $context);
    }

    public function translatePlural(int $n, string $singular, string $plural, array $args = [], string $context = ''): string
    {
        return $this->catalog()->translatePlural($n, $singular, $plural, $args, $context);
    }

    /**
     * 找出与语言标签对应的支持语言：不区分大小写，也不区分 - 和 _；
     * 先找完全匹配（zh-CN → zh_CN），再按主语言匹配（zh-TW、zh → zh_CN）。规则与前端 detectLanguage 相同
     */
    public function match(string $tag): ?string
    {
        $normalized = self::normalize($tag);
        if ($normalized === '') {
            return null;
        }
        foreach ($this->languages as $language) {
            if (self::normalize($language) === $normalized) {
                return $language;
            }
        }
        $primary = explode('_', $normalized)[0];
        foreach ($this->languages as $language) {
            if (explode('_', self::normalize($language))[0] === $primary) {
                return $language;
            }
        }
        return null;
    }

    /**
     * 按 Accept-Language 挑选支持的语言：按 q 值从高到低，q 相同按出现顺序，q=0 的忽略；
     * 都不支持时返回 null
     */
    public function negotiate(string $header): ?string
    {
        $tags = [];
        foreach (explode(',', $header) as $order => $part) {
            $pieces = explode(';', trim($part));
            $tag    = trim($pieces[0]);
            $q      = 1.0;
            foreach (array_slice($pieces, 1) as $parameter) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/i', $parameter, $match)) {
                    $q = (float) $match[1];
                }
            }
            if ($tag !== '' && $tag !== '*' && $q > 0) {
                $tags[] = [$tag, $q, $order];
            }
        }

        usort($tags, static fn(array $a, array $b) => [$b[1], $a[2]] <=> [$a[1], $b[2]]);

        foreach ($tags as [$tag]) {
            $language = $this->match($tag);
            if ($language !== null) {
                return $language;
            }
        }
        return null;
    }

    private static function normalize(string $language): string
    {
        return strtolower(str_replace('-', '_', trim($language)));
    }

    private static function resolvePath(string $path, string $root): string
    {
        if ($root === '' || $path === '' || preg_match('#^([a-zA-Z]:)?[/\\\\]#', $path)) {
            return $path;
        }
        return rtrim($root, '/\\') . DIRECTORY_SEPARATOR . $path;
    }
}
