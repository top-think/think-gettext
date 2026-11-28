<?php

namespace think\gettext\middleware;

use Closure;
use think\Container;
use think\gettext\Locale;
use think\Request;
use think\Response;

/**
 * 按请求头 Accept-Language 设定本次请求的语言，匹配不上时用默认语言。
 * 每个请求都往当前容器里绑定一个新的 Locale，不修改共享的对象
 */
class DetectLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        $container = Container::getInstance();
        /** @var Locale $locale */
        $locale   = $container->make(Locale::class);
        $language = $locale->negotiate((string) $request->header('accept-language', ''));

        $container->instance(Locale::class, $locale->withLanguage($language ?? $locale->default()));

        return $next($request);
    }
}
