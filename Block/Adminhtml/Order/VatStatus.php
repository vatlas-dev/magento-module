<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Block\Adminhtml\Order;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order\Address;
use Vatlas\VatLookup\Model\Adminhtml\UtcDateFormatter;
use Vatlas\VatLookup\Model\OrderVatNumbers;
use Vatlas\VatLookup\Model\VatNumberStatus;
use Vatlas\VatLookup\Ui\Component\Listing\Column\StatusBadge;

/**
 * "VAT Number" box on the admin order view.
 */
class VatStatus extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Vatlas_VatLookup::order/vat-status.phtml';

    /**
     * The order's VAT number and its registry row, empty when the order has none, null until read.
     *
     * @var array|null
     */
    private ?array $entry = null;

    /**
     * The order being viewed, null when there is none.
     *
     * @var OrderInterface|null
     */
    private ?OrderInterface $order = null;

    /**
     * Whether the order was read.
     *
     * @var bool
     */
    private bool $orderRead = false;

    /**
     * Constructor.
     *
     * @param Context $context
     * @param OrderRepositoryInterface $orderRepository
     * @param OrderVatNumbers $orderVatNumbers
     * @param StatusBadge $badge
     * @param UtcDateFormatter $dateFormatter
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderVatNumbers $orderVatNumbers,
        private readonly StatusBadge $badge,
        private readonly UtcDateFormatter $dateFormatter,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Order being viewed, from the order_id parameter of the order page.
     *
     * @return OrderInterface|null
     */
    public function getOrder(): ?OrderInterface
    {
        if (!$this->orderRead) {
            $this->orderRead = true;
            $orderId = (int) $this->getRequest()->getParam('order_id');
            try {
                $this->order = $orderId > 0 ? $this->orderRepository->get($orderId) : null;
            } catch (NoSuchEntityException) {
                $this->order = null;
            }
        }

        return $this->order;
    }

    /**
     * Billing VAT number of the order.
     *
     * @return string|null
     */
    public function getVatNumber(): ?string
    {
        return $this->entry()['vat_number'] ?? null;
    }

    /**
     * Registry row of the number, if tracked.
     *
     * @return array<string,mixed>|null
     */
    public function getRecord(): ?array
    {
        return $this->entry()['row'] ?? null;
    }

    /**
     * Status badge.
     *
     * @return string
     */
    public function getStatusHtml(): string
    {
        return $this->badge->render((string) ($this->getRecord()['status'] ?? VatNumberStatus::PENDING));
    }

    /**
     * What Magento itself recorded when the order was placed ("Validate on Each Transaction").
     *
     * @return Address|null
     */
    public function getCheckAtOrderTime(): ?Address
    {
        $address = $this->getOrder()?->getBillingAddress();

        return $address instanceof Address && $address->getVatRequestDate() ? $address : null;
    }

    /**
     * A UTC database date in the admin timezone.
     *
     * @param string|null $date
     * @return string
     */
    public function formatUtc(?string $date): string
    {
        return $this->dateFormatter->format($date, \IntlDateFormatter::SHORT);
    }

    /**
     * The date Magento recorded for the check at order time.
     *
     * A UTC date and time from vatlas is shown in the admin timezone, a date alone from VIES as it is.
     *
     * @param string $date
     * @return string
     */
    public function formatRequestDate(string $date): string
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})(Z|[+-]\d{2}:?\d{2})?$/', trim($date), $match) === 1) {
            return $match[1];
        }

        return $this->formatUtc($date);
    }

    /**
     * URL of the "Check again" button.
     *
     * @return string
     */
    public function getCheckUrl(): string
    {
        return $this->getUrl('vatlas/vatnumber/check');
    }

    /**
     * Whether the admin user may check numbers.
     *
     * @return bool
     */
    public function canCheck(): bool
    {
        return $this->_authorization->isAllowed('Vatlas_VatLookup::vat_numbers');
    }

    /**
     * @inheritdoc
     */
    protected function _toHtml(): string
    {
        return $this->getVatNumber() === null ? '' : parent::_toHtml();
    }

    /**
     * The order's VAT number and its registry row, read once.
     *
     * @return array{vat_number:string,row:array<string,mixed>|null}|null
     */
    private function entry(): ?array
    {
        if ($this->entry === null) {
            $orderId = (int) $this->getOrder()?->getEntityId();
            $this->entry = $orderId > 0 ? ($this->orderVatNumbers->forOrders([$orderId])[$orderId] ?? []) : [];
        }

        return $this->entry ?: null;
    }
}
