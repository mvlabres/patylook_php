<?php

declare(strict_types=1);

namespace Patylook\Tests;

use Patylook\Support\Pix;
use Patylook\Support\QrCode;

final class PixQrTest extends TestCase
{
    public function testCrcMatchesTheCcittFalseCheckValue(): void
    {
        $this->assertSame('29B1', Pix::crc16('123456789'));
    }

    public function testPayloadIsAStaticBrCodeForTheKey(): void
    {
        $payload = Pix::payload('  +5542999150071 ', 'Patrícia Labres de Oliveira');
        $this->assertTrue($payload !== null);
        $this->assertSame(
            '00020101021126360014BR.GOV.BCB.PIX0114+5542999150071520400005303986' . '5802BR5925PATRICIA LABRES DE OLIVEI6006BRASIL62070503***6304',
            substr((string) $payload, 0, -4),
            'campos na ordem do BR Code, sem valor, nome sem acento e com 25 caracteres',
        );
        $this->assertSame(Pix::crc16(substr((string) $payload, 0, -4)), substr((string) $payload, -4), 'CRC cobre tudo antes dele');

        $this->assertContains('0136123e4567-e89b-12d3-a456-426655440000', (string) Pix::payload('123e4567-e89b-12d3-a456-426655440000', 'Loja'), 'chave aleatória');
        $this->assertContains('5904LOJA', (string) Pix::payload('a@b.co', 'Loja'));
        $this->assertContains('5904LOJA', (string) Pix::payload('a@b.co', '***'), 'nome sem nada aproveitável usa o padrão');
    }

    public function testNoPayloadWithoutAUsableKey(): void
    {
        $this->assertSame(null, Pix::payload('', 'Loja'));
        $this->assertSame(null, Pix::payload('   ', 'Loja'));
        $this->assertSame(null, Pix::payload(str_repeat('a', 78), 'Loja'), 'o campo da chave não passa de 77 caracteres');
        $this->assertTrue(Pix::payload(str_repeat('a', 77), 'Loja') !== null);
    }

    public function testQrCodeGrowsWithTheTextAndHasTheFixedPatterns(): void
    {
        // Capacity in bytes at level M: version 1 holds 14, version 2 holds 26, version 3 holds 42.
        $this->assertSame(21, QrCode::encode(str_repeat('a', 14))->size(), 'versão 1');
        $this->assertSame(25, QrCode::encode(str_repeat('a', 15))->size(), 'versão 2');
        $this->assertSame(25, QrCode::encode(str_repeat('a', 26))->size());
        $this->assertSame(29, QrCode::encode(str_repeat('a', 27))->size(), 'versão 3');
        $this->assertSame(41, QrCode::encode(str_repeat('a', 106))->size(), 'versão 6');
        $this->assertSame(45, QrCode::encode(str_repeat('a', 107))->size(), 'versão 7');

        $qr = QrCode::encode('https://exemplo.com.br/pedido');
        $last = $qr->size() - 1;
        foreach ([[0, 0], [$last, 0], [0, $last]] as [$cx, $cy]) {
            $dx = $cx === 0 ? 0 : -6;
            $dy = $cy === 0 ? 0 : -6;
            $this->assertTrue($qr->isDark($cx + $dx, $cy + $dy), 'canto do localizador');
            $this->assertFalse($qr->isDark($cx + $dx + 1, $cy + $dy + 1), 'anel claro do localizador');
            $this->assertTrue($qr->isDark($cx + $dx + 3, $cy + $dy + 3), 'centro do localizador');
        }
        $this->assertTrue($qr->isDark(8, $qr->size() - 8), 'módulo escuro fixo');
        $this->assertFalse($qr->isDark(-1, 0) || $qr->isDark(0, $qr->size()), 'fora do código é claro');
        $this->assertSame(QrCode::encode('mesmo texto')->size(), QrCode::encode('mesmo texto')->size());
    }
}
