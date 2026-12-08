<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model\Cache;

use Magento\Framework\App\Cache\Type\FrontendPool;
use Magento\Framework\Cache\Frontend\Decorator\TagScope;

/**
 * Cache type for API answers, listed in System > Cache Management.
 */
class Type extends TagScope
{
    public const TYPE_IDENTIFIER = 'vatlas_lookup';
    public const CACHE_TAG = 'VATLAS_LOOKUP';

    /**
     * Constructor.
     *
     * @param FrontendPool $cacheFrontendPool
     */
    public function __construct(FrontendPool $cacheFrontendPool)
    {
        parent::__construct($cacheFrontendPool->get(self::TYPE_IDENTIFIER), self::CACHE_TAG);
    }
}
