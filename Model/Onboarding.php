<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Model;

/**
 * Connecting the store to FeedTrix from the Magento admin: Store Key + API key copied from the FeedTrix panel
 * (the account and store are created in the panel). The request to /plugin/connect-keys is signed with these keys.
 */
class Onboarding
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Api $api,
        private readonly Llms $llms,
        private readonly JsonLd $jsonLd,
    ) {
    }

    /** @return array{ok: bool, message: string} */
    public function keys(string $storeKey, string $apiKey): array
    {
        if (!preg_match('/^ftx_[a-f0-9]{24}$/', $storeKey) || '' === $apiKey) {
            return ['ok' => false, 'message' => 'Enter the Store Key (ftx_…) and the API key from the FeedTrix panel.'];
        }
        $body = (string) json_encode(['platform' => 'magento', 'shop_url' => $this->settings->shopUrl()]);

        return $this->finish($this->api->request('POST', '/plugin/connect-keys', $body, $this->api->signature($body, $storeKey, $apiKey), 30));
    }

    /** @return array{ok: bool, message: string} */
    private function finish(array $response): array
    {
        $data = $response['data'];
        if (!\is_array($data) || empty($data['store_key'])) {
            $message = \is_array($data) && !empty($data['error']) ? (string) $data['error']
                : ('' !== $response['error'] ? 'Cannot connect to FeedTrix: '.$response['error'] : 'Unexpected FeedTrix response (HTTP '.$response['status'].').');

            return ['ok' => false, 'message' => $message];
        }
        $this->settings->saveConnection(
            ['store_key' => (string) $data['store_key'], 'api_key' => (string) $data['api_key'], 'indexnow_key' => (string) $data['indexnow_key']],
            ['email' => (string) ($data['email'] ?? ''), 'verified' => !empty($data['verified']), 'panel_url' => (string) ($data['panel_url'] ?? ''), 'account' => (string) ($data['account'] ?? '')]
        );

        $this->llms->purgeLocal(true);
        $this->jsonLd->purgeAll();

        return ['ok' => true, 'message' => 'Your store is connected to your FeedTrix account. We emailed you a link to the panel.'];
    }
}
