<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Controller\Adminhtml\Audit;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Throwable;
use Vatlas\VatLookup\Model\ResourceModel\AuditLog;

/**
 * Downloads the audit trail as CSV, with the filter shown on the page.
 */
class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Vatlas_VatLookup::audit';

    private const COLUMNS = [
        'Date (UTC)', 'VAT number', 'Result', 'HTTP status', 'Company', 'Register', 'Data date',
        'VIES consultation number', 'Store ID', 'Response',
    ];

    /**
     * Constructor.
     *
     * @param Context $context
     * @param AuditLog $auditLog
     * @param Filesystem $filesystem
     * @param FileFactory $fileFactory
     * @param DateTime $dateTime
     */
    public function __construct(
        Context $context,
        private readonly AuditLog $auditLog,
        private readonly Filesystem $filesystem,
        private readonly FileFactory $fileFactory,
        private readonly DateTime $dateTime
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute(): ResponseInterface|Redirect
    {
        $vatNumber = trim((string) $this->getRequest()->getParam('vat_number')) ?: null;

        try {
            $path = $this->toCsv($this->auditLog->all($vatNumber));
        } catch (FileSystemException $e) {
            $this->messageManager->addErrorMessage(__('Could not write the export: %1', $e->getMessage()));

            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }

        return $this->fileFactory->create(
            sprintf('vatlas-audit-%s.csv', $this->dateTime->gmtDate('Y-m-d')),
            ['type' => 'filename', 'value' => $path, 'rm' => true],
            DirectoryList::VAR_DIR,
            'text/csv'
        );
    }

    /**
     * Writes the rows to a CSV file under var/. A failure leaves no file behind.
     *
     * @param iterable $rows
     * @return string
     * @throws FileSystemException
     */
    private function toCsv(iterable $rows): string
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $path = 'export/vatlas-audit-' . bin2hex(random_bytes(8)) . '.csv';
        $directory->create('export');
        $stream = $directory->openFile($path, 'w+');
        try {
            $stream->writeCsv(self::COLUMNS);
            foreach ($rows as $row) {
                $stream->writeCsv(array_map([$this, 'cell'], [
                    $row['created_at'],
                    $row['vat_number'],
                    $this->auditLog->outcome($row),
                    $row['http_status'],
                    $row['company_name'] ?? '',
                    $row['registry'] ?? '',
                    $row['registry_date'] ?? '',
                    $row['proof'] ?? '',
                    $row['store_id'] ?? '',
                    $row['response'],
                ]));
            }
        } catch (Throwable $e) {
            $stream->close();
            $directory->delete($path);
            throw $e;
        }
        $stream->close();

        return $path;
    }

    /**
     * A value as a CSV cell. Company names come from public registers: one starting with
     * =, +, - or @ would run as a formula in a spreadsheet, so it gets a leading quote.
     *
     * @param mixed $value
     * @return string
     */
    private function cell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
    }
}
