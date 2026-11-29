<?php

namespace think\gettext\extractor;

use Gettext\Translation;
use Gettext\Translations;
use PhpParser\Comment;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;
use think\gettext\Translatable;

/**
 * php-parser 访问器：收集一个文件里需要翻译的文字。
 *
 * - translate('msgid', $args, 'context')
 * - translate_plural($n, 'singular', 'plural', $args, 'context')
 * - msgid('msgid')
 * - #[Translatable] / #[Translatable(keys: [...], context: '...')] 标记的类常量、属性默认值
 * - 紧挨着调用的 // translators: 注释，写成译者说明（#.）
 *
 * 原文不是字符串字面量时跳过：变量、数组元素等（引用标记过的文字）不警告，插值、拼接出来的原文警告；
 * 上下文不是字面量时跳过并警告
 */
final class Visitor extends NodeVisitorAbstract
{
    /**
     * 函数 => [参数名 => 位置]
     */
    private const FUNCTIONS = [
        'translate'        => ['message' => 0, 'context' => 2],
        'translate_plural' => ['singular' => 1, 'plural' => 2, 'context' => 4],
        'msgid'            => ['message' => 0],
    ];

    /** 当前文件（相对项目根目录） */
    public string $file = '';

    /** @var string[] */
    public array $warnings = [];

    public function __construct(private Translations $translations)
    {
    }

    public function enterNode(Node $node)
    {
        if ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name) {
            $name = strtolower($node->name->getLast());
            if (isset(self::FUNCTIONS[$name])) {
                $this->handleCall($node, $name);
            }
        } elseif (($node instanceof Node\Stmt\ClassConst || $node instanceof Node\Stmt\Property) && $node->attrGroups) {
            $this->handleAttributes($node);
        }
        return null;
    }

    private function handleCall(Node\Expr\FuncCall $call, string $name): void
    {
        $parameters = self::FUNCTIONS[$name];

        foreach ($call->args as $arg) {
            if ($arg instanceof Node\VariadicPlaceholder || $arg->unpack) {
                $this->warn($call, "{$name}() with unpacked arguments, skipped");
                return;
            }
        }

        $messageParameter = isset($parameters['message']) ? 'message' : 'singular';
        $message          = $this->stringArgument($call, $name, $parameters[$messageParameter], $messageParameter, true);
        if ($message === null) {
            return;
        }

        $plural = null;
        if (isset($parameters['plural'])) {
            $plural = $this->stringArgument($call, $name, $parameters['plural'], 'plural', true);
            if ($plural === null) {
                return;
            }
        }

        $context = '';
        if (isset($parameters['context'])) {
            $value = $this->stringArgument($call, $name, $parameters['context'], 'context', false);
            if ($value === false) {
                return;
            }
            $context = $value ?? '';
        }

        $this->add($context, $message, $plural, $call, $this->translatorsComment($call));
    }

    /**
     * 取一个参数的字符串字面量值（按位置或参数名）。
     * 返回 null 表示没有这个参数；不是字面量时记警告，必填参数返回 null，选填参数返回 false
     */
    private function stringArgument(Node\Expr\FuncCall $call, string $function, int $position, string $parameter, bool $required): string|false|null
    {
        $argument = null;
        foreach ($call->args as $index => $arg) {
            if ($arg->name !== null ? $arg->name->toString() === $parameter : $index === $position) {
                $argument = $arg;
                break;
            }
        }

        if ($argument === null) {
            if ($required) {
                $this->warn($call, "{$function}() is missing the {$parameter} argument, skipped");
            }
            return null;
        }

        $value = self::literal($argument->value);
        if ($value !== null) {
            return $value;
        }

        // 原文是变量、数组元素、常量等：通常是用 msgid() / #[Translatable] 标记过的文字，在定义处已经提取，不警告；
        // 用插值、拼接现场拼出来的原文没法提取，警告。上下文不是字面量时一律警告
        $building = $argument->value instanceof Node\Scalar\InterpolatedString
            || $argument->value instanceof Node\Expr\BinaryOp\Concat;
        if (!$required || $building) {
            $this->warn($call, "{$function}() {$parameter} is not a string literal ({$argument->value->getType()}), skipped");
        }
        return $required ? null : false;
    }

    /**
     * 字符串字面量，或由字面量拼接成的字符串
     */
    private static function literal(Node\Expr $expression): ?string
    {
        if ($expression instanceof Node\Scalar\String_) {
            return $expression->value;
        }
        if ($expression instanceof Node\Expr\BinaryOp\Concat) {
            $left  = self::literal($expression->left);
            $right = $left === null ? null : self::literal($expression->right);
            return $right === null ? null : $left . $right;
        }
        return null;
    }

    private function handleAttributes(Node\Stmt\ClassConst|Node\Stmt\Property $node): void
    {
        foreach ($node->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if (ltrim($attribute->name->toString(), '\\') !== Translatable::class) {
                    continue;
                }

                $keys    = null;
                $context = '';
                foreach ($attribute->args as $index => $arg) {
                    $parameter = $arg->name?->toString() ?? ($index === 0 ? 'keys' : ($index === 1 ? 'context' : ''));
                    if ($parameter === 'keys' && $arg->value instanceof Node\Expr\Array_) {
                        $keys = [];
                        foreach ($arg->value->items as $item) {
                            if ($item !== null && ($key = self::literal($item->value)) !== null) {
                                $keys[] = $key;
                            }
                        }
                    } elseif ($parameter === 'context') {
                        $value = self::literal($arg->value);
                        if ($value === null) {
                            $this->warn($node, '#[Translatable] context is not a string literal, skipped');
                            continue 2;
                        }
                        $context = $value;
                    }
                }

                $values = $node instanceof Node\Stmt\ClassConst
                    ? array_map(static fn(Node\Const_ $constant) => $constant->value, $node->consts)
                    : array_map(static fn(Node\PropertyItem $property) => $property->default, $node->props);

                foreach ($values as $value) {
                    $this->collectStrings($value, $keys, $context);
                }
            }
        }
    }

    /**
     * 收集常量表达式里的字符串：数组逐层展开，没有字符串键的元素沿用上一层的键
     */
    private function collectStrings(?Node\Expr $value, ?array $keys, string $context, ?string $key = null): void
    {
        if ($value === null) {
            return;
        }
        if ($value instanceof Node\Expr\Array_) {
            foreach ($value->items as $item) {
                if ($item === null) {
                    continue;
                }
                $itemKey = $item->key instanceof Node\Scalar\String_ ? $item->key->value : $key;
                $this->collectStrings($item->value, $keys, $context, $itemKey);
            }
            return;
        }

        $text = self::literal($value);
        if ($text !== null && $text !== '' && ($keys === null || ($key !== null && in_array($key, $keys, true)))) {
            $this->add($context, $text, null, $value);
        }
    }

    /**
     * 调用所在语句上紧挨着的 // translators: 注释
     */
    private function translatorsComment(Node $call): ?string
    {
        for ($node = $call; $node !== null; $node = $node->getAttribute('parent')) {
            /** @var Comment $comment */
            foreach ($node->getAttribute('comments', []) as $comment) {
                if ($comment->getEndLine() >= $call->getStartLine() - 1
                    && preg_match('#^(?://|\#|/\*+)\s*translators:\s*(.+?)\s*(?:\*/)?$#is', trim($comment->getText()), $match)) {
                    return preg_replace('/\s+/', ' ', $match[1]);
                }
            }
            if ($node instanceof Node\Stmt) {
                break;
            }
        }
        return null;
    }

    private function add(string $context, string $message, ?string $plural, Node $node, ?string $comment = null): void
    {
        if ($message === '') {
            $this->warn($node, 'empty message, skipped');
            return;
        }

        $context     = $context === '' ? null : $context;
        $translation = $this->translations->find($context, $message);
        if ($translation === null) {
            $translation = Translation::create($context, $message);
            $this->translations->add($translation);
        }
        if ($plural !== null && $translation->getPlural() === null) {
            $translation->setPlural($plural);
            $translation->translatePlural('');
        }
        $translation->getReferences()->add($this->file, $node->getStartLine());
        if ($comment !== null) {
            $translation->getExtractedComments()->add($comment);
        }
    }

    private function warn(Node $node, string $message): void
    {
        $this->warnings[] = "{$this->file}:{$node->getStartLine()} {$message}";
    }
}
