<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

use Vatlas\VatLookup\Api\Data\CompanyInterface;

/**
 * Read-only company built from the `data` and `meta` objects of a lookup answer.
 */
class Company implements CompanyInterface
{
    /**
     * Constructor.
     *
     * @param array $data
     * @param array $meta
     * @param string|null $checkedAt
     */
    public function __construct(
        private readonly array $data,
        private readonly array $meta = [],
        private readonly ?string $checkedAt = null
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getVatNumber(): string
    {
        return (string) ($this->data['vatNumber'] ?? '');
    }

    /**
     * @inheritdoc
     */
    public function getCountryCode(): string
    {
        return (string) ($this->data['countryCode'] ?? '');
    }

    /**
     * @inheritdoc
     */
    public function getName(): ?string
    {
        return $this->string($this->data['name'] ?? null);
    }

    /**
     * @inheritdoc
     */
    public function getLegalForm(): ?string
    {
        return $this->string($this->data['legalForm'] ?? null);
    }

    /**
     * @inheritdoc
     */
    public function getStatus(): string
    {
        return $this->string($this->data['status'] ?? null) ?? self::STATUS_UNKNOWN;
    }

    /**
     * @inheritdoc
     */
    public function isActive(): bool
    {
        return $this->getStatus() === self::STATUS_ACTIVE;
    }

    /**
     * @inheritdoc
     */
    public function getAddressLine1(): ?string
    {
        return $this->address('line1');
    }

    /**
     * @inheritdoc
     */
    public function getAddressLine2(): ?string
    {
        return $this->address('line2');
    }

    /**
     * @inheritdoc
     */
    public function getPostalCode(): ?string
    {
        return $this->address('postalCode');
    }

    /**
     * @inheritdoc
     */
    public function getCity(): ?string
    {
        return $this->address('city');
    }

    /**
     * @inheritdoc
     */
    public function getAddressCountry(): ?string
    {
        return $this->address('country');
    }

    /**
     * @inheritdoc
     */
    public function getStreet(): array
    {
        $lines = [$this->getAddressLine1(), $this->getAddressLine2()];

        return array_values(array_filter($lines, static fn (?string $line): bool => $line !== null));
    }

    /**
     * @inheritdoc
     */
    public function getFormattedAddress(): string
    {
        $city = trim(($this->getPostalCode() ?? '') . ' ' . ($this->getCity() ?? ''));
        $parts = [...$this->getStreet(), $city, $this->getAddressCountry()];

        return implode(', ', array_filter($parts, static fn (?string $part): bool => $part !== null && $part !== ''));
    }

    /**
     * @inheritdoc
     */
    public function getSource(): ?string
    {
        return $this->string($this->meta['source'] ?? null);
    }

    /**
     * @inheritdoc
     */
    public function getSourceDate(): ?string
    {
        return $this->string($this->meta['sourceDate'] ?? null);
    }

    /**
     * @inheritdoc
     */
    public function getProofType(): ?string
    {
        return $this->string($this->meta['proof']['type'] ?? null);
    }

    /**
     * @inheritdoc
     */
    public function getProofValue(): ?string
    {
        return $this->string($this->meta['proof']['value'] ?? null);
    }

    /**
     * @inheritdoc
     */
    public function getCheckedAt(): ?string
    {
        return $this->checkedAt;
    }

    /**
     * @inheritdoc
     */
    public function toArray(): array
    {
        return [
            'vat_number' => $this->getVatNumber(),
            'country_code' => $this->getCountryCode(),
            'name' => $this->getName(),
            'legal_form' => $this->getLegalForm(),
            'status' => $this->getStatus(),
            'address_line1' => $this->getAddressLine1(),
            'address_line2' => $this->getAddressLine2(),
            'postal_code' => $this->getPostalCode(),
            'city' => $this->getCity(),
            'address_country' => $this->getAddressCountry(),
            'source' => $this->getSource(),
            'source_date' => $this->getSourceDate(),
            'proof_type' => $this->getProofType(),
            'proof_value' => $this->getProofValue(),
            'checked_at' => $this->getCheckedAt(),
        ];
    }

    /**
     * Address field of the answer.
     *
     * @param string $key
     * @return string|null
     */
    private function address(string $key): ?string
    {
        $address = $this->data['address'] ?? null;

        return is_array($address) ? $this->string($address[$key] ?? null) : null;
    }

    /**
     * String field of the answer, or null.
     *
     * @param mixed $value
     * @return string|null
     */
    private function string(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
