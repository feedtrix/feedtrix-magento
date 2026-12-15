<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Controller\File;

use FeedTrix\Connector\Model\BotTracker;
use FeedTrix\Connector\Model\Llms as LlmsContent;
use FeedTrix\Connector\Model\Settings;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;

/** /llms.txt, /llms-full.txt, /llms-full/{n}.txt, /.well-known/ard.json, /.well-known/ucp and /agents.md (file param set by the module router). */
class Llms implements HttpGetActionInterface
{
    public function __construct(
        private readonly RawFactory $raw,
        private readonly RequestInterface $request,
        private readonly Settings $settings,
        private readonly LlmsContent $llms,
        private readonly BotTracker $bots,
    ) {
    }

    public function execute(): Raw
    {
        $file = (string) ($this->request->getParam('file') ?: 'llms');
        $result = $this->raw->create()->setHeader('Content-Type', 'text/plain; charset=utf-8')->setHeader('X-Robots-Tag', 'noindex');
        if (!$this->settings->isConnected() || !$this->settings->llmsEnabled() || null === LlmsContent::apiPath($file)) {
            return $result->setHttpResponseCode(404)->setHeader('Cache-Control', 'no-store')->setContents("Not found\n");
        }
        if ($bot = BotTracker::detect((string) $this->request->getServer('HTTP_USER_AGENT'))) {
            $this->bots->record($bot, 'llms_txt');
        }
        $missing = false;
        $content = $this->llms->content($file, $missing);
        $result->setHeader('X-Generator', 'FeedTrix');
        if ($missing) {
            return $result->setHttpResponseCode(404)->setHeader('Cache-Control', 'no-store')->setContents("Not found\n");
        }
        if (null === $content) {
            return $result->setHttpResponseCode(503)->setHeader('Retry-After', '300')->setContents("llms.txt is temporarily unavailable\n");
        }

        if ('agents' === $file) {
            $result->setHeader('Content-Type', 'text/markdown; charset=utf-8', true);
        } elseif ('ard' === $file || 'ucp' === $file) {
            $result->setHeader('Content-Type', 'application/json; charset=utf-8', true)->setHeader('Access-Control-Allow-Origin', '*');
        }

        return $result->setHeader('Cache-Control', 'public, max-age=300')->setContents($content);
    }
}
