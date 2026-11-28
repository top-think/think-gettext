<?php

namespace think\gettext\tests;

use PHPUnit\Framework\TestCase;
use think\gettext\Catalog;

class CatalogTest extends TestCase
{
    protected function tearDown(): void
    {
        Catalog::flush();
    }

    private function chinese(): Catalog
    {
        return new Catalog('zh_CN', [
            ''      => [
                'Save'              => '保存',
                'Move %1$s to %2$s' => '把 %2$s 移入 %1$s',
                '%d member'         => ['%d 位成员'],
                'Empty plural'      => [''],
            ],
            'verb'  => ['Open' => '打开'],
            'state' => ['Open' => '开启中'],
        ], '0');
    }

    public function testTranslate(): void
    {
        $catalog = $this->chinese();

        $this->assertSame('保存', $catalog->translate('Save'));
        $this->assertSame('把 B 移入 A', $catalog->translate('Move %1$s to %2$s', ['A', 'B']));
    }

    public function testFallsBackToMessage(): void
    {
        $catalog = $this->chinese();

        $this->assertSame('Cancel', $catalog->translate('Cancel'));
        $this->assertSame('Deleted Report', $catalog->translate('Deleted %s', ['Report']));
        $this->assertSame('Save', $catalog->translate('Save', [], 'button'));
    }

    public function testContexts(): void
    {
        $catalog = $this->chinese();

        $this->assertSame('打开', $catalog->translate('Open', [], 'verb'));
        $this->assertSame('开启中', $catalog->translate('Open', [], 'state'));
        $this->assertSame('Open', $catalog->translate('Open'));
    }

    public function testPlural(): void
    {
        $catalog = $this->chinese();

        $this->assertSame('1 位成员', $catalog->translatePlural(1, '%d member', '%d members', [1]));
        $this->assertSame('5 位成员', $catalog->translatePlural(5, '%d member', '%d members', [5]));
    }

    public function testPluralFallsBackToSource(): void
    {
        $catalog = $this->chinese();

        $this->assertSame('1 file', $catalog->translatePlural(1, '%d file', '%d files', [1]));
        $this->assertSame('2 files', $catalog->translatePlural(2, '%d file', '%d files', [2]));
        $this->assertSame('Empty plurals', $catalog->translatePlural(2, 'Empty plural', 'Empty plurals'));
    }

    public function testPluralFormBeyondTranslationsUsesLastOne(): void
    {
        $catalog = new Catalog('ru_RU', ['' => ['%d file' => ['%d файл', '%d файла']]], '(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2)');

        $this->assertSame('1 файл', $catalog->translatePlural(1, '%d file', '%d files', [1]));
        $this->assertSame('3 файла', $catalog->translatePlural(3, '%d file', '%d files', [3]));
        $this->assertSame('5 файла', $catalog->translatePlural(5, '%d file', '%d files', [5]));
    }

    public function testLoadMissingFileIsEmpty(): void
    {
        $catalog = Catalog::load(__DIR__ . '/fixtures/none', 'ja_JP');

        $this->assertSame('ja_JP', $catalog->language());
        $this->assertSame('Save', $catalog->translate('Save'));
    }

    public function testLoadIsCached(): void
    {
        $directory = __DIR__ . '/fixtures/compiled';

        $this->assertSame(Catalog::load($directory, 'zh_CN'), Catalog::load($directory, 'zh_CN'));
        $this->assertSame('保存', Catalog::load($directory, 'zh_CN')->translate('Save'));
    }
}
