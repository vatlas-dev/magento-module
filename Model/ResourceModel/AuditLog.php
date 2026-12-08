<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model\ResourceModel;

use Magento\Framework\DB\Select;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Vatlas\VatLookup\Model\VatNumber;

/**
 * The audit trail kept in Magento: one row per answer vatlas gave to a lookup made by this shop.
 *
 * The response column holds the body exactly as vatlas sent it. The other columns are read
 * from it, to filter, sort and purge on.
 */
class AuditLog extends AbstractDb
{
    public const TABLE = 'vatlas_audit_log';

    public const PAGE_SIZE = 50;

    /**
     * Result of a row that has no error code.
     */
    public const OUTCOME_FOUND = 'FOUND';

    /**
     * Rows read or deleted at once by the export and the purge.
     */
    private const BATCH_SIZE = 500;

    /**
     * Constructor.
     *
     * @param Context $context
     * @param VatNumber $vatNumber
     * @param string|null $connectionName
     */
    public function __construct(
        Context $context,
        private readonly VatNumber $vatNumber,
        ?string $connectionName = null
    ) {
        parent::__construct($context, $connectionName);
    }

    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init(self::TABLE, 'entity_id');
    }

    /**
     * "FOUND", or the error code of a row.
     *
     * @param array<string,mixed> $row
     * @return string
     */
    public function outcome(array $row): string
    {
        $code = $row['error_code'] ?? null;

        return is_string($code) && $code !== '' ? $code : self::OUTCOME_FOUND;
    }

    /**
     * Saves one answer.
     *
     * @param array<string,mixed> $row column => value
     * @return void
     */
    public function add(array $row): void
    {
        $this->getConnection()->insert($this->getMainTable(), $row);
    }

    /**
     * One page of rows, newest first. Page numbers start at 1.
     *
     * @param string|null $vatNumber
     * @param int $page
     * @param int $limit
     * @return array{rows:array<int,array<string,mixed>>,more:bool}
     */
    public function page(?string $vatNumber, int $page = 1, int $limit = self::PAGE_SIZE): array
    {
        $page = max(1, $page);
        $rows = $this->getConnection()->fetchAll(
            $this->select($vatNumber)->limit($limit + 1, ($page - 1) * $limit)
        );

        return ['rows' => array_slice($rows, 0, $limit), 'more' => count($rows) > $limit];
    }

    /**
     * Every row, newest first, read in batches.
     *
     * Each batch starts below the last ID read, so answers recorded during the export do not shift it.
     *
     * @param string|null $vatNumber
     * @return iterable<array<string,mixed>>
     */
    public function all(?string $vatNumber): iterable
    {
        $lastId = null;
        do {
            $select = $this->select($vatNumber)->limit(self::BATCH_SIZE);
            if ($lastId !== null) {
                $select->where('entity_id < ?', $lastId);
            }
            $rows = $this->getConnection()->fetchAll($select);
            yield from $rows;
            $lastId = $rows === [] ? null : (int) end($rows)['entity_id'];
        } while (count($rows) === self::BATCH_SIZE);
    }

    /**
     * Deletes the answers recorded before this date, a batch at a time.
     *
     * @param string $before UTC, Y-m-d H:i:s
     * @return int rows deleted
     */
    public function purgeBefore(string $before): int
    {
        $connection = $this->getConnection();
        $deleted = 0;
        do {
            $ids = $connection->fetchCol(
                $connection->select()
                    ->from($this->getMainTable(), ['entity_id'])
                    ->where('created_at < ?', $before)
                    ->limit(self::BATCH_SIZE)
            );
            if ($ids !== []) {
                $deleted += $connection->delete($this->getMainTable(), ['entity_id IN (?)' => $ids]);
            }
        } while (count($ids) === self::BATCH_SIZE);

        return $deleted;
    }

    /**
     * Row query, newest first, optionally for one number.
     *
     * Rows are recorded in the order answers come, so the ID orders them by date.
     *
     * @param string|null $vatNumber
     * @return Select
     */
    private function select(?string $vatNumber): Select
    {
        $select = $this->getConnection()->select()
            ->from($this->getMainTable())
            ->order('entity_id DESC');

        $number = $this->vatNumber->normalise((string) $vatNumber);
        if ($number !== '') {
            // Numbers are stored with their country prefix. One typed without it matches any prefix.
            if (preg_match('/^[A-Z]{2}/', $number) === 1) {
                $select->where('vat_number = ?', $number);
            } else {
                $select->where('vat_number LIKE ?', '__' . $number);
            }
        }

        return $select;
    }
}
