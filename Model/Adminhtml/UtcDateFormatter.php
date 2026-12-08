<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model\Adminhtml;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

/**
 * Shows the UTC dates of the module's tables in the admin user's timezone and locale.
 */
class UtcDateFormatter
{
    /**
     * Constructor.
     *
     * @param TimezoneInterface $timezone
     */
    public function __construct(private readonly TimezoneInterface $timezone)
    {
    }

    /**
     * A UTC database date, or '' for none. A value that is not a date comes back as it is.
     *
     * @param mixed $date
     * @param int $timeFormat an IntlDateFormatter constant
     * @return string
     */
    public function format(mixed $date, int $timeFormat = \IntlDateFormatter::MEDIUM): string
    {
        if (!is_string($date) || $date === '') {
            return '';
        }

        try {
            $utc = new \DateTime($date, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return $date;
        }

        return $this->timezone->formatDateTime($utc, \IntlDateFormatter::MEDIUM, $timeFormat);
    }
}
