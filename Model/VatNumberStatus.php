<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

use Magento\Framework\Data\OptionSourceInterface;
use Vatlas\VatLookup\Api\Data\CompanyInterface;

/**
 * Status of a tracked VAT number, as stored in vatlas_vat_number.
 */
class VatNumberStatus implements OptionSourceInterface
{
    /** Never checked yet. */
    public const PENDING = 'pending';
    /** Registered and active. */
    public const VALID = 'valid';
    /** Malformed, not registered, or no longer active. */
    public const INVALID = 'invalid';
    /** A register knows the company but not whether its VAT number is active. */
    public const UNKNOWN = 'unknown';
    /** Never checked successfully: every attempt so far failed. */
    public const ERROR = 'error';

    /**
     * The status a lookup answer gives a number.
     *
     * @param CompanyInterface $company
     * @return string
     */
    public function fromCompany(CompanyInterface $company): string
    {
        return match ($company->getStatus()) {
            CompanyInterface::STATUS_ACTIVE => self::VALID,
            CompanyInterface::STATUS_UNKNOWN => self::UNKNOWN,
            default => self::INVALID,
        };
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::VALID, 'label' => __('Valid')],
            ['value' => self::INVALID, 'label' => __('Invalid')],
            ['value' => self::UNKNOWN, 'label' => __('Unconfirmed')],
            ['value' => self::PENDING, 'label' => __('Not checked yet')],
            ['value' => self::ERROR, 'label' => __('Check failed')],
        ];
    }

    /**
     * Admin label of a status.
     *
     * @param string $status
     * @return string
     */
    public function getLabel(string $status): string
    {
        foreach ($this->toOptionArray() as $option) {
            if ($option['value'] === $status) {
                return (string) $option['label'];
            }
        }

        return $status;
    }
}
