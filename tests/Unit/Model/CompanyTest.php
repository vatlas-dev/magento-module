<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Vatlas\VatLookup\Api\Data\CompanyInterface;
use Vatlas\VatLookup\Model\Company;

class CompanyTest extends TestCase
{
    /**
     * Reads a lookup answer.
     *
     * @return void
     */
    public function testReadsALookupAnswer(): void
    {
        $company = new Company(
            [
                'vatNumber' => 'FR40303265045',
                'countryCode' => 'FR',
                'name' => 'SA SODIMAS',
                'legalForm' => null,
                'status' => 'active',
                'address' => [
                    'line1' => '11 RUE AMPERE',
                    'line2' => null,
                    'postalCode' => '26600',
                    'city' => 'PONT DE L ISERE',
                    'country' => 'FR',
                ],
            ],
            [
                'source' => 'VIES',
                'sourceDate' => '2026-12-01',
                'proof' => ['type' => 'vies_consultation_number', 'value' => 'WAPIAAAAZ'],
            ]
        );

        self::assertTrue($company->isActive());
        self::assertSame('SA SODIMAS', $company->getName());
        self::assertNull($company->getLegalForm());
        self::assertSame('11 RUE AMPERE, 26600 PONT DE L ISERE, FR', $company->getFormattedAddress());
        self::assertSame('VIES', $company->getSource());
        self::assertSame('WAPIAAAAZ', $company->getProofValue());
        self::assertSame('vies_consultation_number', $company->getProofType());
        self::assertSame('FR40303265045', $company->toArray()['vat_number']);
    }

    /**
     * A German number answered only by VIES has no name nor address.
     *
     * @return void
     */
    public function testGermanVatAnsweredOnlyByViesHasNoNameNorAddress(): void
    {
        $company = new Company(['vatNumber' => 'DE811569869', 'name' => '', 'status' => 'active', 'address' => [
            'line1' => null, 'line2' => null, 'postalCode' => null, 'city' => null, 'country' => null,
        ]]);

        self::assertNull($company->getName());
        self::assertSame('', $company->getFormattedAddress());
        self::assertNull($company->getProofValue());
    }

    /**
     * Missing status is unknown.
     *
     * @return void
     */
    public function testMissingStatusIsUnknown(): void
    {
        $company = new Company(['vatNumber' => 'DE811569869']);

        self::assertSame(CompanyInterface::STATUS_UNKNOWN, $company->getStatus());
        self::assertFalse($company->isActive());
    }
}
