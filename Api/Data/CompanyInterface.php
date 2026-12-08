<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Api\Data;

/**
 * A company found by vatlas for a VAT number.
 *
 * Any field a registry did not give is null. For example, a German number answered
 * only by VIES has an empty name and no address.
 */
interface CompanyInterface
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_NOT_REGISTERED = 'not_registered';
    public const STATUS_UNKNOWN = 'unknown';

    /**
     * Full VAT number with its prefix, normalised by vatlas, e.g. FR40303265045.
     *
     * @return string
     */
    public function getVatNumber(): string;

    /**
     * Prefix of the VAT number. Greece is EL, not GR.
     *
     * @return string
     */
    public function getCountryCode(): string;

    /**
     * Registered name.
     *
     * @return string|null
     */
    public function getName(): ?string;

    /**
     * Legal form, as the register writes it.
     *
     * @return string|null
     */
    public function getLegalForm(): ?string;

    /**
     * One of the STATUS_* constants.
     *
     * @return string
     */
    public function getStatus(): string;

    /**
     * Whether the VAT number is active.
     *
     * @return bool
     */
    public function isActive(): bool;

    /**
     * First address line.
     *
     * @return string|null
     */
    public function getAddressLine1(): ?string;

    /**
     * Second address line.
     *
     * @return string|null
     */
    public function getAddressLine2(): ?string;

    /**
     * Postal code.
     *
     * @return string|null
     */
    public function getPostalCode(): ?string;

    /**
     * City.
     *
     * @return string|null
     */
    public function getCity(): ?string;

    /**
     * Country of the address. It can differ from the VAT number's country.
     *
     * @return string|null
     */
    public function getAddressCountry(): ?string;

    /**
     * The address lines that are not empty, as a list.
     *
     * @return string[]
     */
    public function getStreet(): array;

    /**
     * The address on one line, empty parts left out.
     *
     * @return string
     */
    public function getFormattedAddress(): string;

    /**
     * The registry that answered: VIES, SIRENE, HMRC...
     *
     * @return string|null
     */
    public function getSource(): ?string;

    /**
     * Date of the registry data, Y-m-d.
     *
     * @return string|null
     */
    public function getSourceDate(): ?string;

    /**
     * Type of the proof, e.g. vies_consultation_number, or null when there is none.
     *
     * @return string|null
     */
    public function getProofType(): ?string;

    /**
     * The proof itself, e.g. the VIES consultation number.
     *
     * @return string|null
     */
    public function getProofValue(): ?string;

    /**
     * When vatlas gave this answer, UTC, Y-m-d H:i:s. A cached answer keeps its first date.
     *
     * @return string|null
     */
    public function getCheckedAt(): ?string;

    /**
     * Same fields as the getters, with snake_case keys.
     *
     * @return array<string,string|null>
     */
    public function toArray(): array;
}
