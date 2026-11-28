<?php

use think\gettext\Locale;

if (!function_exists('translate')) {
    /**
     * 翻译一条消息（当前请求的语言）。
     *
     * ```php
     * translate('Save');
     * translate('Deleted %s', [$name]);
     * translate('Open', [], 'verb');
     * ```
     *
     * @param string $message 英文原文（msgid），必须是字符串字面量，gettext:extract 才能提取
     * @param array  $args    占位符 %s、%d、%2$s 等的值
     * @param string $context 上下文（msgctxt），区分同一原文的不同含义
     */
    function translate(string $message, array $args = [], string $context = ''): string
    {
        return Locale::current()->translate($message, $args, $context);
    }
}

if (!function_exists('translate_plural')) {
    /**
     * 按数量翻译单复数（当前请求的语言），规则取语言包的 Plural-Forms。
     *
     * ```php
     * translate_plural($count, '%d member', '%d members', [$count]);
     * ```
     */
    function translate_plural(int $n, string $singular, string $plural, array $args = [], string $context = ''): string
    {
        return Locale::current()->translatePlural($n, $singular, $plural, $args, $context);
    }
}

if (!function_exists('msgid')) {
    /**
     * 只标记、不翻译：gettext:extract 会把它收进 POT，用的地方再 translate()。
     * 用于 config 文件、数组等先定义、后显示的文字
     */
    function msgid(string $message): string
    {
        return $message;
    }
}
