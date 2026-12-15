<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Controller\File;

use FeedTrix\Connector\Model\Settings;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;

/** IndexNow key file: example.com/{key}.txt returns the key. */
class Key implements HttpGetActionInterface
{
    public function __construct(private readonly RawFactory $raw, private readonly Settings $settings, private readonly RequestInterface $request)
    {
    }

    public function execute(): Raw
    {
        $key = $this->settings->indexNowKey();
        $result = $this->raw->create()->setHeader('Content-Type', 'text/plain; charset=utf-8')->setHeader('X-Robots-Tag', 'noindex');
        if ('' === $key || !hash_equals($key, (string) $this->request->getParam('key'))) {
            return $result->setHttpResponseCode(404)->setHeader('Cache-Control', 'no-store')->setContents("Not found\n");
        }

        return $result->setHeader('Cache-Control', 'public, max-age=86400')->setContents($key);
    }
}
