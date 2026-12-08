<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Ui\Component\Listing\Column;

use Magento\Framework\Escaper;
use Vatlas\VatLookup\Model\VatNumberStatus;

/**
 * Colored status label, with the classes Magento's own grids use for severities.
 */
class StatusBadge
{
    private const CLASSES = [
        VatNumberStatus::VALID => 'grid-severity-notice',
        VatNumberStatus::INVALID => 'grid-severity-critical',
        VatNumberStatus::UNKNOWN => 'grid-severity-minor',
        VatNumberStatus::ERROR => 'grid-severity-major',
        VatNumberStatus::PENDING => 'grid-severity-minor',
    ];

    /**
     * Constructor.
     *
     * @param VatNumberStatus $statuses
     * @param Escaper $escaper
     */
    public function __construct(
        private readonly VatNumberStatus $statuses,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * Status badge HTML.
     *
     * @param string $status
     * @param string $prefix
     * @return string
     */
    public function render(string $status, string $prefix = ''): string
    {
        $text = trim($prefix . ' ' . $this->statuses->getLabel($status));

        return sprintf(
            '<span class="%s"><span>%s</span></span>',
            self::CLASSES[$status] ?? 'grid-severity-minor',
            $this->escaper->escapeHtml($text)
        );
    }
}
