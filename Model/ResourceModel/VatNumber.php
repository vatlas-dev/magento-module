<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model\ResourceModel;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Vatlas\VatLookup\Model\VatNumberStatus;

/**
 * Table of the VAT numbers the shop tracks, and the billing VAT numbers of orders.
 */
class VatNumber extends AbstractDb
{
    public const TABLE = 'vatlas_vat_number';

    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init(self::TABLE, 'entity_id');
    }

    /**
     * Adds a row, or leaves the existing row of the same number as it is.
     *
     * @param array<string,mixed> $row
     * @return void
     */
    public function insertIfNew(array $row): void
    {
        $this->getConnection()->insertOnDuplicate($this->getMainTable(), $row, ['vat_number']);
    }

    /**
     * Writes a row: an insert for a new number, an update of these columns otherwise.
     *
     * @param array<string,mixed> $row with vat_number
     * @param string[] $updated columns to write when the number is already there
     * @return void
     */
    public function upsert(array $row, array $updated): void
    {
        $this->getConnection()->insertOnDuplicate($this->getMainTable(), $row, $updated);
    }

    /**
     * Updates the row of a number, if there is one.
     *
     * @param string $vatNumber
     * @param array<string,mixed> $data
     * @return void
     */
    public function updateNumber(string $vatNumber, array $data): void
    {
        $this->getConnection()->update($this->getMainTable(), $data, ['vat_number = ?' => $vatNumber]);
    }

    /**
     * Records a failed check in one statement, so two failures at once both count.
     *
     * The status stays, except "pending", which becomes "error". The next check waits
     * $firstWait seconds, doubled for each earlier failure in a row, $maxWait at most.
     *
     * @param string $vatNumber
     * @param string $errorCode
     * @param string $now UTC, Y-m-d H:i:s
     * @param int $firstWait
     * @param int $maxWait
     * @param bool $insert false to update a tracked number only
     * @return void
     */
    public function recordFailure(
        string $vatNumber,
        string $errorCode,
        string $now,
        int $firstWait,
        int $maxWait,
        bool $insert
    ): void {
        $connection = $this->getConnection();
        // Assignments run in this order: next_check_at reads the failures before the increment.
        $changes = [
            'status' => new Expression(sprintf(
                'IF(status = %s, %s, status)',
                $connection->quote(VatNumberStatus::PENDING),
                $connection->quote(VatNumberStatus::ERROR)
            )),
            'last_error' => $errorCode,
            'last_checked_at' => $now,
            'next_check_at' => new Expression(sprintf(
                'DATE_ADD(%s, INTERVAL LEAST(%d * POW(2, LEAST(failures, 16)), %d) SECOND)',
                $connection->quote($now),
                $firstWait,
                $maxWait
            )),
            'failures' => new Expression('LEAST(failures + 1, 65535)'),
        ];

        if (!$insert) {
            $connection->update($this->getMainTable(), $changes, ['vat_number = ?' => $vatNumber]);

            return;
        }

        $row = [
            'vat_number' => $vatNumber,
            'status' => VatNumberStatus::ERROR,
            'last_error' => $errorCode,
            'failures' => 1,
            'last_checked_at' => $now,
            'next_check_at' => gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') + $firstWait),
            'created_at' => $now,
        ];
        $onDuplicate = [];
        foreach ($changes as $column => $value) {
            // A plain value comes from the inserted row: VALUES(column).
            $onDuplicate[$column] = $value instanceof Expression ? $value : $column;
        }
        $connection->insertOnDuplicate($this->getMainTable(), $row, $onDuplicate);
    }

    /**
     * Rows of these numbers, keyed by number.
     *
     * @param string[] $vatNumbers
     * @return array<string,array<string,mixed>>
     */
    public function getByNumbers(array $vatNumbers): array
    {
        if ($vatNumbers === []) {
            return [];
        }
        $connection = $this->getConnection();
        $select = $connection->select()->from($this->getMainTable())->where('vat_number IN (?)', $vatNumbers);
        $rows = [];
        foreach ($connection->fetchAll($select) as $row) {
            $rows[$row['vat_number']] = $row;
        }

        return $rows;
    }

    /**
     * Numbers of these rows.
     *
     * @param int[] $ids
     * @return string[]
     */
    public function getNumbersByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['vat_number'])
            ->where('entity_id IN (?)', $ids);

        return $connection->fetchCol($select);
    }

    /**
     * Numbers whose next check is due, oldest first.
     *
     * @param string $now UTC, Y-m-d H:i:s
     * @param int $limit
     * @return string[]
     */
    public function getDue(string $now, int $limit): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['vat_number'])
            ->where('next_check_at <= ?', $now)
            ->order('next_check_at ASC')
            ->limit($limit);

        return $connection->fetchCol($select);
    }

    /**
     * How many numbers are due for a check.
     *
     * @param string $now UTC, Y-m-d H:i:s
     * @return int
     */
    public function countDue(string $now): int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['COUNT(*)'])
            ->where('next_check_at <= ?', $now);

        return (int) $connection->fetchOne($select);
    }

    /**
     * Makes rows due at this time: these rows, or all of them.
     *
     * @param string $now UTC, Y-m-d H:i:s
     * @param int[]|null $ids
     * @param string|null $skipError leave out the rows whose last check failed with this code
     * @return int rows changed
     */
    public function markDue(string $now, ?array $ids = null, ?string $skipError = null): int
    {
        if ($ids === []) {
            return 0;
        }
        $connection = $this->getConnection();
        $where = $ids === null ? [] : ['entity_id IN (?)' => $ids];
        if ($skipError !== null) {
            $where[] = $connection->quoteInto('(last_error IS NULL OR last_error <> ?)', $skipError);
        }

        return $connection->update($this->getMainTable(), ['next_check_at' => $now], $where);
    }

    /**
     * Deletes these rows.
     *
     * @param int[] $ids
     * @return int rows deleted
     */
    public function deleteByIds(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        return $this->getConnection()->delete($this->getMainTable(), ['entity_id IN (?)' => $ids]);
    }

    /**
     * Country and VAT number of the billing address of these orders, keyed by order ID.
     *
     * @param int[] $orderIds
     * @return array<int,array{country_id:string,vat_id:string}>
     */
    public function getOrderBillingVatIds(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTable('sales_order_address'), ['parent_id', 'country_id', 'vat_id'])
            ->where('parent_id IN (?)', $orderIds)
            ->where('address_type = ?', 'billing')
            ->where("vat_id IS NOT NULL AND vat_id <> ''");

        $addresses = [];
        foreach ($connection->fetchAll($select) as $row) {
            $addresses[(int) $row['parent_id']] = [
                'country_id' => (string) $row['country_id'],
                'vat_id' => (string) $row['vat_id'],
            ];
        }

        return $addresses;
    }
}
