<?php

namespace think\gettext;

use Attribute;

/**
 * 标记类常量、属性默认值里需要翻译的字符串。
 *
 * PHP 的常量表达式里不能调用函数，所以这些地方写不了 msgid()。
 * 加上这个标记后，gettext:extract 会收集其中的字符串（keys 指定时只收这些键的值），
 * 使用的地方再 translate($value, [], $context)。
 *
 * ```php
 * #[Translatable(keys: ['name'], context: 'plan')]
 * const PLANS = ['free' => ['name' => 'Free', 'price' => 0]];
 *
 * #[Translatable]
 * protected $title = 'Fill in a form';
 * ```
 */
#[Attribute(Attribute::TARGET_CLASS_CONSTANT | Attribute::TARGET_PROPERTY)]
final class Translatable
{
    /**
     * @param string[]|null $keys    只收集这些键的值；null 表示收集所有字符串
     * @param string        $context 上下文（msgctxt）
     */
    public function __construct(public ?array $keys = null, public string $context = '')
    {
    }
}
