<?php

namespace think\gettext;

/**
 * printf 风格的占位符，规则与前端 @topthink/gettext 相同：
 * %[序号$][标志][宽度][.精度](s|d|i|f|%)，例如 %s、%d、%.1f、%2$s、%%。
 *
 * 和 sprintf 不同：参数不够时保留占位符原样，不抛异常；不是占位符的 % 原样输出；
 * 没有参数时不做任何替换
 */
final class Formatter
{
    private const SPECIFIER = '/%(?:([1-9]\d*)\$)?([-0]*)(\d+)?(?:\.(\d+))?([sdif%])/';

    public static function format(string $format, array $args = []): string
    {
        if ($args === [] || !str_contains($format, '%')) {
            return $format;
        }

        $args = array_values($args);
        $next = 0;

        return preg_replace_callback(self::SPECIFIER, static function (array $match) use ($args, &$next): string {
            [$specifier, $number, $flags, $width, $precision, $conversion] = $match + [5 => ''];

            if ($conversion === '%') {
                return $specifier === '%%' ? '%' : $specifier;
            }

            $index = $number !== '' ? (int) $number - 1 : $next++;
            if (!array_key_exists($index, $args)) {
                return $specifier;
            }

            $value = $args[$index];
            $text  = match ($conversion) {
                'd', 'i' => (string) (int) $value,
                'f' => number_format((float) $value, $precision === '' ? 6 : (int) $precision, '.', ''),
                default => $precision === '' ? (string) $value : mb_substr((string) $value, 0, (int) $precision),
            };

            $size = (int) $width;
            $gap  = $size - mb_strlen($text);
            if ($gap > 0) {
                if (str_contains($flags, '-')) {
                    $text .= str_repeat(' ', $gap);
                } elseif (str_contains($flags, '0') && $conversion !== 's') {
                    $negative = str_starts_with($text, '-');
                    $digits   = $negative ? substr($text, 1) : $text;
                    $text     = ($negative ? '-' : '') . str_repeat('0', $gap) . $digits;
                } else {
                    $text = str_repeat(' ', $gap) . $text;
                }
            }

            return $text;
        }, $format);
    }
}
