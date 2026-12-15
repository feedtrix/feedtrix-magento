# FeedTrix for Magento 2

The `FeedTrix_Connector` module (1.1.0) for Magento Open Source / Adobe Commerce 2.4.6+ (PHP 8.1+). It works the same way as the WooCommerce plugin and the PrestaShop module.

## Installation

```sh
# feedtrix.zip (latest release or the FeedTrix panel) unpacked in the Magento root -> app/code/FeedTrix/Connector
bin/magento module:enable FeedTrix_Connector
bin/magento setup:upgrade          # creates the feedtrix_order table
bin/magento setup:di:compile       # production mode
bin/magento setup:static-content:deploy   # production mode
bin/magento cache:flush
```

Then open **Stores → FeedTrix** and paste the Store Key and API key from the FeedTrix panel. FeedTrix is a paid service with a free 14-day trial: https://feedtrix.com

## What it does

- **Stores → FeedTrix**: Overview tab (plan, products in AI, AI bots, AI shopping readiness, AI orders, catalog gaps, feed URLs for Google Merchant Center and ChatGPT, AI audit; data from `POST /plugin/summary`, cached for 2 minutes) and Settings tab (switches). Connecting with the keys from the FeedTrix panel (Store Key + API key), "Open FeedTrix panel" button.
- **/llms.txt, /llms-full.txt, /llms-full/{n}.txt**, **/.well-known/ard.json**, **/.well-known/ucp**, **/agents.md** and **/{key}.txt** (IndexNow): a custom router (frontend area); the files do not need to exist in `pub/`. Local copy in the Magento cache (tag `FEEDTRIX_LLMS`), backup of /llms.txt and the index when the API does not respond.
- **JSON-LD on product pages**: content from FeedTrix (`/shops/{key}/products/{id}/json-ld`). An existing Product node is extended; without one (Luma uses microdata) the module adds its own Product with the live price and availability, plus FAQPage. Added before the full page cache stores the page, so it works with the built-in cache and Varnish.
- **Questions and answers tab** on the product page (`faq_tab`, off by default, switched on from the FeedTrix panel).
- **AI sales attribution**: footer script → `ft_ai_source` cookie (30 days) → `feedtrix_order` table at checkout (also the REST checkout of Luma) → `order.created` when the invoice is paid (online capture or an invoice from the admin). No buyer data.
- **Webhooks**: product save and delete and stock changes (from the admin, import and REST API). Sent in batches after the request ends, with a price snapshot.
- **AI bot statistics** (observer `controller_action_predispatch`, counters in the flag table).
- **Endpoints for FeedTrix** (signed with HMAC like the other plugins): `/feedtrix/products` (format shared with PrestaShop and Shopware), `/feedtrix/status`, `POST /feedtrix/purge` (local copies + product pages in the page cache), `GET|POST /feedtrix/settings` (switches `llms_txt`, `bot_tracking`, `attribution`, `json_ld`, `faq_tab`, `webmcp`, `ai_badge` and copy lifetimes).

Settings are stored in the `flag` table (`feedtrix_settings`), and the API key is encrypted with the Magento key (`EncryptorInterface`). Admin texts are in English with translations in `i18n/` (pl_PL, de_DE, es_ES, fr_FR, it_IT).

- **WebMCP**: tools for AI agents in the browser (search, product details, cart, checkout page); the customer always pays. Switch `webmcp` in Settings.
- **"AI-ready store" badge** in the footer (switch `ai_badge`, off by default): link to the public AI readiness report on feedtrix.com, plain HTML without external requests.
- **Product identifiers**: the export sends the brand (`brand` or `manufacturer` attribute), MPN, UPC, ISBN and GTIN (`ean` or `gtin`) when such attributes exist.

## Compatibility

Tested on Magento Open Source 2.4.8 with PHP 8.3. Requires Magento 2.4.6 or newer and PHP 8.1 or newer.

## Links

- [FeedTrix](https://feedtrix.com)
- [Magento 2 integration and installation guide](https://feedtrix.com/integrations/magento)
- [Developer documentation (API, webhooks, MCP)](https://developer.feedtrix.com/en)
- [Free AI readiness audit for online stores](https://feedtrix.com/ai-audit)
- Contact: contact@feedtrix.com

## License

OSL-3.0
