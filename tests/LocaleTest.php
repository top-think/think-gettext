<?php

namespace think\gettext\tests;

use Closure;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use think\Container;
use think\gettext\Catalog;
use think\gettext\Locale;
use think\gettext\middleware\DetectLanguage;
use think\Request;
use think\Response;

class LocaleTest extends TestCase
{
    private const LANGUAGES = ['en_US', 'zh_CN', 'ja_JP'];

    protected function setUp(): void
    {
        $container = new Container();
        $container->bind(Locale::class, static fn() => new Locale('en_US', 'en_US', self::LANGUAGES, __DIR__ . '/fixtures/compiled'));
        Container::setInstance($container);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        Catalog::flush();
    }

    private function locale(): Locale
    {
        return new Locale('en_US', 'en_US', self::LANGUAGES);
    }

    public function testMatch(): void
    {
        $locale = $this->locale();

        $this->assertSame('zh_CN', $locale->match('zh-CN'));
        $this->assertSame('zh_CN', $locale->match('ZH_cn'));
        $this->assertSame('zh_CN', $locale->match('zh-TW'));
        $this->assertSame('zh_CN', $locale->match('zh'));
        $this->assertSame('ja_JP', $locale->match('ja'));
        $this->assertNull($locale->match('fr-FR'));
        $this->assertNull($locale->match(''));
    }

    public function testNegotiate(): void
    {
        $locale = $this->locale();

        $this->assertSame('ja_JP', $locale->negotiate('ja,en-US;q=0.8,zh-CN;q=0.9'));
        $this->assertSame('zh_CN', $locale->negotiate('zh-TW,zh;q=0.9'));
        $this->assertSame('zh_CN', $locale->negotiate('zh_CN'));
        $this->assertSame('ja_JP', $locale->negotiate('de;q=0, ja;q=0.1'));
        $this->assertSame('en_US', $locale->negotiate('fr-FR, en;q=0.5'));
        $this->assertNull($locale->negotiate('fr-FR,fr;q=0.9'));
        $this->assertNull($locale->negotiate('ja;q=0'));
        $this->assertNull($locale->negotiate('*'));
        $this->assertNull($locale->negotiate(''));
    }

    public function testUnsupportedLanguageUsesDefault(): void
    {
        $this->assertSame('en_US', (new Locale('fr_FR', 'en_US', self::LANGUAGES))->language());
        $this->assertSame('zh_CN', (new Locale('zh-cn', 'en_US', self::LANGUAGES))->language());
    }

    public function testDefaultIsAlwaysSupported(): void
    {
        $locale = new Locale('zh_CN', 'zh_CN', ['en_US']);

        $this->assertSame(['en_US', 'zh_CN'], $locale->languages());
        $this->assertSame('zh_CN', $locale->language());
    }

    public function testWithLanguageKeepsTheOriginal(): void
    {
        $locale   = $this->locale();
        $japanese = $locale->withLanguage('ja');

        $this->assertNotSame($locale, $japanese);
        $this->assertSame('en_US', $locale->language());
        $this->assertSame('ja_JP', $japanese->language());
        $this->assertSame('en_US', $locale->withLanguage('fr')->language());
    }

    public function testFromConfig(): void
    {
        $locale = Locale::fromConfig([
            'languages' => ['en_US', 'zh_CN'],
            'default'   => 'zh_CN',
            'compiled'  => 'fixtures/compiled',
        ], __DIR__);

        $this->assertSame('zh_CN', $locale->language());
        $this->assertSame('保存', $locale->translate('Save'));
    }

    public function testUsingRestoresThePreviousLocale(): void
    {
        $before = Locale::current();

        $inside = Locale::using('zh_CN', static fn() => [Locale::current()->language(), translate('Save')]);

        $this->assertSame(['zh_CN', '保存'], $inside);
        $this->assertSame($before, Locale::current());
        $this->assertSame('en_US', $before->language());
        $this->assertSame('Save', translate('Save'));
    }

    public function testUsingRestoresAfterException(): void
    {
        $before = Locale::current();

        try {
            Locale::using('ja_JP', static function () {
                throw new RuntimeException('failed');
            });
            $this->fail('The exception should be rethrown');
        } catch (RuntimeException) {
        }

        $this->assertSame($before, Locale::current());
    }

    public function testMiddlewareBindsANewLocaleForTheRequest(): void
    {
        $shared  = Locale::current();
        $request = (new Request())->withHeader(['Accept-Language' => 'zh-CN,zh;q=0.9,en;q=0.8']);

        $seen = null;
        (new DetectLanguage())->handle($request, $this->next(function () use (&$seen) {
            $seen = [Locale::current()->language(), translate('Save')];
        }));

        $this->assertSame(['zh_CN', '保存'], $seen);
        $this->assertSame('en_US', $shared->language(), 'the shared Locale must not change');
        $this->assertNotSame($shared, Locale::current());
    }

    public function testMiddlewareFallsBackToDefault(): void
    {
        Container::getInstance()->instance(Locale::class, new Locale('en_US', 'zh_CN', self::LANGUAGES));

        $seen = null;
        (new DetectLanguage())->handle((new Request())->withHeader(['Accept-Language' => 'fr-FR']), $this->next(function () use (&$seen) {
            $seen = Locale::current()->language();
        }));
        $this->assertSame('zh_CN', $seen);

        (new DetectLanguage())->handle(new Request(), $this->next(function () use (&$seen) {
            $seen = Locale::current()->language();
        }));
        $this->assertSame('zh_CN', $seen);
    }

    private function next(Closure $callback): Closure
    {
        return static function () use ($callback): Response {
            $callback();
            return new class extends Response {
            };
        };
    }
}
