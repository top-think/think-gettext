<?php

namespace think\gettext\tests;

use PHPUnit\Framework\TestCase;
use think\gettext\Plural;

class PluralTest extends TestCase
{
    public function testRussian(): void
    {
        $rule = Plural::compile('(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2)');

        $this->assertNotNull($rule);
        $expected = [0 => 2, 1 => 0, 2 => 1, 4 => 1, 5 => 2, 11 => 2, 12 => 2, 21 => 0, 22 => 1, 25 => 2, 111 => 2];
        foreach ($expected as $n => $form) {
            $this->assertSame($form, $rule($n), "n = {$n}");
        }
    }

    public function testSingleForm(): void
    {
        $rule = Plural::compile('0');

        $this->assertSame(0, $rule(1));
        $this->assertSame(0, $rule(5));
    }

    public function testEnglish(): void
    {
        $rule = Plural::compile('(n != 1)');

        $this->assertSame(1, $rule(0));
        $this->assertSame(0, $rule(1));
        $this->assertSame(1, $rule(2));
    }

    public function testDivisionByZeroIsZero(): void
    {
        $this->assertSame(0, Plural::compile('n / 0')(5));
        $this->assertSame(0, Plural::compile('n % 0')(5));
    }

    public function testInvalidExpressions(): void
    {
        $this->assertNull(Plural::compile("system('id')"));
        $this->assertNull(Plural::compile('n +'));
        $this->assertNull(Plural::compile('(n != 1'));
        $this->assertNull(Plural::compile('n != 1)'));
        $this->assertNull(Plural::compile('n ? 1'));
        $this->assertNull(Plural::compile(''));
    }

    public function testExpressionFromHeader(): void
    {
        $this->assertSame('(n != 1)', Plural::expression('nplurals=2; plural=(n != 1);'));
        $this->assertSame('0', Plural::expression('nplurals=1; plural=0;'));
        $this->assertNull(Plural::expression('nplurals=2;'));
        $this->assertNull(Plural::expression(null));
    }

    public function testDefault(): void
    {
        $rule = Plural::default();

        $this->assertSame(0, $rule(1));
        $this->assertSame(1, $rule(0));
        $this->assertSame(1, $rule(3));
    }
}
