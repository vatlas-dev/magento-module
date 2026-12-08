<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

/**
 * Builds the number sent to vatlas from what a customer typed.
 *
 * vatlas cleans spaces, dots and dashes itself, but needs the country prefix.
 * Customers often leave it out when the form already has a country field. A number
 * that already has one keeps it, even if the form says another country.
 */
class VatNumber
{
    /**
     * Longest number the registry and the audit trail store, prefix included.
     */
    public const MAX_LENGTH = 32;

    /**
     * Shortest number worth tracking, prefix included.
     */
    private const MIN_LENGTH = 4;

    /**
     * Prefixes that differ from the ISO country code of the address.
     */
    private const PREFIXES = [
        'GR' => 'EL',
    ];

    /**
     * UK numbers of government departments (GD001) and health authorities (HA500). They start
     * with two letters that are not a country prefix.
     */
    private const UK_LETTER_NUMBERS = '/^(GD|HA)\d{3}$/';

    /**
     * Adds the country prefix when the customer left it out.
     *
     * @param string $countryCode
     * @param string $vatNumber
     * @return string
     */
    public function withPrefix(string $countryCode, string $vatNumber): string
    {
        $number = $this->normalise($vatNumber);
        $country = strtoupper(trim($countryCode));
        if ($number === '') {
            return $number;
        }

        // Apart from the UK numbers above, two leading letters are a prefix already, maybe of
        // another country than the form's.
        $ukLetters = in_array($country, ['GB', 'XI'], true) && preg_match(self::UK_LETTER_NUMBERS, $number) === 1;
        if ($country === '' || (!$ukLetters && preg_match('/^[A-Z]{2}/', $number) === 1)) {
            return $this->fixPrefix($number);
        }

        return (self::PREFIXES[$country] ?? $country) . $number;
    }

    /**
     * Upper case, letters and digits only: the form vatlas, the registry and the cache use.
     *
     * A Greek number typed with GR, the ISO code, gets EL, its VAT prefix.
     *
     * @param string $vatNumber
     * @return string
     */
    public function normalise(string $vatNumber): string
    {
        return $this->fixPrefix(strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $vatNumber)));
    }

    /**
     * Whether a normalised number fits the registry: long enough to be a number, short enough for its column.
     *
     * @param string $normalised
     * @return bool
     */
    public function isStorable(string $normalised): bool
    {
        $length = strlen($normalised);

        return $length >= self::MIN_LENGTH && $length <= self::MAX_LENGTH;
    }

    /**
     * Replaces an ISO country code used as prefix by the VAT prefix.
     *
     * @param string $number
     * @return string
     */
    private function fixPrefix(string $number): string
    {
        $prefix = substr($number, 0, 2);

        return isset(self::PREFIXES[$prefix]) ? self::PREFIXES[$prefix] . substr($number, 2) : $number;
    }
}
