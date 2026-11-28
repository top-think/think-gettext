<?php

namespace think\gettext;

use Closure;
use UnexpectedValueException;

/**
 * 复数规则：把 .po 头 Plural-Forms 里的 plural= 表达式解析成闭包。
 *
 * 只支持 gettext 用到的 C 表达式子集（n、整数、算术、比较、逻辑、三元、括号），
 * 用递归下降解析，不用 eval；同一个表达式只解析一次
 */
final class Plural
{
    /** @var array<string, Closure> */
    private static array $cache = [];

    /** 运算符优先级，从低到高 */
    private const LEVELS = [
        ['||'],
        ['&&'],
        ['==', '!='],
        ['<', '<=', '>', '>='],
        ['+', '-'],
        ['*', '/', '%'],
    ];

    /**
     * 没有 Plural-Forms 时的规则：n 不等于 1 时用复数
     */
    public static function default(): Closure
    {
        return static fn(int $n): int => $n != 1 ? 1 : 0;
    }

    /**
     * 解析 plural= 表达式，返回「数量 → 形式序号」的闭包；表达式不合法时返回 null
     */
    public static function compile(string $expression): ?Closure
    {
        $expression = trim($expression);
        if (isset(self::$cache[$expression])) {
            return self::$cache[$expression];
        }

        $tokens = self::tokenize($expression);
        if ($tokens === null || $tokens === []) {
            return null;
        }

        $position = 0;
        try {
            $evaluate = self::ternary($tokens, $position);
        } catch (UnexpectedValueException) {
            return null;
        }
        if ($position !== count($tokens)) {
            return null;
        }

        return self::$cache[$expression] = static fn(int $n): int => (int) $evaluate($n);
    }

    /**
     * 从 Plural-Forms 头里取出 plural= 表达式
     */
    public static function expression(?string $header): ?string
    {
        if ($header !== null && preg_match('/(?:^|;)\s*plural\s*=\s*([^;]+)/', $header, $match)) {
            return trim($match[1]);
        }
        return null;
    }

    /**
     * @return string[]|null
     */
    private static function tokenize(string $expression): ?array
    {
        $tokens = [];
        $offset = 0;
        $length = strlen($expression);
        while ($offset < $length) {
            if (!preg_match('/\G\s*(\d+|n|\|\||&&|==|!=|<=|>=|[<>!?:()+\-*\/%])/', $expression, $match, 0, $offset)) {
                if (trim(substr($expression, $offset)) === '') {
                    break;
                }
                return null;
            }
            $tokens[] = $match[1];
            $offset  += strlen($match[0]);
        }
        return $tokens;
    }

    private static function ternary(array $tokens, int &$position): Closure
    {
        $condition = self::binary($tokens, $position, 0);
        if (($tokens[$position] ?? null) !== '?') {
            return $condition;
        }
        $position++;
        $then = self::ternary($tokens, $position);
        self::expect($tokens, $position, ':');
        $else = self::ternary($tokens, $position);

        return static fn(int $n) => $condition($n) ? $then($n) : $else($n);
    }

    private static function binary(array $tokens, int &$position, int $level): Closure
    {
        if ($level >= count(self::LEVELS)) {
            return self::unary($tokens, $position);
        }

        $left = self::binary($tokens, $position, $level + 1);
        while (in_array($tokens[$position] ?? null, self::LEVELS[$level], true)) {
            $operator = $tokens[$position++];
            $right    = self::binary($tokens, $position, $level + 1);
            $previous = $left;
            $left     = match ($operator) {
                '||' => static fn(int $n) => (int) ($previous($n) || $right($n)),
                '&&' => static fn(int $n) => (int) ($previous($n) && $right($n)),
                '==' => static fn(int $n) => (int) ($previous($n) == $right($n)),
                '!=' => static fn(int $n) => (int) ($previous($n) != $right($n)),
                '<' => static fn(int $n) => (int) ($previous($n) < $right($n)),
                '<=' => static fn(int $n) => (int) ($previous($n) <= $right($n)),
                '>' => static fn(int $n) => (int) ($previous($n) > $right($n)),
                '>=' => static fn(int $n) => (int) ($previous($n) >= $right($n)),
                '+' => static fn(int $n) => $previous($n) + $right($n),
                '-' => static fn(int $n) => $previous($n) - $right($n),
                '*' => static fn(int $n) => $previous($n) * $right($n),
                '/' => static fn(int $n) => ($divisor = $right($n)) == 0 ? 0 : intdiv($previous($n), $divisor),
                '%' => static fn(int $n) => ($divisor = $right($n)) == 0 ? 0 : $previous($n) % $divisor,
            };
        }
        return $left;
    }

    private static function unary(array $tokens, int &$position): Closure
    {
        $token = $tokens[$position++] ?? throw new UnexpectedValueException('Unexpected end of expression');

        if ($token === '!') {
            $operand = self::unary($tokens, $position);
            return static fn(int $n) => (int) !$operand($n);
        }
        if ($token === '(') {
            $inner = self::ternary($tokens, $position);
            self::expect($tokens, $position, ')');
            return $inner;
        }
        if ($token === 'n') {
            return static fn(int $n) => $n;
        }
        if (ctype_digit($token)) {
            $value = (int) $token;
            return static fn(int $n) => $value;
        }
        throw new UnexpectedValueException("Unexpected token {$token}");
    }

    private static function expect(array $tokens, int &$position, string $token): void
    {
        if (($tokens[$position] ?? null) !== $token) {
            throw new UnexpectedValueException("Expected {$token}");
        }
        $position++;
    }
}
