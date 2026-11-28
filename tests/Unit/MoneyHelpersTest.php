<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class MoneyHelpersTest extends TestCase
{
    public function test_formata_valores_em_reais(): void
    {
        $this->assertSame('R$ 1.234,50', brl(1234.5));
        $this->assertSame('R$ 0,00', brl(0));
        $this->assertSame('—', brl(null));
    }

    public function test_interpreta_valores_digitados(): void
    {
        $this->assertSame(1234.5, parse_brl('R$ 1.234,50'));
        $this->assertSame(1500.0, parse_brl('1500'));
        $this->assertSame(19.9, parse_brl('19,90'));
        $this->assertSame(19.9, parse_brl('19.90'));
        $this->assertNull(parse_brl(''));
        $this->assertNull(parse_brl('abc'));
    }
}
