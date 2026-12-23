/**
 * Naxolabs Order Bump — Block Checkout Integration
 *
 * Renders order bumps inside WooCommerce Block-based Checkout
 * using wp.element (React) and wc.blocksCheckout slot fills.
 * No build step required — uses createElement directly.
 *
 * @package WPOrderBump
 */
(function () {
    'use strict';

    var el        = wp.element.createElement;
    var useState  = wp.element.useState;
    var useEffect = wp.element.useEffect;
    var registerPlugin = wp.plugins.registerPlugin;
    var useSelect = wp.data.useSelect;
    var CART_STORE = (wc.wcBlocksData && wc.wcBlocksData.CART_STORE_KEY) || 'wc/store/cart';

    // Get slot fill component — try multiple names for WC version compat
    var blocksCheckout = wc.blocksCheckout || {};
    var OrderMetaSlot  = blocksCheckout.ExperimentalOrderMeta || blocksCheckout.OrderMeta || null;
    var extensionCartUpdate = blocksCheckout.extensionCartUpdate || null;

    // Get bump data passed from PHP via IntegrationInterface::get_script_data()
    var settingsData = {};
    try {
        settingsData = wc.wcSettings.getSetting('naxolabs-order-bump_data', {});
    } catch (e) {
        // Silent fail for missing settings data
    }

    var bumps   = settingsData.bumps || [];
    var ajaxUrl = settingsData.ajaxUrl || '';
    var nonce   = settingsData.nonce || '';
    var storeApiNamespace = settingsData.storeApiNamespace || '';
    var i18n    = settingsData.i18n || {};

    // Impressions are only sent when something records them (e.g. Pro Analytics), and once
    // per bump per page: the server counts one impression per bump per visitor session.
    var trackImpressions = !!settingsData.trackImpressions;
    var trackedBumps = {};

    // Where bumps render: 'order_meta' (order summary slot) or 'checkout_fields'
    // (inner blocks at each bump's position, placed by the server — see Naxoorbu_Blocks_Integration).
    var registerCheckoutBlock = blocksCheckout.registerCheckoutBlock || null;
    var useInnerBlocks = settingsData.placement === 'checkout_fields' && !!registerCheckoutBlock;

    // The bump checkbox already shows the item was removed, so skip WooCommerce's
    // '"X" was removed from your cart.' snackbar for bump items (incl. BOGO bonus items).
    if (storeApiNamespace && wp.hooks) {
        wp.hooks.addFilter(
            'woocommerce_show_cart_item_removed_notice',
            'naxolabs-order-bump/hide-bump-removed-notice',
            function (show, cartItem) {
                var ext = cartItem && cartItem.extensions ? cartItem.extensions[storeApiNamespace] : null;
                return (ext && ext.bump_id) ? false : show;
            }
        );
    }

    // Bumps after the customer details have a place of their own in the form. It is only there when a
    // bump uses it, and may be missing (e.g. a theme's own checkout): they then show in the order summary.
    var hasCustomerPlace = !!registerCheckoutBlock && bumps.some(function (bump) { return bump.position === 'after_customer'; }) && !!document.querySelector('[data-block-name="naxolabs-order-bump/order-bumps"][data-position="after_customer"]');

    // Whether a bump shows in the checkout form (else in the order summary), so it is on the page once.
    function showsInForm(bump) {
        if (bump.position === 'after_customer') return hasCustomerPlace;
        return bump.position === 'before_order_review' ? false : useInnerBlocks;
    }

    if (!bumps.length || (!useInnerBlocks && !hasCustomerPlace && !OrderMetaSlot)) {
        // No bumps or no slot available — exit silently
        return;
    }

    /* ═══════════════════════════════════════════════
       Helper: Replace {{product_name}} in headline
    ═══════════════════════════════════════════════ */
    function replaceProductName(headline, name) {
        return headline.replace(/\{\{product_name\}\}/g, name);
    }

    /* ═══════════════════════════════════════════════
       Helper: Add/remove a bump product, or change its quantity
       ( action: 'add', 'remove' or 'quantity' ).
       Uses the Store API cart/extensions endpoint via
       extensionCartUpdate(), which also updates the
       checkout's cart store (items + totals) itself.
       Older WooCommerce without extensionCartUpdate falls
       back to admin-ajax + store invalidation.
    ═══════════════════════════════════════════════ */
    function updateBumpInCart(action, bump, product, choice) {
        var qty  = choice.qty || product.qty || 1;
        var args = action === 'add' && choice.args ? choice.args : null;

        if (extensionCartUpdate && storeApiNamespace) {
            var data = { action: action, product_id: product.id, bump_id: bump.id, qty: qty };
            if (args) data.args = args;
            return extensionCartUpdate({ namespace: storeApiNamespace, data: data });
        }

        var formData = new FormData();
        formData.append('action', { add: 'naxoorbu_add_to_cart', remove: 'naxoorbu_remove_from_cart', quantity: 'naxoorbu_update_quantity' }[action]);
        formData.append('product_id', product.id);
        formData.append('bump_id', bump.id);
        formData.append('qty', qty);
        formData.append('nonce', nonce);
        Object.keys(args || {}).forEach(function (name) { formData.append('args[' + name + ']', args[name]); });

        return fetch(ajaxUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) throw new Error(res.data && res.data.message ? res.data.message : (i18n.requestFailed || 'Something went wrong.'));
                var dispatch = wp.data.dispatch(CART_STORE);
                if (dispatch && dispatch.invalidateResolutionForStore) {
                    dispatch.invalidateResolutionForStore();
                }
            });
    }

    /* ═══════════════════════════════════════════════
       SVG Arrow Icon Component
    ═══════════════════════════════════════════════ */
    function ArrowIcon() {
        return el('svg', {
            width: 12, height: 12, viewBox: '0 0 12 12',
            fill: 'none', xmlns: 'http://www.w3.org/2000/svg',
            style: { display: 'block', overflow: 'visible' }
        },
            el('path', {
                d: 'M1 6H11M11 6L7 2M11 6L7 10',
                stroke: '#E15334', strokeWidth: 2,
                strokeLinecap: 'round', strokeLinejoin: 'round'
            })
        );
    }

    /**
     * Tell other scripts (e.g. Pro's GA4 / Meta Pixel events) a bump was added or removed.
     * Same event and detail as the classic frontend.js.
     */
    function emitToggled(detail) {
        document.body.dispatchEvent(new CustomEvent('naxoorbu_bump_toggled', { bubbles: true, detail: detail }));
    }

    /**
     * What extensions add at the end of a bump, e.g. a countdown (PHP: naxoorbu_after_bump_content).
     * Filter `naxoorbu.bumpExtras`: ( elements, { bump, product, placement, checked, loading, cartItem, choice, choose } ).
     *
     * choose( choice, what ) keeps what the shopper chose in the bump: { args: { name: value }, qty: number,
     * ready: false while a choice is missing, product: values shown instead of the product's own (prices,
     * image) }. With what = 'options' or 'quantity' a bump that is in the cart is updated too.
     */
    function BumpExtras(props) {
        var extras = wp.hooks && wp.hooks.applyFilters ? wp.hooks.applyFilters('naxoorbu.bumpExtras', [], props) : [];
        return Array.isArray(extras) && extras.length
            ? el.apply(null, [wp.element.Fragment, null].concat(extras))
            : null;
    }

    /* ═══════════════════════════════════════════════
       "Parts" layout: the one markup of all newer skins, the same structure as
       render_parts_bump() in class-naxoorbu-frontend.php. Change both together.
    ═══════════════════════════════════════════════ */
    function PartsBump(props) {
        var bump = props.bump, product = props.product, parts = bump.parts;
        var classes = parts.classes || [];
        var inputId = 'naxoorbu-bump-' + bump.id + '-' + product.id + '-' + props.placement + '-block';
        var text = el('div', { className: 'naxoorbu-bump-description', dangerouslySetInnerHTML: { __html: product.description || '' } });
        var style = { '--naxoorbu-highlight': bump.highlight_color || '#E15334' };
        Object.keys(parts.vars || {}).forEach(function (name) { style[name] = parts.vars[name]; });

        return el('div', {
            className: ['naxoorbu-bump-wrap', 'naxoorbu-layout-parts', 'naxoorbu-skin-' + bump.skin].concat(classes)
                .concat(props.checked ? 'naxoorbu-bump-is-added' : [], props.badge ? 'naxoorbu-has-badge' : [], props.loading ? 'naxoorbu-bump-loading-state' : []).join(' '),
            style: style,
            'aria-busy': props.loading ? 'true' : null,
            'data-product-id': product.id,
            'data-qty': product.qty,
            'data-bump-id': bump.id,
            'data-bump-name': bump.title || '',
            'data-name': product.name,
            'data-price': product.final_price
        },
            props.badge ? el('div', { className: 'naxoorbu-bump-badge' }, props.badge) : null,
            (bump.show_product_image && product.image && classes.indexOf('naxoorbu-media-none') === -1)
                ? el('div', { className: 'naxoorbu-part-media' }, el('img', { src: product.image, alt: product.name }))
                : null,
            el('div', { className: 'naxoorbu-part-main' },
                el('label', { className: 'naxoorbu-part-title', htmlFor: inputId },
                    el('span', { className: 'naxoorbu-bump-headline-text', dangerouslySetInnerHTML: { __html: props.headline } })
                ),
                product.description && parts.labels.details
                    ? el('details', { className: 'naxoorbu-part-details' }, el('summary', null, parts.labels.details), text)
                    : text
            ),
            el('div', { className: 'naxoorbu-part-price', id: inputId + '-price' },
                el('div', { className: 'naxoorbu-bump-prices' },
                    (bump.show_original_price && !product.hide_regular && product.regular_price > product.final_price)
                        ? el('del', { className: 'naxoorbu-price-orig' }, product.regular_html)
                        : null,
                    el('span', { className: 'naxoorbu-price-final' }, product.final_price_html)
                )
            ),
            el('label', { className: 'naxoorbu-part-control' },
                el('input', {
                    type: 'checkbox', id: inputId, className: 'naxoorbu-bump-checkbox', checked: props.checked,
                    disabled: props.blocked, 'aria-describedby': inputId + '-price', onChange: props.onToggle
                }),
                el('span', { className: 'naxoorbu-bump-checkmark', 'aria-hidden': 'true' }),
                el('span', { className: 'naxoorbu-part-control-label' },
                    el('span', { className: 'naxoorbu-part-add' }, parts.labels.add),
                    el('span', { className: 'naxoorbu-part-added' }, parts.labels.added)
                )
            ),
            BumpExtras(props),
            props.error ? el('div', { className: 'naxoorbu-bump-error', role: 'alert' }, props.error) : null
        );
    }

    /* ═══════════════════════════════════════════════
       Single Product Bump Component
    ═══════════════════════════════════════════════ */
    function SingleProductBump(props) {
        var bump    = props.bump;

        // What the shopper chose, see BumpExtras().
        var choiceArr = useState(null);
        var choice    = choiceArr[0] || {};
        var product   = choice.product ? Object.assign({}, props.product, choice.product) : props.product;
        var ready     = choice.ready === undefined ? !product.needs_choice : choice.ready;

        var stateArr = useState(false);
        var checked  = stateArr[0];
        var setChecked = stateArr[1];

        var loadArr = useState(false);
        var loading = loadArr[0];
        var setLoading = loadArr[1];

        var errorArr = useState('');
        var error    = errorArr[0];
        var setError = errorArr[1];

        // Keep the checkbox in sync with the live cart (e.g. item already added on an earlier visit).
        // Only items added from this bump count; the same product bought at its normal price does not.
        // The offered product can be a variable one, with the chosen variation in the cart (offer_id).
        var cartItem = useSelect(function (select) {
            var data = select(CART_STORE).getCartData();
            return (data && data.items && data.items.filter(function (item) {
                var ext = item.extensions ? item.extensions[storeApiNamespace] : null;
                if (!ext || ext.bump_id !== bump.id) return false;
                // In a store with several languages: the product in each of them.
                if (ext.offer_ids) return ext.offer_ids.indexOf(product.id) !== -1;
                return (ext.offer_id || item.id) === product.id;
            })[0]) || null;
        }, [product.id, bump.id]);
        var inCart = !!cartItem;

        useEffect(function () {
            if (!loading) setChecked(inCart);
        }, [inCart]);

        var skin     = bump.skin || 'skin1';
        // Base layout the skin is built on (Pro skins add CSS on top), same as the classic checkout.
        var layout   = bump.layout || (skin === 'skin2' ? 'skin2' : 'skin1');
        var bgColor  = bump.bg_color || '#FFFDE7';
        var txtColor = bump.text_color || '#155724';
        var badgeText = product.badge_text || bump.badge_text;
        var showBadge = (product.show_badge || bump.show_badge) && badgeText && !product.hide_badge;
        var showOrig  = bump.show_original_price;
        var showImg   = bump.show_product_image;
        var imgPos    = bump.image_position || 'left';
        var imgWidth  = bump.image_width || 96;

        // Product-level headline (e.g. A/B Variant B) wins over the bump-level one
        var headline = replaceProductName(product.headline || bump.headline || '', product.name);

        // Track impression on mount
        useEffect(function () {
            if (!trackImpressions || bump.test || trackedBumps[bump.id]) return;
            trackedBumps[bump.id] = true;

            var formData = new FormData();
            formData.append('action', 'naxoorbu_track_impression');
            formData.append('bump_id', bump.id);
            formData.append('product_id', product.id);
            formData.append('nonce', nonce);
            fetch(ajaxUrl, { method: 'POST', body: formData }).catch(function(){});
        }, []);

        // Toggle handler (loading flag blocks double-clicks while a request is in flight)
        function handleToggle() {
            if (loading || (!ready && !checked)) return;
            setLoading(true);
            setError('');

            var newChecked = !checked;
            setChecked(newChecked); // Optimistic UI

            updateBumpInCart(newChecked ? 'add' : 'remove', bump, product, choice)
                .then(function () {
                    setLoading(false);
                    emitToggled({
                        added: newChecked,
                        bumpId: bump.id,
                        bumpName: bump.title || '',
                        productId: product.id,
                        name: product.name,
                        price: product.final_price,
                        quantity: choice.qty || product.qty || 1,
                        placement: props.placement || 'checkout'
                    });
                })
                .catch(function (e) {
                    // Revert on failure
                    setLoading(false);
                    setError((e && e.message) || i18n.requestFailed || 'Something went wrong.');
                    setChecked(!newChecked);
                });
        }

        // An extension changed what the bump adds, see BumpExtras().
        function choose(changes, what) {
            var next = Object.assign({}, choice, changes);
            choiceArr[1](next);
            if (!what || !inCart || loading || next.ready === false) return;
            setLoading(true);
            setError('');
            updateBumpInCart(what === 'quantity' ? 'quantity' : 'add', bump, product, next)
                .then(function () { setLoading(false); })
                .catch(function (e) {
                    setLoading(false);
                    setError((e && e.message) || i18n.requestFailed || 'Something went wrong.');
                });
        }
        var blocked = !ready && !checked ? true : null;
        var extension = { cartItem: cartItem, choice: choice, choose: choose };

        if (layout === 'parts' && bump.parts) {
            return el(PartsBump, Object.assign({
                bump: bump, product: product, placement: props.placement || 'checkout', headline: headline, blocked: blocked,
                badge: showBadge ? badgeText : '', checked: checked, loading: loading, error: error, onToggle: handleToggle
            }, extension));
        }

        var extrasEl = BumpExtras(Object.assign({ bump: bump, product: product, placement: props.placement || 'checkout', checked: checked, loading: loading }, extension));
        // Skins 1 to 3 have no place for a message: it goes below what an extension added.
        var errorEl = extrasEl && error ? el('div', { className: 'naxoorbu-bump-error', role: 'alert' }, error) : null;

        // Price display
        var priceEl = el('div', { className: 'naxoorbu-bump-prices', style: { marginLeft: 'auto', whiteSpace: 'nowrap' } },
            (showOrig && !product.hide_regular && product.regular_price > product.final_price)
                ? el('del', { className: 'naxoorbu-price-orig', style: { marginRight: '4px', opacity: 0.6 } }, product.regular_html)
                : null,
            el('span', { className: 'naxoorbu-price-final', style: { fontWeight: 700 } }, product.final_price_html)
        );

        // Badge
        var badgeEl = showBadge
            ? el('div', { className: 'naxoorbu-bump-badge' }, badgeText)
            : null;

        // Image
        var imgEl = (showImg && product.image)
            ? el('img', {
                src: product.image,
                alt: product.name,
                style: {
                    width: imgWidth + 'px', height: imgWidth + 'px',
                    objectFit: 'cover', borderRadius: '6px', flexShrink: 0
                }
            })
            : null;

        // Loading overlay
        var loadingEl = el('div', {
            className: 'naxoorbu-bump-loading',
            style: { display: loading ? 'flex' : 'none' }
        },
            el('div', { className: 'naxoorbu-bump-spinner' }),
            el('span', null, i18n.updating || 'Updating order...')
        );

        // Skin colors as CSS variables on the wrapper, like the classic checkout (used by Pro skins).
        var skinVars = { '--naxoorbu-header-color': bgColor, '--naxoorbu-header-text': txtColor, '--naxoorbu-highlight': bump.highlight_color || '#E15334' };

        // ── SKIN 2 layout ──
        if (layout === 'skin2') {
            return el('div', {
                className: 'naxoorbu-bump-wrap naxoorbu-skin-' + skin + (checked ? ' naxoorbu-bump-is-added' : '') + (showBadge ? ' naxoorbu-has-badge' : ''),
                style: skinVars,
                'data-product-id': product.id,
                'data-qty': product.qty,
                'data-bump-id': bump.id,
                'data-bump-name': bump.title || '',
                'data-name': product.name,
                'data-price': product.final_price
            },
                badgeEl,
                // Image + Description row
                (imgEl || product.description) ? el('div', {
                    style: { display: 'flex', gap: '14px', alignItems: 'flex-start', padding: (showBadge ? '30px' : '12px') + ' 16px 10px' }
                },
                    imgEl ? el('div', { style: { flexShrink: 0 } }, imgEl) : null,
                    product.description
                        ? el('div', { style: { flex: 1, minWidth: 0 }, className: 'naxoorbu-bump-description', dangerouslySetInnerHTML: { __html: product.description } })
                        : null
                ) : null,
                // CTA row
                el('div', {
                    style: {
                        borderTop: '1.5px dashed #2bbfbf', padding: '10px 14px',
                        display: 'flex', alignItems: 'center', gap: '8px', background: bgColor
                    }
                },
                    el('div', { className: 'naxoorbu-bump-arrow', style: { display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: '20px', height: '20px', minWidth: '20px', flexShrink: 0 } }, ArrowIcon()),
                    el('label', {
                        style: { display: 'flex', alignItems: 'center', gap: '8px', cursor: 'pointer', flex: 1, margin: 0 },
                        onClick: function (e) { e.preventDefault(); handleToggle(); }
                    },
                        el('input', { type: 'checkbox', className: 'naxoorbu-bump-checkbox', checked: checked, readOnly: true, disabled: blocked }),
                        el('span', { className: 'naxoorbu-bump-checkmark' }),
                        el('span', { style: { fontSize: '14px', fontWeight: 700, color: txtColor }, dangerouslySetInnerHTML: { __html: headline } })
                    ),
                    priceEl
                ),
                extrasEl,
                errorEl,
                loadingEl
            );
        }

        // ── SKIN 1 layout (default) ──
        return el('div', {
            className: 'naxoorbu-bump-wrap naxoorbu-skin-' + skin + (checked ? ' naxoorbu-bump-is-added' : '') + (showBadge ? ' naxoorbu-has-badge' : ''),
            style: skinVars,
            'data-product-id': product.id,
            'data-qty': product.qty,
            'data-bump-id': bump.id,
            'data-bump-name': bump.title || '',
            'data-name': product.name,
            'data-price': product.final_price
        },
            badgeEl,
            // Headline row
            el('div', {
                className: 'naxoorbu-bump-headline-row',
                style: {
                    display: 'flex', alignItems: 'center', flexWrap: 'nowrap', gap: '8px',
                    padding: (showBadge ? '28px' : '11px') + ' 12px 11px 12px',
                    background: bgColor, color: txtColor
                }
            },
                el('div', { className: 'naxoorbu-bump-arrow', style: { display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: '20px', height: '20px', minWidth: '20px', flexShrink: 0, alignSelf: 'center' } }, ArrowIcon()),
                el('label', {
                    className: 'naxoorbu-bump-check-label',
                    style: { display: 'inline-flex', alignItems: 'center', gap: '8px', flex: 1, minWidth: 0, cursor: 'pointer', margin: 0, padding: 0, fontWeight: 'normal' },
                    onClick: function (e) { e.preventDefault(); handleToggle(); }
                },
                    el('input', { type: 'checkbox', className: 'naxoorbu-bump-checkbox', checked: checked, readOnly: true, disabled: blocked }),
                    el('span', { className: 'naxoorbu-bump-checkmark' }),
                    el('span', { className: 'naxoorbu-bump-headline-text', dangerouslySetInnerHTML: { __html: headline } })
                ),
                priceEl
            ),
            // Body (description + image)
            (product.description || imgEl) ? el('div', { className: 'naxoorbu-bump-body' },
                imgEl
                    ? el('div', { style: { display: 'flex', gap: '12px', alignItems: 'flex-start', flexDirection: imgPos === 'right' ? 'row-reverse' : 'row' } },
                        imgEl,
                        product.description ? el('div', { className: 'naxoorbu-bump-description', style: { flex: 1 }, dangerouslySetInnerHTML: { __html: product.description } }) : null
                    )
                    : product.description ? el('div', { className: 'naxoorbu-bump-description', dangerouslySetInnerHTML: { __html: product.description } }) : null
            ) : null,
            extrasEl,
            errorEl,
            loadingEl
        );
    }

    /* ═══════════════════════════════════════════════
       Order Bump Container — renders all bumps
    ═══════════════════════════════════════════════ */
    // Whether the cart has loaded once (see OrderBumpBlockComponent).
    var cartLoaded = false;

    function OrderBumpBlockComponent(props) {
        // Inner blocks show only their own position; the order summary slot shows every bump.
        var position = props && props.position ? props.position : '';
        // 'checkout' or 'cart': only bumps set to show there (see Naxoorbu_Frontend::get_placements()).
        var placement = props && props.placement ? props.placement : 'checkout';

        var elements = [];

        // Bumps and products the shopper should see, decided on the server (trigger, schedule,
        // display rules, products already in the cart) and re-sent by the Store API with every
        // cart/address update. Returned as a string so the selector result stays referentially stable.
        var visibleKey = useSelect(function (select) {
            var store = select(CART_STORE);
            // Until the cart has first loaded it has no extension data: show nothing yet, not every
            // bump (which would flash bumps that are not offered, and count impressions for them).
            // Later reloads of the cart (e.g. after a bump is ticked) keep the bumps on screen.
            if (!cartLoaded) {
                if (store.hasFinishedResolution && !store.hasFinishedResolution('getCartData')) return 'loading';
                cartLoaded = true;
            }
            var data = store.getCartData();
            var ext  = data && data.extensions ? data.extensions[storeApiNamespace] : null;
            return ext && Array.isArray(ext.visible_products) ? JSON.stringify(ext.visible_products) : null;
        }, []);

        if (visibleKey === 'loading') {
            return el('div', { className: 'naxoorbu-blocks-checkout-wrap', style: { display: 'none' } });
        }

        // bump ID => offered product IDs (null = no Store API data).
        var visible = null;
        var live = {}; // bump ID => product ID => values that changed with the cart.
        if (visibleKey !== null) {
            visible = {};
            JSON.parse(visibleKey).forEach(function (entry) {
                visible[entry.bump_id] = entry.product_ids || [];
                live[entry.bump_id] = entry.live || {};
            });
        }

        bumps.forEach(function (bump) {
            // Without the Store API data (very old WooCommerce), fall back to showing all bumps.
            if (visible !== null && !visible[bump.id]) return;
            if (position && (bump.position || 'before_payment') !== position) return;
            if (placement === 'checkout' && showsInForm(bump) !== !!position) return;
            if ((bump.placements || ['checkout']).indexOf(placement) === -1) return;

            var offers = [];
            bump.products.forEach(function (product, idx) {
                if (visible !== null && visible[bump.id].indexOf(product.id) === -1) return;

                offers.push(
                    el(SingleProductBump, {
                        key: bump.id + '-' + idx,
                        bump: bump,
                        product: live[bump.id] && live[bump.id][product.id] ? Object.assign({}, product, live[bump.id][product.id]) : product,
                        placement: placement
                    })
                );
            });
            if (bump.test && offers.length) {
                elements.push(el('div', { key: bump.id + '-test', className: 'naxoorbu-test-label' }, i18n.testMode || 'Test mode'));
            }
            // Extensions can put the products of one bump in an element of their own, e.g. a slider
            // (PHP: naxoorbu_bump_html). Filter `naxoorbu.bumpGroup`: ( elements, { bump, placement } ).
            var group = wp.hooks && wp.hooks.applyFilters ? wp.hooks.applyFilters('naxoorbu.bumpGroup', offers, { bump: bump, placement: placement }) : offers;
            elements = elements.concat(group);
        });

        // Always render the wrapper, even when empty: frontend.js treats it as the signal
        // that React owns the bumps and the DOM fallback must stay out.
        return el('div', {
            className: 'naxoorbu-blocks-checkout-wrap',
            style: elements.length ? { margin: '16px 0' } : { display: 'none' }
        }, elements);
    }

    /* ═══════════════════════════════════════════════
       Register: inner blocks in the checkout form, or
       the order summary slot (default). The cart block's
       order summary always uses the slot.
    ═══════════════════════════════════════════════ */
    if (useInnerBlocks || hasCustomerPlace) {
        registerCheckoutBlock({
            metadata: {
                name: 'naxolabs-order-bump/order-bumps',
                parent: ['woocommerce/checkout-fields-block']
            },
            // data-position on the placeholder arrives as the position prop.
            component: function (props) {
                return el(OrderBumpBlockComponent, { position: props.position });
            }
        });
    }

    // The slot passes its context ('woocommerce/cart' or 'woocommerce/checkout') to its fills.
    function OrderMetaBumps(props) {
        var placement = props && props.context === 'woocommerce/cart' ? 'cart' : 'checkout';
        if (placement === 'checkout' && bumps.every(showsInForm)) return null;
        return el(OrderBumpBlockComponent, { placement: placement });
    }

    // Only where WooCommerce has the slot (inner blocks work without it).
    if (OrderMetaSlot) {
        registerPlugin('naxolabs-order-bump-blocks', {
            render: function () {
                return el(OrderMetaSlot, null,
                    el(OrderMetaBumps)
                );
            },
            scope: 'woocommerce-checkout',
        });
    }

})();
