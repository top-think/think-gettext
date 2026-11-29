<?php

namespace think\gettext\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\gettext\compiler\Compiler;

/**
 * php think gettext:compile：把 {path}/*.po 编译成 {compiled}/{语言}.php
 */
class Compile extends Command
{
    protected function configure()
    {
        $this->setName('gettext:compile')
            ->addOption('path', null, Option::VALUE_REQUIRED, 'Directory of the .po files, relative to the project root')
            ->addOption('compiled', null, Option::VALUE_REQUIRED, 'Output directory of the compiled PHP files, relative to the project root')
            ->setDescription('Compile .po files into PHP language packs');
    }

    protected function execute(Input $input, Output $output)
    {
        $config   = $this->app->config->get('gettext', []);
        $root     = $this->app->getRootPath();
        $path     = self::resolve($input->getOption('path') ?: ($config['path'] ?? 'i18n'), $root);
        $compiled = self::resolve($input->getOption('compiled') ?: ($config['compiled'] ?? 'i18n/compiled'), $root);

        $results = (new Compiler())->compileDirectory($path, $compiled);
        if ($results === []) {
            $output->writeln("<comment>No .po files in {$path}</comment>");
            return 0;
        }

        $failed = false;
        foreach ($results as $result) {
            if (isset($result['error'])) {
                $failed = true;
                $output->writeln("<error>{$result['error']}, skipped</error>");
                continue;
            }
            $output->writeln(sprintf(
                '<info>%s: %d entries, %d skipped -> %s</info>',
                $result['file'],
                $result['entries'],
                $result['skipped'],
                $result['output']
            ));
        }

        return $failed ? 1 : 0;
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
