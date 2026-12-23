jQuery(function ($) {

    var cartState = {}; // "bumpId:productId" => ticked
    var pending = {};
    var refocus = '';   // Bump to focus again after WooCommerce replaced it.

    function bumpKey($wrap) {
        return (parseInt($wrap.data('bump-id'), 10) || 0) + ':' + (parseInt($wrap.data('product-id'), 10) || 0);
    }

    // Bumps sent with a product form are not in the cart yet: the cart says nothing about them.
    function isFormBump($wrap) {
        return $wrap.closest('[data-naxoorbu-refresh]').data('naxoorbu-refresh') === 'form';
    }

    // What an extension lets the shopper choose in a bump: { args: { name: value }, qty: number },
    // kept on the bump's element as .data('naxoorbuChoice').
    function choice($wrap) {
        var chosen = $wrap.data('naxoorbuChoice') || {};
        return { qty: chosen.qty || parseInt($wrap.data('qty'), 10) || 1, args: chosen.args || null };
    }

    // Bumps inside a form marked data-naxoorbu-refresh="form" (e.g. Pro on the product page)
    // are not added on tick: they go with that form as naxoorbu_form_bumps[] = "bumpId:productId",
    // and what the shopper chose as naxoorbu_form_choices[bumpId:productId][...].
    function setFormBump($wrap, adding) {
        var key = bumpKey($wrap), $form = $wrap.closest('form'), chosen = $wrap.data('naxoorbuChoice') ? choice($wrap) : null;
        $form.find('input[data-naxoorbu-form-bump]').filter(function () { return $(this).attr('data-naxoorbu-form-bump') === key; }).remove();
        if (!adding) return;
        function add(name, value) {
            $('<input type="hidden">').attr({ name: name, 'data-naxoorbu-form-bump': key }).val(value).appendTo($form);
        }
        add('naxoorbu_form_bumps[]', key);
        if (chosen) {
            add('naxoorbu_form_choices[' + key + '][qty]', chosen.qty);
            $.each(chosen.args || {}, function (name, value) { add('naxoorbu_form_choices[' + key + '][args][' + name + ']', value); });
        }
    }

    function setTicked($wrap, ticked) {
        $wrap.toggleClass('naxoorbu-bump-is-added', ticked);
        $wrap.find('.naxoorbu-bump-checkbox').prop('checked', ticked);
    }

    // Tick exactly the bumps the server says are in the cart.
    function syncWithCart(items) {
        $('.naxoorbu-bump-wrap').each(function () {
            var $wrap = $(this), key = bumpKey($wrap);
            if (isFormBump($wrap) || pending[key]) return;
            cartState[key] = items.indexOf(key) !== -1;
            setTicked($wrap, cartState[key]);
        });
    }

    /* ═══════════════════════════════════════════════
       Read initial state (classic checkout; the block checkout uses blocks-checkout.js)
    ═══════════════════════════════════════════════ */
    $('.naxoorbu-bump-wrap').each(function () {
        var checked = $(this).find('.naxoorbu-bump-checkbox').is(':checked');
        cartState[bumpKey($(this))] = checked;
        if (checked) $(this).addClass('naxoorbu-bump-is-added');
    });

    /* ═══════════════════════════════════════════════
       CHECKBOX CHANGE
       - Disables checkbox during AJAX (prevents double-click)
       - Shows error state on failure
    ═══════════════════════════════════════════════ */
    $(document).on('change', '.naxoorbu-bump-checkbox', function () {
        var $cb = $(this);
        var $wrap = $cb.closest('.naxoorbu-bump-wrap');
        var adding = $cb.is(':checked');

        if (isFormBump($wrap)) {
            $wrap.toggleClass('naxoorbu-bump-is-added', adding);
            setFormBump($wrap, adding);
            return;
        }
        send($wrap, adding ? 'naxoorbu_add_to_cart' : 'naxoorbu_remove_from_cart', adding, !adding);
    });

    /* ═══════════════════════════════════════════════
       ANOTHER CHOICE in a bump: extensions trigger naxoorbu_bump_choice on the bump after they changed
       .data('naxoorbuChoice'), with what changed: "options" or "quantity". An added bump is updated.
    ═══════════════════════════════════════════════ */
    $(document).on('naxoorbu_bump_choice', '.naxoorbu-bump-wrap', function (e, what) {
        var $wrap = $(this);
        var ticked = $wrap.find('.naxoorbu-bump-checkbox').is(':checked');
        if (!ticked) return;
        if (isFormBump($wrap)) {
            setFormBump($wrap, true);
            return;
        }
        send($wrap, what === 'quantity' ? 'naxoorbu_update_quantity' : 'naxoorbu_add_to_cart', true, true);
    });

    /**
     * Send a change of one bump to the server.
     *
     * @param {jQuery}  $wrap  Bump.
     * @param {string}  action AJAX action.
     * @param {boolean} adding Whether the bump is in the cart afterwards.
     * @param {boolean} before Whether it was in the cart before, to go back to if it fails.
     */
    function send($wrap, action, adding, before) {
        var $cb = $wrap.find('.naxoorbu-bump-checkbox');
        var pid = parseInt($wrap.data('product-id'), 10);
        var key = bumpKey($wrap);
        var chosen = choice($wrap);
        var data = {
            action: action,
            product_id: pid,
            bump_id: $wrap.data('bump-id') || 0,
            qty: chosen.qty,
            nonce: naxoorbuFrontend.nonce
        };
        if (chosen.args && adding) data.args = chosen.args;

        // Abort previous request for this product
        if (pending[key]) {
            pending[key].abort();
            delete pending[key];
        }
        // Disabling the checkbox, and WooCommerce replacing it, both drop the focus.
        refocus = document.activeElement === $cb[0] || adding !== before ? key : '';

        // Disable checkbox during AJAX — prevent rapid double-clicks
        $cb.prop('disabled', true);
        $wrap.addClass('naxoorbu-bump-loading-state');

        // Instant visual feedback
        cartState[key] = adding;
        $wrap.toggleClass('naxoorbu-bump-is-added', adding);

        // Clear any previous error
        $wrap.find('.naxoorbu-bump-error').remove();

        // AJAX
        pending[key] = $.ajax({
            url: naxoorbuFrontend.ajaxUrl,
            method: 'POST',
            data: data,
            success: function (res) {
                delete pending[key];
                $cb.prop('disabled', false);
                $wrap.removeClass('naxoorbu-bump-loading-state');
                restoreFocus();

                if (res.success) {
                    if (res.data && res.data.in_cart) syncWithCart(res.data.in_cart);
                    refreshPage($wrap, adding, adding !== before);
                } else {
                    revertState($cb, $wrap, key, before);
                    showBumpError($wrap, res.data && res.data.message ? res.data.message : (naxoorbuFrontend.i18n.error || 'Something went wrong.'));
                }
            },
            error: function (xhr) {
                if (xhr.statusText === 'abort') return;
                delete pending[key];
                $cb.prop('disabled', false);
                $wrap.removeClass('naxoorbu-bump-loading-state');
                restoreFocus();
                revertState($cb, $wrap, key, before);
                showBumpError($wrap, naxoorbuFrontend.i18n.connectionError || 'Connection error. Please try again.');
            }
        });
    }

    /**
     * Refresh what shows the cart, with WooCommerce's own events, by the bump's container
     * (data-naxoorbu-refresh): the checkout (default), the cart page ("cart"), or the classic
     * mini-cart ("fragments"). Other containers handle it on the naxoorbu_bump_updated event.
     */
    function refreshPage($wrap, adding, toggled) {
        var mode = $wrap.closest('[data-naxoorbu-refresh]').data('naxoorbu-refresh') || 'checkout';
        if (mode === 'checkout') {
            $('body').trigger('update_checkout');
        } else if (mode === 'cart') {
            $(document.body).trigger('wc_update_cart');
        } else if (mode === 'fragments') {
            $(document.body).trigger('wc_fragment_refresh');
            // The block cart or checkout can be on the same page as the mini-cart.
            if (window.wp && wp.data && wp.data.select && wp.data.select('wc/store/cart')) {
                wp.data.dispatch('wc/store/cart').invalidateResolutionForStore();
            }
        }
        $(document.body).trigger('naxoorbu_bump_updated', [adding, $wrap]);
        if (!toggled) return; // Only its options or quantity changed.

        // Same event and detail as blocks-checkout.js, for other scripts (e.g. Pro's GA4 / Meta Pixel events).
        var places = { checkout: 'checkout', cart: 'cart', fragments: 'mini_cart', 'mini-cart': 'mini_cart' };
        document.body.dispatchEvent(new CustomEvent('naxoorbu_bump_toggled', {
            bubbles: true,
            detail: {
                added: adding,
                bumpId: parseInt($wrap.data('bump-id'), 10) || 0,
                bumpName: String($wrap.data('bump-name') || ''),
                productId: parseInt($wrap.data('product-id'), 10) || 0,
                name: String($wrap.data('name') || ''),
                price: parseFloat($wrap.data('price')) || 0,
                quantity: choice($wrap).qty,
                placement: places[mode] || mode
            }
        }));
    }

    /**
     * Put checkbox and visual state back on failure.
     */
    function revertState($cb, $wrap, key, before) {
        cartState[key] = before;
        $wrap.toggleClass('naxoorbu-bump-is-added', before);
        $cb.prop('checked', before);
        $wrap.trigger('naxoorbu_bump_failed');
    }

    /**
     * Show a brief error message inside the bump wrap.
     */
    function showBumpError($wrap, message) {
        var $err = $('<div class="naxoorbu-bump-error" role="alert">').text(message);
        $wrap.append($err);
        setTimeout(function () {
            $err.fadeOut(300, function () { $(this).remove(); });
        }, 3000);
    }

    /**
     * Give the focus back to the bump the shopper just ticked, unless they moved on.
     */
    function restoreFocus() {
        var active = document.activeElement;
        if (!refocus || (active && active !== document.body)) return;
        $('.naxoorbu-bump-wrap').each(function () {
            if (bumpKey($(this)) !== refocus) return;
            var cb = $(this).find('.naxoorbu-bump-checkbox')[0];
            if (cb && !cb.disabled) {
                cb.focus({ preventScroll: true });
                return false;
            }
        });
    }

    /* ═══════════════════════════════════════════════
       After WC refreshed the checkout, the server's markup decides what is ticked.
       Its checked attribute (defaultChecked) also holds when WC kept an element because
       its HTML did not change. Bumps printed elsewhere follow the last known cart.
    ═══════════════════════════════════════════════ */
    $(document.body).on('updated_checkout', function () {
        $('.naxoorbu-bump-wrap').each(function () {
            var $wrap = $(this), key = bumpKey($wrap);
            if (isFormBump($wrap) || pending[key]) return;
            var cb = $wrap.find('.naxoorbu-bump-checkbox')[0];
            if (cb && $wrap.closest('.naxoorbu-bumps-slot, .woocommerce-checkout-payment').length) {
                cartState[key] = cb.defaultChecked;
            }
            setTicked($wrap, !!cartState[key]);
        });
        restoreFocus();
        if (!Object.keys(pending).length) refocus = '';
    });

});
