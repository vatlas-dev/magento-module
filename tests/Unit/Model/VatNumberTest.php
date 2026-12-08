<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vatlas\VatLookup\Model\VatNumber;

class VatNumberTest extends TestCase
{
    /**
     * Country, input and expected number.
     *
     * @return array<string,array{string,string,string}>
     */
    public static function numbers(): array
    {
        return [
            'adds the prefix' => ['FR', '40303265045', 'FR40303265045'],
            'keeps the prefix' => ['FR', 'FR40303265045', 'FR40303265045'],
            'strips spaces and dots' => ['FR', 'fr 40.303-265 045', 'FR40303265045'],
            'greece gets EL' => ['GR', '094014201', 'EL094014201'],
            'greece already EL' => ['GR', 'EL094014201', 'EL094014201'],
            'greece typed with GR' => ['GR', 'GR094014201', 'EL094014201'],
            'greece typed with GR, no country' => ['', 'gr 094014201', 'EL094014201'],
            'austria letter after prefix' => ['AT', 'U13585627', 'ATU13585627'],
            'swiss UID' => ['CH', 'CHE-116.281.710 MWST', 'CHE116281710MWST'],
            'no country' => ['', 'DE811569869', 'DE811569869'],
            'prefix of another country wins' => ['US', 'FR40303265045', 'FR40303265045'],
            'spanish NIF starts with one letter' => ['ES', 'B12345678', 'ESB12345678'],
            'UK government department' => ['GB', 'GD001', 'GBGD001'],
            'UK health authority' => ['GB', 'HA500', 'GBHA500'],
            'UK health authority with prefix' => ['GB', 'GBHA500', 'GBHA500'],
            'empty number' => ['FR', ' ', ''],
        ];
    }

    /**
     * With prefix.
     *
     * @param string $country
     * @param string $number
     * @param string $expected
     * @return void
     */
    #[DataProvider('numbers')]
    public function testWithPrefix(string $country, string $number, string $expected): void
    {
        self::assertSame($expected, (new VatNumber())->withPrefix($country, $number));
    }

    /**
     * Numbers too short or too long for the registry are not stored.
     *
     * @return void
     */
    public function testIsStorable(): void
    {
        $vatNumber = new VatNumber();

        self::assertFalse($vatNumber->isStorable('FR1'));
        self::assertTrue($vatNumber->isStorable('FR40303265045'));
        self::assertTrue($vatNumber->isStorable(str_repeat('9', VatNumber::MAX_LENGTH)));
        self::assertFalse($vatNumber->isStorable(str_repeat('9', VatNumber::MAX_LENGTH + 1)));
    }
}
