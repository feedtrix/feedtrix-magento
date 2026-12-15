<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Block;

use FeedTrix\Connector\Model\Attribution;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/** Footer script that remembers a visit from an AI assistant (ft_ai_source cookie). */
class AiSource extends Template
{
    public function __construct(Context $context, private readonly Attribution $attribution, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function script(): string
    {
        return $this->attribution->script();
    }
}
