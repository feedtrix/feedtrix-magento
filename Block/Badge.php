<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Block;

use FeedTrix\Connector\Model\Settings;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/**
 * "AI-ready store" badge in the store footer (ai_badge switch, off by default).
 *
 * Shown only when the store owner turns it on (in Magento or in the FeedTrix panel) and the store is connected.
 * The badge links to the store's public AI readiness report on feedtrix.com. No scripts, images or requests
 * to other servers: plain HTML and inline SVG, the same markup as in the WooCommerce plugin.
 */
class Badge extends Template
{
    public const REPORT_URL = 'https://feedtrix.com/audit/';

    public function __construct(Context $context, private readonly Settings $settings, array $data = [])
    {
        parent::__construct($context, $data);
    }

    protected function _toHtml(): string
    {
        if (!$this->settings->isConnected() || !$this->settings->enabled('ai_badge')) {
            return '';
        }
        $host = strtolower((string) preg_replace('/^www\./i', '', (string) parse_url($this->settings->shopUrl(), \PHP_URL_HOST)));
        if ('' === $host) {
            return '';
        }
        $label = (string) __('AI-ready store');
        $url = self::REPORT_URL.rawurlencode($host).'?utm_source=badge&utm_medium=plugin&utm_campaign=ai-ready';
        $e = $this->_escaper;

        return '<div class="feedtrix-badge" style="display:flex;justify-content:center;padding:12px 0;clear:both">'
            .'<a href="'.$e->escapeUrl($url).'" target="_blank" rel="nofollow noopener" title="'.$e->escapeHtmlAttr($label.' · FeedTrix').'"'
            .' style="display:inline-flex;align-items:center;gap:8px;padding:6px 12px;border-radius:999px;background:#0F172A;color:#fff;font:600 13px/1.2 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;text-decoration:none;box-shadow:0 1px 2px rgba(0,0,0,.15)">'
            .'<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#38BDF8" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l2.6 1.9 3.2-.1 1 3 2.6 1.9-1 3 1 3-2.6 1.9-1 3-3.2-.1L12 21l-2.6-1.9-3.2.1-1-3L2.6 14.3l1-3-1-3 2.6-1.9 1-3 3.2.1z"/><path d="M8.5 12l2.5 2.5 4.5-5"/></svg>'
            .'<span>'.$e->escapeHtml($label).'</span><span style="opacity:.6;font-weight:500">· FeedTrix</span></a></div>';
    }
}
