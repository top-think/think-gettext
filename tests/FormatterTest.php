<?php

namespace think\gettext\tests;

use PHPUnit\Framework\TestCase;
use think\gettext\Formatter;

class FormatterTest extends TestCase
{
    public function testPlaceholdersInOrder(): void
    {
        $this->assertSame('Deleted Report, 3 left', Formatter::format('Deleted %s, %d left', ['Report', 3]));
    }

    public function testReordering(): void
    {
        $this->assertSame('把 B 移入 A', Formatter::format('把 %2$s 移入 %1$s', ['A', 'B']));
    }

    public function testMissingArgumentsStayAsTheyAre(): void
    {
        $this->assertSame('把 %2$s 移入 A', Formatter::format('把 %2$s 移入 %1$s', ['A']));
        $this->assertSame('A and %s', Formatter::format('%s and %s', ['A']));
    }

    public function testNoArgumentsLeavesTextUntouched(): void
    {
        $this->assertSame('100%% done %s', Formatter::format('100%% done %s'));
    }

    public function testPercentSigns(): void
    {
        $this->assertSame('50% of quota, 100%', Formatter::format('50% of quota, %d%%', [100]));
    }

    public function testNumbers(): void
    {
        $this->assertSame('3', Formatter::format('%d', ['3.7']));
        $this->assertSame('2.50', Formatter::format('%.2f', [2.5]));
        $this->assertSame('1.000000', Formatter::format('%f', [1]));
        $this->assertSame('7', Formatter::format('%i', [7]));
    }

    public function testWidthAndFlags(): void
    {
        $this->assertSame('   ab', Formatter::format('%5s', ['ab']));
        $this->assertSame('ab   |', Formatter::format('%-5s|', ['ab']));
        $this->assertSame('007', Formatter::format('%03d', [7]));
        $this->assertSame('-07', Formatter::format('%03d', [-7]));
        $this->assertSame('   ab', Formatter::format('%05s', ['ab']));
        $this->assertSame('中文', Formatter::format('%.2s', ['中文字符']));
    }
}
