<?php

namespace think\gettext\tests;

use Gettext\Generator\PoGenerator;
use Gettext\Loader\PoLoader;
use PHPUnit\Framework\TestCase;
use think\Container;
use think\gettext\Catalog;
use think\gettext\compiler\Compiler;
use think\gettext\extractor\Extractor;
use think\gettext\Locale;

/**
 * extract → 翻译 .po → compile → translate()：提取出的 msgid 与运行时查表用的完全一致
 */
class RoundTripTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/think-gettext-' . uniqid();
    }

    protected function tearDown(): void
    {
        foreach (['messages.pot', 'ja_JP.po', 'compiled/ja_jp.php'] as $file) {
            @unlink($this->directory . '/' . $file);
        }
        @rmdir($this->directory . '/compiled');
        @rmdir($this->directory);
        Container::setInstance(null);
        Catalog::flush();
    }

    public function testRoundTrip(): void
    {
        $extractor = new Extractor(__DIR__ . '/fixtures');
        Extractor::save($extractor->extract(['src']), $this->directory . '/messages.pot');

        // 模拟译者用 Poedit 从 POT 新建 ja_JP.po 并翻译
        $translations = (new PoLoader())->loadFile($this->directory . '/messages.pot');
        $translations->getHeaders()->setLanguage('ja_JP')->set('Plural-Forms', 'nplurals=1; plural=0;');
        $japanese = [
            'Deleted %s'   => '%s を削除しました',
            'Save'         => '保存',
            'Free'         => '無料',
            'Open'         => '開く',
            'Fill in a form' => 'フォームに記入',
        ];
        foreach ($translations as $translation) {
            if ($translation->getOriginal() === '%d member') {
                $translation->translate('%d 人のメンバー');
            } elseif (isset($japanese[$translation->getOriginal()]) && $translation->getContext() !== 'state') {
                $translation->translate($japanese[$translation->getOriginal()]);
            }
        }
        (new PoGenerator())->generateFile($translations, $this->directory . '/ja_JP.po');

        $results = (new Compiler())->compileDirectory($this->directory, $this->directory . '/compiled');
        $this->assertSame(6, $results[0]['entries']);

        $container = new Container();
        $container->instance(Locale::class, new Locale('ja_JP', 'en_US', ['en_US', 'ja_JP'], $this->directory . '/compiled'));
        Container::setInstance($container);

        $this->assertSame('Report を削除しました', translate('Deleted %s', ['Report']));
        $this->assertSame('保存', translate('Save'));
        $this->assertSame('無料', translate('Free', [], 'plan'));
        $this->assertSame('開く', translate('Open', [], 'verb'));
        $this->assertSame('Open', translate('Open', [], 'state'));
        $this->assertSame('フォームに記入', translate('Fill in a form'));
        $this->assertSame('3 人のメンバー', translate_plural(3, '%d member', '%d members', [3]));
        $this->assertSame('Marked only', translate(msgid('Marked only')));
    }
}
