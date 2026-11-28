<?php

namespace app\sample;

use think\gettext\Translatable;

class Sample
{
    #[Translatable(keys: ['name'], context: 'plan')]
    const PLANS = [
        'free' => ['name' => 'Free', 'price' => 0, 'code' => 'free-plan'],
        'pro'  => ['name' => 'Pro', 'price' => 99],
    ];

    #[Translatable]
    const SOURCES = ['web' => 'Web page', 'api' => 'API'];

    #[Translatable]
    protected $title = 'Fill in a form';

    // 没有标记：不收集
    const CODES = ['Not collected'];

    public function show(string $name, int $count, string $key): array
    {
        // translators: %s is the name of the bot
        $deleted = translate('Deleted %s', [$name]);

        return [
            $deleted,
            translate('Open', [], 'verb'),
            translate('Open', [], 'state'),
            translate_plural($count, '%d member', '%d members', [$count]),
            translate('Save'),
            \translate('Save'),
            msgid('Marked only'),
            translate('Joined ' . 'literal'),
            translate(message: 'Named argument', context: 'named'),
            translate(self::SOURCES[$key] ?? 'Fallback'),
            translate("Hello $name"),
            translate('Dynamic context', [], $key),
            translate(...[$name]),
            translate('Hello ' . $name),
        ];
    }
}
