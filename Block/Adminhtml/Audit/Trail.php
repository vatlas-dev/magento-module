<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Block\Adminhtml\Audit;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Vatlas\VatLookup\Model\Adminhtml\UtcDateFormatter;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\ResourceModel\AuditLog;

/**
 * Audit trail page: one page of the answers recorded in Magento, newest first.
 */
class Trail extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Vatlas_VatLookup::audit/trail.phtml';

    /**
     * @var array{rows:array<int,array<string,mixed>>,more:bool}|null
     */
    private ?array $page = null;

    /**
     * Constructor.
     *
     * @param Context $context
     * @param AuditLog $auditLog
     * @param Config $config
     * @param UtcDateFormatter $dateFormatter
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly AuditLog $auditLog,
        private readonly Config $config,
        private readonly UtcDateFormatter $dateFormatter,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Whether Magento records the answers to its lookups.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->config->isAuditEnabled();
    }

    /**
     * Configuration page of the audit trail.
     *
     * @return string
     */
    public function getConfigUrl(): string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'vatlas']);
    }

    /**
     * VAT number typed in the filter.
     *
     * @return string
     */
    public function getVatNumberFilter(): string
    {
        return trim((string) $this->getRequest()->getParam('vat_number'));
    }

    /**
     * Rows of the current page.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getRows(): array
    {
        return $this->load()['rows'];
    }

    /**
     * Current page number, from 1.
     *
     * @return int
     */
    public function getPageNumber(): int
    {
        return max(1, (int) $this->getRequest()->getParam('p'));
    }

    /**
     * URL of the next, older page, or null on the last page.
     *
     * @return string|null
     */
    public function getOlderUrl(): ?string
    {
        return $this->load()['more'] ? $this->pageUrl($this->getPageNumber() + 1) : null;
    }

    /**
     * URL of the previous, newer page, or null on the first page.
     *
     * @return string|null
     */
    public function getNewerUrl(): ?string
    {
        return $this->getPageNumber() > 1 ? $this->pageUrl($this->getPageNumber() - 1) : null;
    }

    /**
     * Target of the filter form.
     *
     * @return string
     */
    public function getFilterUrl(): string
    {
        return $this->getUrl('*/*/index');
    }

    /**
     * CSV export URL with the current filter.
     *
     * @return string
     */
    public function getExportUrl(): string
    {
        return $this->getUrl('*/*/export', [
            '_query' => array_filter(['vat_number' => $this->getVatNumberFilter() ?: null]),
        ]);
    }

    /**
     * The audit trail in the vatlas console, for every number or for one.
     *
     * Null for a self-hosted API, whose console we do not know.
     *
     * @param string|null $vatNumber
     * @return string|null
     */
    public function getConsoleUrl(?string $vatNumber = null): ?string
    {
        $console = $this->config->getConsoleUrl();
        if ($console === null) {
            return null;
        }

        $query = $vatNumber !== null && $vatNumber !== '' ? '?q=' . rawurlencode($vatNumber) : '';

        return $console . '/audits' . $query;
    }

    /**
     * A UTC database date, in the admin's timezone and locale.
     *
     * @param mixed $date
     * @return string
     */
    public function formatAnsweredAt(mixed $date): string
    {
        return $this->dateFormatter->format($date);
    }

    /**
     * The error code of a row, or null when the company was found.
     *
     * @param array $row
     * @return string|null
     */
    public function getErrorCode(array $row): ?string
    {
        $outcome = $this->auditLog->outcome($row);

        return $outcome === AuditLog::OUTCOME_FOUND ? null : $outcome;
    }

    /**
     * Page URL, keeping the filter.
     *
     * @param int $page
     * @return string
     */
    private function pageUrl(int $page): string
    {
        return $this->getUrl('*/*/index', [
            '_query' => array_filter([
                'vat_number' => $this->getVatNumberFilter() ?: null,
                'p' => $page > 1 ? $page : null,
            ]),
        ]);
    }

    /**
     * Reads the current page once.
     *
     * @return array{rows:array<int,array<string,mixed>>,more:bool}
     */
    private function load(): array
    {
        if ($this->page === null) {
            $this->page = $this->auditLog->page($this->getVatNumberFilter() ?: null, $this->getPageNumber());
        }

        return $this->page;
    }
}
