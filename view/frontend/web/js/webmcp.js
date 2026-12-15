/**
 * FeedTrix WebMCP: store tools for AI agents in the browser (document.modelContext).
 * Catalog through Magento GraphQL, cart through the store's own cart endpoints in the customer's session.
 * Without WebMCP support it does nothing. The agent never pays: go_to_checkout only opens the checkout page.
 */
(function () {
    'use strict';
    var mc = document.modelContext || navigator.modelContext;
    var cfg = window.feedtrixWebMcp;
    if (!mc || !cfg || typeof mc.registerTool !== 'function') {
        return;
    }

    var FIELDS = 'id sku name url_key url_suffix stock_status __typename ' +
        'small_image { url } short_description { html } ' +
        'rating_summary review_count ' +
        'price_range { minimum_price { final_price { value currency } regular_price { value } } }';
    var FULL = FIELDS + ' description { html } categories { name } ' +
        '... on ConfigurableProduct { configurable_options { attribute_id_v2 attribute_code label values { value_index label } } ' +
        'variants { product { sku stock_status price_range { minimum_price { final_price { value } } } } attributes { code value_index label } } }';

    function gql(query, variables) {
        return fetch(cfg.graphql, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ query: query, variables: variables || {} })
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res.errors && res.errors.length && !res.data) {
                throw new Error(res.errors[0].message);
            }
            return res.data;
        });
    }

    function text(html) {
        var d = document.createElement('div');
        d.innerHTML = html || '';
        return (d.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function formKey() {
        var m = document.cookie.match(/(?:^|;\s*)form_key=([^;]+)/);
        if (m) {
            return decodeURIComponent(m[1]);
        }
        var input = document.querySelector('input[name="form_key"]');
        return input ? input.value : '';
    }

    function post(url, fields) {
        var body = new URLSearchParams(fields);
        body.set('form_key', formKey());
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            body: body
        }).then(function (r) {
            return r.text().then(function (t) {
                var data = {};
                try { data = t ? JSON.parse(t) : {}; } catch (e) { data = {}; }
                if (!r.ok || data.success === false || data.error_message) {
                    throw new Error(text(data.error_message || data.message) || 'HTTP ' + r.status);
                }
                return data;
            });
        });
    }

    function price(p) {
        var m = p.price_range && p.price_range.minimum_price;
        return m ? { price: m.final_price.value, regular: m.regular_price ? m.regular_price.value : null, currency: m.final_price.currency || cfg.currency } : {};
    }

    function product(p, full) {
        var pr = price(p);
        var out = {
            id: p.id,
            sku: p.sku,
            name: text(p.name),
            url: p.url_key ? new URL(p.url_key + (p.url_suffix || ''), document.baseURI).href : null,
            price: pr.price,
            regular_price: pr.regular,
            currency: pr.currency,
            in_stock: p.stock_status === 'IN_STOCK',
            rating: p.review_count ? Math.round(p.rating_summary / 20 * 10) / 10 : null,
            reviews: p.review_count || 0,
            has_variants: p.__typename === 'ConfigurableProduct',
            image: p.small_image ? p.small_image.url : null,
            summary: text(p.short_description && p.short_description.html).slice(0, 160)
        };
        if (full) {
            out.description = text(p.description && p.description.html).slice(0, 3000);
            out.categories = (p.categories || []).map(function (c) { return c.name; });
            out.options = (p.configurable_options || []).map(function (o) {
                return { attribute: o.label, values: o.values.map(function (v) { return v.label; }) };
            });
            out.variants = (p.variants || []).map(function (v) {
                var attrs = {};
                v.attributes.forEach(function (a) { attrs[a.code] = a.label; });
                return { variant_sku: v.product.sku, in_stock: v.product.stock_status === 'IN_STOCK', price: v.product.price_range.minimum_price.final_price.value, attributes: attrs };
            });
        }
        return out;
    }

    function bySku(sku) {
        return gql('query($s:String){products(filter:{sku:{eq:$s}}){items{' + FULL + '}}}', { s: String(sku) }).then(function (d) {
            var p = d.products.items[0];
            if (!p) {
                throw new Error('Product not found: ' + sku);
            }
            return p;
        });
    }

    function sectionCart() {
        return fetch(cfg.section + '?sections=cart&force_new_section_timestamp=true&_=' + Date.now(), {
            credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (d) {
            var c = d.cart || {};
            return {
                items: (c.items || []).map(function (i) {
                    return {
                        item_id: Number(i.item_id), sku: i.product_sku, name: text(i.product_name), quantity: Number(i.qty),
                        price: i.product_price_value, options: (i.options || []).map(function (o) { return o.label + ': ' + text(o.value); })
                    };
                }),
                items_count: c.summary_count || 0,
                subtotal: c.subtotalAmount !== undefined ? Number(c.subtotalAmount) : text(c.subtotal),
                currency: cfg.currency,
                cart_url: cfg.cart,
                checkout_url: cfg.checkout
            };
        });
    }

    // cart changed by the agent: refresh the mini-cart and mark the visit for AI sales attribution
    function changed() {
        try {
            if (typeof window.require === 'function') {
                window.require(['Magento_Customer/js/customer-data'], function (cd) { cd.reload(['cart'], true); });
            }
        } catch (e) { /* ignore */ }
        if (cfg.track && document.cookie.indexOf(cfg.cookie + '=') === -1) {
            var v = JSON.stringify({ source: 'feedtrix', medium: 'webmcp', landing_page: location.pathname.slice(0, 200), timestamp: Math.floor(Date.now() / 1000) });
            document.cookie = cfg.cookie + '=' + encodeURIComponent(v) + ';path=/;max-age=' + 30 * 86400 + ';SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : '');
        }
        return sectionCart();
    }

    function tool(name, description, schema, run, readOnly) {
        return {
            name: name,
            description: description,
            inputSchema: schema,
            annotations: { readOnlyHint: !!readOnly },
            execute: function (args) {
                return Promise.resolve()
                    .then(function () { return run(args || {}); })
                    .then(JSON.stringify, function (e) { return JSON.stringify({ error: String(e && e.message ? e.message : e) }); });
            }
        };
    }

    var store = cfg.store ? ' in the store "' + cfg.store + '"' : '';
    var tools = [
        tool('search_products', 'Search products' + store + ' by keywords, category and price range (in ' + cfg.currency + '). Returns sku, name, price, stock, rating and product URL.', {
            type: 'object',
            properties: {
                query: { type: 'string', description: 'Keywords, e.g. "cotton t-shirt"' },
                category_id: { type: 'string', description: 'Category id from get_categories' },
                min_price: { type: 'number' },
                max_price: { type: 'number' },
                in_stock_only: { type: 'boolean', default: true },
                order_by: { type: 'string', enum: ['relevance', 'price', 'name'] },
                order: { type: 'string', enum: ['asc', 'desc'] },
                limit: { type: 'integer', minimum: 1, maximum: 20, default: 5 }
            }
        }, function (a) {
            var filter = {};
            if (a.category_id) { filter.category_id = { eq: String(a.category_id) }; }
            if (a.min_price !== undefined || a.max_price !== undefined) {
                filter.price = {};
                if (a.min_price !== undefined) { filter.price.from = String(a.min_price); }
                if (a.max_price !== undefined) { filter.price.to = String(a.max_price); }
            }
            var sort = {};
            if (a.order_by && a.order_by !== 'relevance') { sort[a.order_by] = (a.order || 'asc').toUpperCase(); }
            else if (a.query) { sort.relevance = 'DESC'; }
            var limit = Math.min(20, Math.max(1, a.limit || 5));
            return gql('query($q:String,$f:ProductAttributeFilterInput,$s:ProductAttributeSortInput,$n:Int){products(search:$q,filter:$f,sort:$s,pageSize:$n){total_count items{' + FIELDS + '}}}',
                { q: a.query || '', f: filter, s: sort, n: a.in_stock_only === false ? limit : 20 }).then(function (d) {
                var list = d.products.items.map(function (p) { return product(p, false); });
                if (a.in_stock_only !== false) { list = list.filter(function (p) { return p.in_stock; }); }
                return { total: d.products.total_count, products: list.slice(0, limit) };
            });
        }, true),

        tool('get_product', 'Full details of one product: description, options (size, colour) and variants with their variant_sku, price and stock.', {
            type: 'object',
            properties: { sku: { type: 'string', description: 'Product sku from search_products' } },
            required: ['sku']
        }, function (a) {
            return bySku(a.sku).then(function (p) { return product(p, true); });
        }, true),

        tool('get_categories', 'Product categories' + store + ' with the number of products in each. Use a category id in search_products.', {
            type: 'object', properties: {}
        }, function () {
            return gql('{categories{items{children{id name product_count url_path children{id name product_count url_path}}}}}').then(function (d) {
                var out = [];
                (function walk(list, parent) {
                    (list || []).forEach(function (c) {
                        if (c.product_count > 0) { out.push({ id: String(c.id), name: c.name, parent: parent, products: c.product_count }); }
                        walk(c.children, String(c.id));
                    });
                })((d.categories.items[0] || {}).children, null);
                return { categories: out };
            });
        }, true),

        tool('compare_products', 'Compare 2 to 4 products side by side: price, stock, rating and options. Use skus from search_products.', {
            type: 'object',
            properties: { skus: { type: 'array', items: { type: 'string' }, minItems: 2, maxItems: 4 } },
            required: ['skus']
        }, function (a) {
            var skus = (a.skus || []).slice(0, 4);
            if (skus.length < 2) {
                throw new Error('Pass 2 to 4 product skus.');
            }
            return Promise.all(skus.map(bySku)).then(function (list) {
                return {
                    products: list.map(function (p) {
                        var o = product(p, true);
                        return { sku: o.sku, name: o.name, url: o.url, price: o.price, currency: o.currency, in_stock: o.in_stock, rating: o.rating, reviews: o.reviews, options: o.options, categories: o.categories };
                    })
                };
            });
        }, true),

        tool('add_to_cart', 'Add a product to the customer\'s cart. For a product with variants pass variant_sku from get_product.', {
            type: 'object',
            properties: {
                sku: { type: 'string', description: 'Product sku' },
                variant_sku: { type: 'string', description: 'Variant sku (required for products with variants)' },
                quantity: { type: 'integer', minimum: 1, default: 1 }
            },
            required: ['sku']
        }, function (a) {
            return bySku(a.sku).then(function (p) {
                var fields = { product: String(p.id), qty: String(a.quantity || 1) };
                if (p.__typename === 'ConfigurableProduct') {
                    var v = (p.variants || []).filter(function (x) { return x.product.sku === a.variant_sku; })[0];
                    if (!v) {
                        throw new Error('This product has variants: pass variant_sku from get_product.');
                    }
                    p.configurable_options.forEach(function (o) {
                        var attr = v.attributes.filter(function (x) { return x.code === o.attribute_code; })[0];
                        if (attr) { fields['super_attribute[' + o.attribute_id_v2 + ']'] = String(attr.value_index); }
                    });
                }
                return post(cfg.add, fields);
            }).then(changed);
        }),

        tool('get_cart', 'Current cart: items (with item_id), quantities and subtotal.', { type: 'object', properties: {} }, sectionCart, true),

        tool('update_cart_item', 'Change the quantity of a cart item (0 removes it). Use item_id from get_cart.', {
            type: 'object',
            properties: { item_id: { type: 'integer' }, quantity: { type: 'integer', minimum: 0 } },
            required: ['item_id', 'quantity']
        }, function (a) {
            return (a.quantity > 0
                ? post(cfg.update, { item_id: String(a.item_id), item_qty: String(a.quantity) })
                : post(cfg.remove, { item_id: String(a.item_id) })).then(changed);
        }),

        tool('apply_coupon', 'Apply a discount code to the cart.', {
            type: 'object', properties: { code: { type: 'string' } }, required: ['code']
        }, function (a) {
            return post(cfg.coupon, { coupon_code: a.code }).then(changed).then(function (c) {
                c.note = 'Check the cart or checkout page to confirm the discount.';
                return c;
            });
        }),

        tool('store_policies', 'Store information pages (privacy, contact) to read.', { type: 'object', properties: {} }, function () {
            return { store: cfg.store, currency: cfg.currency, pages: cfg.pages };
        }, true),

        tool('go_to_checkout', 'Open the checkout page so the customer can review the order and pay. The agent never places or pays for the order.', { type: 'object', properties: {} }, function () {
            setTimeout(function () { location.href = cfg.checkout; }, 50);
            return { checkout_url: cfg.checkout, note: 'The customer confirms and pays on the checkout page.' };
        })
    ];

    tools.forEach(function (t) {
        try {
            Promise.resolve(mc.registerTool(t)).catch(function () {});
        } catch (e) { /* name taken or API changed */ }
    });
})();
