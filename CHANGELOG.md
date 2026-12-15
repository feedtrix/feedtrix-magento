# Changelog

## 1.1.0

- First public release: product sync, llms.txt, JSON-LD, AI bot statistics, IndexNow, sales from AI.
- WebMCP: the storefront exposes shopping tools to AI agents in the browser (search, product details, cart), can be turned off in settings.
- Sales attribution: orders started by a WebMCP agent are tagged with the `webmcp` medium.
- Store keys are read from `feedtrix-config.json` (no PHP file in the package).
- Admin page: new settings; interface in English with Polish, German, Spanish, French and Italian translations.
- /.well-known/ard.json (Agentic Resource Discovery), /.well-known/ucp (Universal Commerce Protocol profile) and /agents.md (instructions for AI shopping agents).
- Product export sends the brand (`brand` or `manufacturer`), MPN, UPC, ISBN and GTIN, so the feeds include the brand and product identifiers.
- "AI-ready store" badge in the store footer with a link to the public AI readiness report (off by default, switch in Settings and in the FeedTrix panel).
- Settings: the same switches, texts and order as in WooCommerce and PrestaShop; the API URL is no longer editable in the admin (local tests set FEEDTRIX_ENDPOINT); "Refresh statistics" button in Technical details.
- Settings: separate switches for the product feeds (Google Merchant Center with UCP checkout, ChatGPT, Meta), saved in FeedTrix; a feed that is off returns 404 and the Google switch also turns off the store UCP profile.
- Changing settings (in Magento or from the FeedTrix panel) cleans the page cache instead of marking it invalid.
- Sales from AI: visits from Meta AI (meta.ai) are recognized.
- AI bot statistics: Meta-ExternalFetcher and meta-webindexer (Meta AI) are counted.
