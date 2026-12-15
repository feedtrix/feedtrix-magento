<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Model;

use Magento\Framework\DataObject\IdentityInterface;

/** Page cache tags for the clean_cache_by_tags event (built-in full page cache and Varnish). */
class CacheTags implements IdentityInterface
{
    /** @param list<string> $tags */
    public function __construct(private readonly array $tags)
    {
    }

    public function getIdentities(): array
    {
        return $this->tags;
    }
}
