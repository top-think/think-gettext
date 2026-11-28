<?php

namespace think\gettext\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\gettext\extractor\Extractor;

/**
 * php think gettext:extract：扫描源码，写出 {path}/messages.pot
 */
class Extract extends Command
{
    protected function configure()
    {
        $this->setName('gettext:extract')
            ->addOption('path', null, Option::VALUE_REQUIRED, 'Directory of messages.pot, relative to the project root')
            ->addOption('source', null, Option::VALUE_REQUIRED | Option::VALUE_IS_ARRAY, 'Directory or file to scan, relative to the project root (repeatable)')
            ->setDescription('Extract translatable messages from PHP sources into messages.pot');
    }

    protected function execute(Input $input, Output $output)
    {
        $config  = $this->app->config->get('gettext', []);
        $root    = $this->app->getRootPath();
        $path    = $input->getOption('path') ?: ($config['path'] ?? 'i18n');
        $sources = $input->getOption('source') ?: ($config['sources'] ?? ['app', 'config']);

        $extractor    = new Extractor($root);
        $translations = $extractor->extract((array) $sources);
        $target       = self::resolve($path, $root) . '/messages.pot';

        Extractor::save($translations, $target);

        foreach ($extractor->warnings() as $warning) {
            $output->writeln("<comment>warning: {$warning}</comment>");
        }
        $output->writeln(sprintf(
            '<info>%d files, %d messages -> %s</info>',
            $extractor->files(),
            count($translations),
            $target
        ));

        return 0;
    }

    private static function resolve(string $path, string $root): string
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        if (preg_match('#^([a-zA-Z]:)?/#', $path)) {
            return $path;
        }
        return rtrim(str_replace('\\', '/', $root), '/') . '/' . $path;
    }
}
