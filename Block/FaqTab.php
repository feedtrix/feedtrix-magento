<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Block;

use FeedTrix\Connector\Model\JsonLd;
use FeedTrix\Connector\Model\Settings;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/** Product tab with questions and answers from FeedTrix (the same content as the FAQPage JSON-LD). */
class FaqTab extends Template
{
    /** @var list<array{q: string, a: string}>|null */
    private ?array $faq = null;

    public function __construct(Context $context, private readonly Settings $settings, private readonly JsonLd $jsonLd, array $data = [])
    {
        parent::__construct($context, $data);
    }

    /** @return list<array{q: string, a: string}> */
    public function faq(): array
    {
        if (null === $this->faq) {
            $this->faq = $this->settings->isConnected() && $this->settings->jsonLdEnabled() && $this->settings->faqTabEnabled()
                ? $this->jsonLd->faq((int) $this->getRequest()->getParam('id')) : [];
        }

        return $this->faq;
    }

    protected function _toHtml(): string
    {
        return $this->faq() ? parent::_toHtml() : ''; // an empty tab is not shown
    }
}
