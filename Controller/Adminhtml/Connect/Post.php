<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Controller\Adminhtml\Connect;

use FeedTrix\Connector\Block\Adminhtml\Connect;
use FeedTrix\Connector\Model\Api;
use FeedTrix\Connector\Model\JsonLd;
use FeedTrix\Connector\Model\Llms;
use FeedTrix\Connector\Model\Onboarding;
use FeedTrix\Connector\Model\Settings;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Controller\ResultInterface;

/** Forms on the FeedTrix page (Magento checks form_key): keys | disconnect | settings | refresh. */
class Post extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'FeedTrix_Connector::connect';

    public function __construct(
        Context $context,
        private readonly Onboarding $onboarding,
        private readonly Settings $settings,
        private readonly Session $session,
        private readonly Llms $llms,
        private readonly JsonLd $jsonLd,
        private readonly TypeListInterface $cacheTypes,
        private readonly CacheInterface $cache,
        private readonly Api $api,
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $in = $this->getRequest();
        $op = (string) $in->getParam('op');
        $result = match ($op) {
            'keys' => $this->onboarding->keys(trim((string) $in->getParam('store_key')), trim((string) $in->getParam('api_key'))),
            'disconnect' => $this->disconnect(),
            'settings' => $this->saveSettings(),
            'refresh' => $this->refresh(),
            default => ['ok' => false, 'message' => 'Unknown operation.'],
        };

        if ($result['ok']) {
            if ('settings' !== $op && 'refresh' !== $op) {
                $this->cacheTypes->cleanType('full_page'); // the footer script and JSON-LD follow the connection
            }
            if ('' !== $result['message']) {
                $this->messageManager->addSuccessMessage($result['message']);
            }
        } else {
            $this->messageManager->addErrorMessage($result['message']);
            // after an error the form comes back with the entered Store Key (without the API key)
            $this->session->setData('feedtrix_form', ['store_key' => (string) $in->getParam('store_key')]);
        }

        return $this->resultRedirectFactory->create()->setPath('feedtrix/connect/index', 'settings' === $op ? ['tab' => 'settings'] : []);
    }

    /** "Refresh statistics": drops the cached store summary, so the page loads fresh data from FeedTrix. */
    private function refresh(): array
    {
        $this->cache->clean([Connect::SUMMARY_TAG]);

        return ['ok' => true, 'message' => ''];
    }

    /** @return array{ok: bool, message: string} */
    private function disconnect(): array
    {
        $this->settings->saveConnection([], []);
        $this->llms->purgeLocal(true);
        $this->jsonLd->purgeAll();

        return ['ok' => true, 'message' => 'Your store has been disconnected from your FeedTrix account.'];
    }

    /** @return array{ok: bool, message: string} */
    private function saveSettings(): array
    {
        $in = $this->getRequest();
        $toggles = [];
        foreach (array_keys(Connect::TOGGLES) as $toggle) {
            $toggles[$toggle] = (bool) $in->getParam($toggle);
        }
        $this->settings->setToggles($toggles);
        $feeds = [];
        foreach (array_keys(Connect::FEED_TOGGLES) as $feed) {
            $feeds[$feed] = (bool) $in->getParam($feed);
        }
        $saved = 200 === ($this->api->signedPost('/plugin/feeds', $feeds, 5)['status'] ?? 0); // feeds are served by FeedTrix
        $this->cache->clean([Connect::SUMMARY_TAG]);
        $this->llms->purgeLocal();
        $this->cacheTypes->cleanType('full_page'); // the footer script and JSON-LD are in cached pages (clean, not invalidate: no admin warning)

        return $saved ? ['ok' => true, 'message' => 'Settings saved.'] : ['ok' => false, 'message' => 'Settings saved, but FeedTrix did not respond, so the feed switches were not changed. Try again in a moment.'];
    }
}
