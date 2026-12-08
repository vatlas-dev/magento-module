<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Setup\Patch\Data;

use Magento\Framework\App\Cache\Manager;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Vatlas\VatLookup\Model\Cache\Type;

/**
 * Turns the vatlas_lookup cache type on at install.
 *
 * Magento adds new cache types switched off. Without this, every check would cost a lookup
 * until someone enabled the type by hand.
 */
class EnableLookupCache implements DataPatchInterface
{
    /**
     * Constructor.
     *
     * @param Manager $cacheManager
     */
    public function __construct(private readonly Manager $cacheManager)
    {
    }

    /**
     * @inheritdoc
     */
    public function apply(): self
    {
        $this->cacheManager->setEnabled([Type::TYPE_IDENTIFIER], true);

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
