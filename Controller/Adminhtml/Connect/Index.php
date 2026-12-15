<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Controller\Adminhtml\Connect;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;

/** Stores -> FeedTrix: store connection and settings. */
class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'FeedTrix_Connector::connect';

    public function __construct(Context $context, private readonly PageFactory $pages)
    {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $page = $this->pages->create();
        $page->setActiveMenu('FeedTrix_Connector::connect');
        $page->getConfig()->getTitle()->prepend(__('FeedTrix: your store in AI search engines'));

        return $page;
    }
}
