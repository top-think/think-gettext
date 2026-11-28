<?php

namespace think\gettext;

use think\App;
use think\Config;
use think\gettext\command\Compile;
use think\gettext\command\Extract;

class Service extends \think\Service
{
    public function register()
    {
        // 只绑定，不在这里创建：Locale 在第一次用到的容器里按配置创建，当前语言是默认语言
        $this->app->bind(Locale::class, static function (Config $config, App $app) {
            return Locale::fromConfig($config->get('gettext', []), $app->getRootPath());
        });
    }

    public function boot()
    {
        $this->commands([
            Extract::class,
            Compile::class,
        ]);
    }
}
