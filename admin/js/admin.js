jQuery(function($) {

    var i18n = naxoorbuAdmin.i18n || {};

    // Text for HTML content and attribute values (quotes included): translations and product names are not markup.
    function escHtml(text) {
        return String(text == null ? '' : text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /* ═══════════════════════════════════════
       TABS
    ═══════════════════════════════════════ */
    $('.naxoorbu-tab').on('click', function(e) {
        e.preventDefault();
        var tab = $(this).data('tab');
        $('.naxoorbu-tab').removeClass('active');
        $(this).addClass('active');
        $('.naxoorbu-tab-content').hide();
        $('#tab-' + tab).show();
        $('input[name="active_tab"]').val(tab);
    });

    // On page load — show correct tab from URL
    (function() {
        var params = new URLSearchParams(window.location.search);
        var tab = params.get('tab') || 'design';
        $('.naxoorbu-tab').removeClass('active');
        $('.naxoorbu-tab[data-tab="' + tab + '"]').addClass('active');
        $('.naxoorbu-tab-content').hide();
        $('#tab-' + tab).show();
        $('input[name="active_tab"]').val(tab);
    })();

    /* ═══════════════════════════════════════
       STATUS TOGGLE (header)
    ═══════════════════════════════════════ */
    $('#naxoorbu-bump-status-top').on('change', function() {
        var isActive = $(this).is(':checked');
        $('#naxoorbu-status-field').val(isActive ? 'publish' : 'draft');
        $('#naxoorbu-test-mode').prop('hidden', isActive);
        $('#naxoorbu-status-label').text(isActive ? (naxoorbuAdmin.i18n.active || 'Active') : (naxoorbuAdmin.i18n.inactive || 'Inactive'));
    });

    /* ═══════════════════════════════════════
       BADGE TOGGLE — show/hide badge text
    ═══════════════════════════════════════ */
    $('#naxoorbu-show-badge-toggle').on('change', function() {
        var isOn = $(this).is(':checked');
        if (isOn) {
            $('#naxoorbu-badge-text-wrap').slideDown(200);
            // Show badge in preview
            var text = $('input[name="naxoorbu_settings[badge_text]"]').val() || 'Special Offer';
            $('#naxoorbu-preview-badge').text(text).fadeIn(200);
            $('#naxoorbu-preview-headline').css('padding-top', '18px');
        } else {
            $('#naxoorbu-badge-text-wrap').slideUp(200);
            // Hide badge in preview
            $('#naxoorbu-preview-badge').fadeOut(200);
            $('#naxoorbu-preview-headline').css('padding-top', '');
        }
    });

    // Badge text — live update in preview
    $('input[name="naxoorbu_settings[badge_text]"]').on('input', function() {
        var text = $(this).val() || 'Special Offer';
        $('#naxoorbu-preview-badge').text(text);
    });

    /* ═══════════════════════════════════════
       HEADLINE — live update in preview
    ═══════════════════════════════════════ */
    // As on the checkout, {{product_name}} shows the name of the product picked in the Design tab
    // (the first one by default), or a sample name while the bump has no products yet.
    function renderPreviewHeadline() {
        var text = $('input[name="naxoorbu_settings[headline]"]').val() || 'Yes! Add {{product_name}} to my order';
        var $active = $('.naxoorbu-desc-switch-btn.naxoorbu-switch-active');
        var name = $active.length ? ($active.attr('data-name') || $active.text().trim()) : (i18n.sampleName || 'Product name');
        var html = text.split('{{product_name}}').join(escHtml(name));
        $('#naxoorbu-preview-headline-text').html(html);
        $('#naxoorbu-preview-cta-row .naxoorbu-preview-cta-text').html(html); // Skin 2 CTA row
    }
    $('input[name="naxoorbu_settings[headline]"]').on('input', renderPreviewHeadline);

    // Colour of the <mark> words in the headline.
    $('#naxoorbu-highlight-color').on('input change', function() {
        var preview = document.getElementById('naxoorbu-preview-bump');
        if (preview) preview.style.setProperty('--naxoorbu-highlight', this.value);
    });

    /* ═══════════════════════════════════════
       IMAGE PREVIEW HELPER
       Uses CSS class for bulletproof visibility
       Tracks active product thumb for switching
    ═══════════════════════════════════════ */
    // Track the currently active product's thumbnail
    var activeProductThumb = naxoorbuAdmin.firstProductImg || '';
    // Initialize from the active switch button if available
    var $initBtn = $('.naxoorbu-desc-switch-btn.naxoorbu-switch-active');
    if ($initBtn.length && $initBtn.data('thumb')) {
        activeProductThumb = $initBtn.data('thumb');
    }

    function getPreviewImgSrc() {
        var type = $('#naxoorbu-img-type-val').val() || naxoorbuAdmin.imageType || 'product';
        if (type === 'custom') {
            return $('input[name="naxoorbu_settings[image_custom_url]"]').val() || naxoorbuAdmin.customImageUrl || '';
        }
        // Use active product's thumb
        if (activeProductThumb) return activeProductThumb;
        // Fallback: existing img src
        var existingSrc = $('#naxoorbu-preview-product-img').attr('src');
        if (existingSrc) return existingSrc;
        // Fallback: product row thumb
        var $thumb = $('.naxoorbu-product-row .naxoorbu-product-thumb').not('.naxoorbu-no-thumb').first();
        if ($thumb.length && $thumb.attr('src')) return $thumb.attr('src');
        return '';
    }

    function showPreviewImage() {
        var src = getPreviewImgSrc();
        var $img = $('#naxoorbu-preview-product-img');
        var $wrap = $('#naxoorbu-preview-img-wrap');
        if (src) {
            $img.attr('src', src);
            $wrap.addClass('naxoorbu-img-visible');
        }
    }

    function hidePreviewImage() {
        $('#naxoorbu-preview-img-wrap').removeClass('naxoorbu-img-visible');
    }

    /* ═══════════════════════════════════════
       PRODUCT IMAGE TOGGLE — live preview
    ═══════════════════════════════════════ */
    $('#naxoorbu-show-img-toggle').on('change', function() {
        if ($(this).is(':checked')) {
            $('#naxoorbu-img-options').slideDown(200);
            showPreviewImage();
        } else {
            $('#naxoorbu-img-options').slideUp(200);
            hidePreviewImage();
        }
    });

    // Image width — live update in preview
    $('input[name="naxoorbu_settings[image_width]"]').on('input', function() {
        var w = parseInt($(this).val()) || 96;
        $('#naxoorbu-preview-product-img').css({'width': w+'px', 'height': w+'px'});
    });

    // Image position — live update in preview
    $('select[name="naxoorbu_settings[image_position]"]').on('change', function() {
        var pos = $(this).val();
        var $img = $('#naxoorbu-preview-product-img');
        $img.css({ 'float': pos === 'right' ? 'right' : 'left', 'margin': pos === 'right' ? '0 0 6px 8px' : '0 8px 6px 0' });
    });

    /* ═══════════════════════════════════════
       IMAGE TYPE TOGGLE (Product / Custom)
    ═══════════════════════════════════════ */
    $(document).on('click', '.naxoorbu-imgtype-btn', function() {
        var type = $(this).data('type');
        $('#naxoorbu-img-type-val').val(type);
        $('.naxoorbu-imgtype-btn').removeClass('naxoorbu-switch-active');
        $(this).addClass('naxoorbu-switch-active');
        if (type === 'custom') {
            $('#naxoorbu-custom-img-wrap').show();
        } else {
            $('#naxoorbu-custom-img-wrap').hide();
        }
        if ($('#naxoorbu-show-img-toggle').is(':checked')) {
            showPreviewImage();
        }
    });

    // Custom image URL input — live update preview
    $(document).on('input', 'input[name="naxoorbu_settings[image_custom_url]"]', function() {
        if ($('#naxoorbu-show-img-toggle').is(':checked') && $('#naxoorbu-img-type-val').val() === 'custom') {
            showPreviewImage();
        }
    });

    /* ═══════════════════════════════════════
       SKIN PREVIEW UPDATE
    ═══════════════════════════════════════ */
    function obpGetColors(skin) {
        var map = {
            skin1: { bgId: '#naxoorbu-skin1-bg', textId: '#naxoorbu-skin1-text', bgDef: naxoorbuAdmin.skin1BgColor || '#FFFDE7', textDef: naxoorbuAdmin.skin1TextColor || '#155724' },
            skin2: { bgId: '#naxoorbu-skin2-bg', textId: '#naxoorbu-skin2-text', bgDef: naxoorbuAdmin.skin2BgColor || '#e8f7f9', textDef: naxoorbuAdmin.skin2TextColor || '#155724' },
            skin3: { bgId: '#naxoorbu-skin3-bg', textId: '#naxoorbu-skin3-text', bgDef: naxoorbuAdmin.skin3BgColor || '#eef4fe', textDef: naxoorbuAdmin.skin3TextColor || '#155724' }
        };
        var s = map[skin] || map.skin1;
        return {
            bg:   $(s.bgId).val()   || s.bgDef,
            text: $(s.textId).val() || s.textDef
        };
    }

    function naxoorbuUpdatePreviewColors(skin) {
        var c = obpGetColors(skin);
        var $headline = $('#naxoorbu-preview-headline')[0];
        var $desc     = $('#naxoorbu-preview-desc-area')[0];
        var $cta      = $('#naxoorbu-preview-cta-row')[0];
        if (!$headline) return;

        if (skin === 'skin2') {
            $headline.style.removeProperty('background');
            $headline.style.removeProperty('color');
            $desc.style.removeProperty('background');
            $desc.style.removeProperty('color');
            $cta.style.setProperty('background', c.bg, 'important');
            $cta.style.setProperty('color', c.text, 'important');
        } else {
            $headline.style.setProperty('background', c.bg, 'important');
            $headline.style.setProperty('color', c.text, 'important');
            $desc.style.removeProperty('background');
            $desc.style.removeProperty('color');
            $cta.style.removeProperty('background');
            $cta.style.removeProperty('color');
        }
    }

    function naxoorbuUpdatePreviewSkin(skin) {
        var preview = $('#naxoorbu-preview-bump')[0];
        if (!preview) return; // Only the edit screen has the preview; this script runs on every plugin screen.

        var info = (naxoorbuAdmin.skins || {})[skin];
        if (info && !info.available) skin = 'skin1'; // As the store shows it.

        $('[id^="naxoorbu-colors-"]').hide();
        $('#naxoorbu-colors-' + skin).css('display', 'flex');

        // Newer skins: the real bump. Skins 1 to 3 keep their own preview.
        var parts = isPartsSkin(skin);
        $(preview).toggle(!parts);
        $('#naxoorbu-preview-parts').prop('hidden', !parts);
        if (parts) {
            refreshPartsPreview();
            return;
        }

        preview.className = preview.className.replace(/naxoorbu-preview-(?!bump)\w+/g, '').trim();
        $(preview).addClass('naxoorbu-preview-' + skin);
        naxoorbuUpdatePreviewColors(skin);
    }

    /* ═══════════════════════════════════════
       PREVIEW OF THE NEWER SKINS
       The server prints the bump from the fields as they are now (nothing is saved).
    ═══════════════════════════════════════ */
    var previewTimer, previewRequest;

    function isPartsSkin(skin) {
        return ((naxoorbuAdmin.skins || {})[skin] || {}).layout === 'parts';
    }

    function refreshPartsPreview() {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(function() {
            var form = document.getElementById('naxoorbu-edit-form');
            if (!form) return;
            if (typeof tinyMCE !== 'undefined') tinyMCE.triggerSave();
            // Skins 1 to 3 only need the server when a text has price tags.
            var texts = $('[name="naxoorbu_settings[headline]"], [name="naxoorbu_settings[badge_text]"], .naxoorbu-desc-panel textarea').map(function() { return this.value; }).get().join(' ');
            if (!isPartsSkin($('select[name="naxoorbu_settings[skin]"]').val()) && !/\{\{(regular_)?price\}\}|\{\{savings/.test(texts)) return;

            var data = new FormData(form);
            data.set('action', 'naxoorbu_preview_bump');
            data.set('preview_product', $('.naxoorbu-desc-switch-btn.naxoorbu-switch-active').data('index') || 0);
            if (previewRequest) previewRequest.abort();
            previewRequest = $.ajax({ url: naxoorbuAdmin.ajaxUrl, method: 'POST', data: data, processData: false, contentType: false }).done(function(res) {
                if (!res || !res.success) return;
                if (res.data.html) {
                    $('#naxoorbu-preview-parts').html(res.data.html);
                } else {
                    $('#naxoorbu-preview-headline-text, #naxoorbu-preview-cta-row .naxoorbu-preview-cta-text').html(res.data.texts.headline);
                    $('#naxoorbu-preview-badge').text(res.data.texts.badge).toggle(res.data.texts.badge !== '');
                    if (res.data.texts.description) $('#naxoorbu-preview-desc-text').html(res.data.texts.description);
                }
            });
        }, 300);
    }

    $('#naxoorbu-edit-form').on('input change', ':input', function() {
        if (!$(this).closest('#naxoorbu-preview-parts').length) refreshPartsPreview();
    }).on('click', '.naxoorbu-desc-switch-btn, .naxoorbu-imgtype-btn, .naxoorbu-remove-product', refreshPartsPreview);

    // Tick the preview to see how the bump looks when added.
    $(document).on('change', '#naxoorbu-preview-parts .naxoorbu-bump-checkbox', function() {
        $(this).closest('.naxoorbu-bump-wrap').toggleClass('naxoorbu-bump-is-added', this.checked);
    });

    refreshPartsPreview(); // Fill in the price tags of a saved bump.

    // Init skin preview
    var initSkin = (typeof naxoorbuAdmin !== 'undefined' && naxoorbuAdmin.currentSkin) ? naxoorbuAdmin.currentSkin : ($('select[name="naxoorbu_settings[skin]"]').val() || 'skin1');
    naxoorbuUpdatePreviewSkin(initSkin);

    /* ═══════════════════════════════════════
       INIT: Sync preview with current states
       (runs once on page load)
    ═══════════════════════════════════════ */
    (function initPreviewSync() {
        // Badge sync
        if ($('#naxoorbu-show-badge-toggle').is(':checked')) {
            var badgeText = $('input[name="naxoorbu_settings[badge_text]"]').val() || 'Special Offer';
            $('#naxoorbu-preview-badge').text(badgeText).show();
            $('#naxoorbu-preview-headline').css('padding-top', '18px');
        } else {
            $('#naxoorbu-preview-badge').hide();
            $('#naxoorbu-preview-headline').css('padding-top', '');
        }

        // Image: PHP already set the naxoorbu-img-visible class — don't touch!
        // Only hide if toggle is OFF
        if (!$('#naxoorbu-show-img-toggle').is(':checked')) {
            hidePreviewImage();
        }
    })();

    // Skin dropdown change
    $('select[name="naxoorbu_settings[skin]"]').on('change', function() {
        var newSkin = $(this).val();
        naxoorbuUpdatePreviewSkin(newSkin);
        $(document).trigger('naxoorbu:skin-changed', [newSkin]);
    });

    // Live color change
    $('#naxoorbu-skin1-bg, #naxoorbu-skin1-text, #naxoorbu-skin2-bg, #naxoorbu-skin2-text').on('input', function() {
        naxoorbuUpdatePreviewColors($('select[name="naxoorbu_settings[skin]"]').val() || 'skin1');
    });

    /* ═══════════════════════════════════════
       TRIGGER TYPE (Rules tab)
    ═══════════════════════════════════════ */
    $('#naxoorbu-trigger-type').on('change', function() {
        $('.naxoorbu-rule-val').hide();
        var v = $(this).val();
        if (v !== 'all') $('#rule-' + v).show();
    });

    /* ═══════════════════════════════════════
       PRODUCT DESCRIPTION SWITCHER (Design tab)
       Clean JS — replaces massive inline onclick
    ═══════════════════════════════════════ */
    $(document).on('click', '.naxoorbu-desc-switch-btn', function(e) {
        e.preventDefault();
        var idx = parseInt($(this).data('index'), 10);

        // Toggle active button
        $('.naxoorbu-desc-switch-btn').removeClass('naxoorbu-switch-active');
        $(this).addClass('naxoorbu-switch-active');

        // Hide all panels, show selected
        $('.naxoorbu-desc-panel').each(function() {
            $(this).css({
                position: 'absolute', top: 0, left: 0,
                width: '1px', height: '1px',
                overflow: 'hidden', opacity: 0, pointerEvents: 'none'
            });
        });
        $('#naxoorbu-desc-panel-' + idx).css({
            display: 'block', position: 'relative',
            width: '', height: '', overflow: '', opacity: '', pointerEvents: ''
        });

        renderPreviewHeadline();

        // Update preview description
        var eid = 'naxoorbu_prod_editor_' + idx;
        setTimeout(function() { naxoorbuSyncDescToPreview(eid); }, 80);

        // Update preview image to this product's thumb
        var thumbUrl = $(this).data('thumb') || '';
        if (thumbUrl) {
            activeProductThumb = thumbUrl;
            if ($('#naxoorbu-show-img-toggle').is(':checked') && ($('#naxoorbu-img-type-val').val() || 'product') === 'product') {
                showPreviewImage();
            }
        }
    });

    /* ═══════════════════════════════════════
       PRODUCT SEARCH & ADD (Products tab)
    ═══════════════════════════════════════ */
    var searchTimer;

    // Show recent products on focus (click-to-browse).
    $('#naxoorbu-product-search').on('focus', function() {
        var q = $(this).val().trim();
        if (q.length < 2 && !$('#naxoorbu-product-results').hasClass('open')) {
            $.post(naxoorbuAdmin.ajaxUrl, { action: 'naxoorbu_search_products', q: '', context: 'offer', nonce: naxoorbuAdmin.nonce }, function(res) {
                if (!res.success || !res.data.length) return;
                var html = '';
                res.data.forEach(function(p) {
                    var img = p.thumb
                        ? '<img src="'+p.thumb+'">'
                        : '<div class="naxoorbu-product-item-noimg">📦</div>';
                    html += '<div class="naxoorbu-product-item" data-product="'+escHtml(JSON.stringify(p))+'">'+img
                        +'<div><div class="naxoorbu-product-item-name">'+escHtml(p.name)+'</div>'
                        +'<div class="naxoorbu-product-item-price">'+p.regular_html+' → '+p.price_html+'</div></div>'
                        +($('#naxoorbu-trigger-tags .naxoorbu-tag[data-id="'+p.id+'"]').length ? '<span class="naxoorbu-badge naxoorbu-badge-amber naxoorbu-badge-end">' + escHtml(i18n.inRules || 'Already in Rules') + '</span>' : '')
                        +'</div>';
                });
                $('#naxoorbu-product-results').html(html).addClass('open');
            });
        }
    }).on('keydown', function(e) {
        if (e.key === 'Escape') { $('#naxoorbu-product-results').removeClass('open').html(''); $(this).blur(); }
    });

    $('#naxoorbu-product-search').on('input', function() {
        clearTimeout(searchTimer);
        var q = $(this).val().trim();
        if (q.length < 2) {
            // Show recent products instead of empty
            $.post(naxoorbuAdmin.ajaxUrl, { action: 'naxoorbu_search_products', q: '', context: 'offer', nonce: naxoorbuAdmin.nonce }, function(res) {
                if (!res.success || !res.data.length) { $('#naxoorbu-product-results').removeClass('open').html(''); return; }
                var html = '';
                res.data.forEach(function(p) {
                    var img = p.thumb
                        ? '<img src="'+p.thumb+'">'
                        : '<div class="naxoorbu-product-item-noimg">📦</div>';
                    html += '<div class="naxoorbu-product-item" data-product="'+escHtml(JSON.stringify(p))+'">'+img
                        +'<div><div class="naxoorbu-product-item-name">'+escHtml(p.name)+'</div>'
                        +'<div class="naxoorbu-product-item-price">'+p.regular_html+' → '+p.price_html+'</div></div>'
                        +($('#naxoorbu-trigger-tags .naxoorbu-tag[data-id="'+p.id+'"]').length ? '<span class="naxoorbu-badge naxoorbu-badge-amber naxoorbu-badge-end">' + escHtml(i18n.inRules || 'Already in Rules') + '</span>' : '')
                        +'</div>';
                });
                $('#naxoorbu-product-results').html(html).addClass('open');
            });
            return;
        }
        searchTimer = setTimeout(function() {
            $.post(naxoorbuAdmin.ajaxUrl, { action: 'naxoorbu_search_products', q: q, context: 'offer', nonce: naxoorbuAdmin.nonce }, function(res) {
                if (!res.success || !res.data.length) {
                    $('#naxoorbu-product-results').html('<div style="padding:10px;color:#9CA3AF;font-size:13px;">' + (naxoorbuAdmin.i18n.noProducts || 'No products found.') + '</div>').addClass('open');
                    return;
                }
                var html = '';
                res.data.forEach(function(p) {
                    var img = p.thumb
                        ? '<img src="'+p.thumb+'">'
                        : '<div class="naxoorbu-product-item-noimg">📦</div>';
                    html += '<div class="naxoorbu-product-item" data-product="'+escHtml(JSON.stringify(p))+'">'+img
                        +'<div><div class="naxoorbu-product-item-name">'+escHtml(p.name)+'</div>'
                        +'<div class="naxoorbu-product-item-price">'+p.regular_html+' → '+p.price_html+'</div></div>'
                        +($('#naxoorbu-trigger-tags .naxoorbu-tag[data-id="'+p.id+'"]').length ? '<span class="naxoorbu-badge naxoorbu-badge-amber naxoorbu-badge-end">' + escHtml(i18n.inRules || 'Already in Rules') + '</span>' : '')
                        +'</div>';
                });
                $('#naxoorbu-product-results').html(html).addClass('open');
            }).fail(function() { $('#naxoorbu-product-results').html('<div style="padding:10px;color:#DC2626;font-size:13px;">' + escHtml(i18n.searchFailed || 'Search failed. Try again.') + '</div>').addClass('open'); });
        }, 200);
    });

    $(document).on('click', '#naxoorbu-product-results .naxoorbu-product-item', function() {
        var p = $(this).data('product');
        if ($('#naxoorbu-products-list .naxoorbu-product-row[data-product-id="'+p.id+'"]').length) {
            alert(p.name + ' ' + (naxoorbuAdmin.i18n.alreadyAdded || 'is already added.'));
            $('#naxoorbu-product-results').removeClass('open');
            $('#naxoorbu-product-search').val('');
            return;
        }
        // Check product limit per bump
        var maxProducts = parseInt(naxoorbuAdmin.maxProducts) || 2;
        if ($('#naxoorbu-products-list .naxoorbu-product-row').length >= maxProducts) {
            alert(naxoorbuAdmin.i18n.maxProductsMsg || 'Maximum ' + maxProducts + ' products per bump allowed.');
            $('#naxoorbu-product-results').removeClass('open');
            $('#naxoorbu-product-search').val('');
            return;
        }
        // Check product limit per bump
        var maxProducts = parseInt(naxoorbuAdmin.maxProducts) || 2;
        if ($('#naxoorbu-products-list .naxoorbu-product-row').length >= maxProducts) {
            alert(naxoorbuAdmin.i18n.maxProductsMsg || 'Maximum ' + maxProducts + ' products per bump allowed.');
            $('#naxoorbu-product-results').removeClass('open');
            $('#naxoorbu-product-search').val('');
            return;
        }
        addProductRow(p);
        $('#naxoorbu-product-results').removeClass('open');
        $('#naxoorbu-product-search').val('');
    });

    function addProductRow(p) {
        var i = $('#naxoorbu-products-list .naxoorbu-product-row').length;
        var prefix = 'naxoorbu_settings[products][' + i + ']';
        var thumb = p.thumb
            ? '<img src="'+p.thumb+'" class="naxoorbu-product-thumb">'
            : '<div class="naxoorbu-product-thumb naxoorbu-no-thumb">📦</div>';
        var stockClass = 'naxoorbu-badge-green';
        var stockText  = naxoorbuAdmin.i18n.inStock || 'in-stock';

        var html = '<div class="naxoorbu-product-row" data-product-id="'+p.id+'">'
            + '<div class="naxoorbu-product-row-header">'
            + '<span class="naxoorbu-drag-handle">⠿</span>'
            + thumb
            + '<div class="naxoorbu-product-row-info">'
            + '<strong>'+escHtml(p.name)+'</strong>'
            + '<span class="naxoorbu-muted">'+escHtml(i18n.regular || 'Regular: %s').replace('%s', p.regular_html)+' | '+escHtml(i18n.sale || 'Sale: %s').replace('%s', p.price_html)+'</span>'
            + '</div>'
            + '<div class="naxoorbu-product-row-controls">'
            + '<input type="number" name="'+prefix+'[discount]" value="0" class="naxoorbu-input naxoorbu-input-sm" min="0" step="0.01" style="width:70px" placeholder="0">'
            + '<select name="'+prefix+'[discount_type]" class="naxoorbu-select naxoorbu-select-sm">'
            + '<option value="percentage">'+escHtml(i18n.percentSale || '% Sale')+'</option><option value="flat">'+escHtml(i18n.flat || 'Flat')+'</option></select>'
            + '<input type="number" name="'+prefix+'[qty]" value="1" class="naxoorbu-input naxoorbu-input-sm" min="1" max="99" style="width:52px">'
            + '<span class="naxoorbu-badge '+stockClass+'" style="white-space:nowrap">'+stockText+'</span>'
            + '<button type="button" class="naxoorbu-remove-product naxoorbu-btn-icon" data-id="'+escHtml(p.id)+'" title="'+escHtml(i18n.remove || 'Remove')+'">🗑️</button>'
            + '</div>'
            + '<input type="hidden" name="'+prefix+'[id]" value="'+p.id+'">'
            + '</div>'
            + '</div>';

        $('#naxoorbu-products-list').append(html);
        $('#naxoorbu-no-products-msg').hide();
        reindexProducts();
        syncDesignTabProducts();
        naxoorbuUpdateOverlapBadges();
        showNotice(naxoorbuAdmin.i18n.productAdded || 'Product added!', 'info');
        $(document).trigger('naxoorbu_product_added', [p]); // For extensions.
    }

    /* ── REMOVE PRODUCT ── */
    $(document).on('click', '.naxoorbu-remove-product', function() {
        $(this).closest('.naxoorbu-product-row').remove();
        naxoorbuUpdateOverlapBadges();
        reindexProducts();
        syncDesignTabProducts();
        if ($('#naxoorbu-products-list .naxoorbu-product-row').length === 0)
            $('#naxoorbu-no-products-msg').show();
    });

    function reindexProducts() {
        $('#naxoorbu-products-list .naxoorbu-product-row').each(function(i) {
            $(this).find('input, select').each(function() {
                var n = $(this).attr('name');
                if (n) $(this).attr('name', n.replace(/\[products\]\[\d+\]/, '[products][' + i + ']'));
            });
        });
    }

    /* ═══════════════════════════════════════
       DRAG & DROP PRODUCT REORDER
    ═══════════════════════════════════════ */
    if ($.fn.sortable) {
        $('#naxoorbu-products-list').sortable({
            handle: '.naxoorbu-drag-handle',
            placeholder: 'naxoorbu-sortable-placeholder',
            opacity: 0.7,
            tolerance: 'pointer',
            update: function() {
                reindexProducts();
            }
        });
    }

    /* ═══════════════════════════════════════
       TRIGGER PRODUCT SEARCH
    ═══════════════════════════════════════ */
    var tTimer;
    // Show recent products on focus for trigger search too.
    $('#naxoorbu-trigger-search').on('focus', function() {
        var q = $(this).val().trim();
        if (q.length < 2 && !$('#naxoorbu-trigger-results').hasClass('open')) {
            $.post(naxoorbuAdmin.ajaxUrl, { action: 'naxoorbu_search_products', q: '', nonce: naxoorbuAdmin.nonce }, function(res) {
                if (!res.success || !res.data.length) return;
                var html = '';
                res.data.forEach(function(p) {
                    var tImg = p.thumb ? '<img src="'+p.thumb+'">' : '<div class="naxoorbu-product-item-noimg">📦</div>';
                    html += '<div class="naxoorbu-product-item" data-id="'+escHtml(p.id)+'" data-name="'+escHtml(p.name)+'">'+tImg
                        +'<div><div class="naxoorbu-product-item-name">'+escHtml(p.name)+'</div>'
                        +'<div class="naxoorbu-product-item-price">'+p.regular_html+' → '+p.price_html+'</div></div>'
                        +($('#naxoorbu-products-list .naxoorbu-product-row[data-product-id="'+p.id+'"]').length ? '<span class="naxoorbu-badge naxoorbu-badge-amber naxoorbu-badge-end">' + escHtml(i18n.inProducts || 'Already in Products') + '</span>' : '')
                        +'</div>';
                });
                $('#naxoorbu-trigger-results').html(html).addClass('open');
            });
        }
    }).on('keydown', function(e) {
        if (e.key === 'Escape') { $('#naxoorbu-trigger-results').removeClass('open').html(''); $(this).blur(); }
    });

    $('#naxoorbu-trigger-search').on('input', function() {
        clearTimeout(tTimer);
        var q = $(this).val().trim();
        if (q.length < 2) {
            $.post(naxoorbuAdmin.ajaxUrl, { action: 'naxoorbu_search_products', q: '', nonce: naxoorbuAdmin.nonce }, function(res) {
                if (!res.success || !res.data.length) { $('#naxoorbu-trigger-results').removeClass('open').html(''); return; }
                var html = '';
                res.data.forEach(function(p) {
                    var tImg = p.thumb ? '<img src="'+p.thumb+'">' : '<div class="naxoorbu-product-item-noimg">📦</div>';
                    html += '<div class="naxoorbu-product-item" data-id="'+escHtml(p.id)+'" data-name="'+escHtml(p.name)+'">'+tImg
                        +'<div><div class="naxoorbu-product-item-name">'+escHtml(p.name)+'</div>'
                        +'<div class="naxoorbu-product-item-price">'+p.regular_html+' → '+p.price_html+'</div></div>'
                        +($('#naxoorbu-products-list .naxoorbu-product-row[data-product-id="'+p.id+'"]').length ? '<span class="naxoorbu-badge naxoorbu-badge-amber naxoorbu-badge-end">' + escHtml(i18n.inProducts || 'Already in Products') + '</span>' : '')
                        +'</div>';
                });
                $('#naxoorbu-trigger-results').html(html).addClass('open');
            });
            return;
        }
        tTimer = setTimeout(function() {
            $.post(naxoorbuAdmin.ajaxUrl, { action: 'naxoorbu_search_products', q: q, nonce: naxoorbuAdmin.nonce }, function(res) {
                if (!res.success || !res.data.length) { $('#naxoorbu-trigger-results').removeClass('open'); return; }
                var html = '';
                res.data.forEach(function(p) {
                    var tImg = p.thumb ? '<img src="'+p.thumb+'">' : '<div class="naxoorbu-product-item-noimg">📦</div>';
                    html += '<div class="naxoorbu-product-item" data-id="'+escHtml(p.id)+'" data-name="'+escHtml(p.name)+'">'+tImg
                        +'<div><div class="naxoorbu-product-item-name">'+escHtml(p.name)+'</div>'
                        +'<div class="naxoorbu-product-item-price">'+p.regular_html+' → '+p.price_html+'</div></div>'
                        +($('#naxoorbu-products-list .naxoorbu-product-row[data-product-id="'+p.id+'"]').length ? '<span class="naxoorbu-badge naxoorbu-badge-amber naxoorbu-badge-end">' + escHtml(i18n.inProducts || 'Already in Products') + '</span>' : '')
                        +'</div>';
                });
                $('#naxoorbu-trigger-results').html(html).addClass('open');
            });
        }, 200);
    });

    $(document).on('click', '#naxoorbu-trigger-results .naxoorbu-product-item', function() {
        var id = $(this).data('id'), name = $(this).data('name');
        if ($('#naxoorbu-trigger-tags .naxoorbu-tag[data-id="'+id+'"]').length) {
            alert(name + ' ' + (naxoorbuAdmin.i18n.alreadyAdded || 'is already added.'));
            $('#naxoorbu-trigger-results').removeClass('open');
            $('#naxoorbu-trigger-search').val('');
            return;
        }
        $('#naxoorbu-trigger-tags').append(
            '<span class="naxoorbu-tag" data-id="'+escHtml(id)+'">'+escHtml(name)
            +'<input type="hidden" name="naxoorbu_settings[trigger_products][]" value="'+escHtml(id)+'">'
            +'<button type="button" class="naxoorbu-tag-remove">×</button></span>'
        );
        $('#naxoorbu-trigger-results').removeClass('open');
        $('#naxoorbu-trigger-search').val('');
        naxoorbuUpdateOverlapBadges();
    });

    $(document).on('click', '.naxoorbu-tag-remove', function() { $(this).closest('.naxoorbu-tag').remove(); naxoorbuUpdateOverlapBadges(); });

    // Close dropdowns on outside click
    $(document).on('click', function(e) {
        if (!$(e.target).closest('.naxoorbu-add-product-row, #naxoorbu-trigger-search').length)
            $('.naxoorbu-product-dropdown').removeClass('open');
    });

    /* ═══════════════════════════════════════
       DASHBOARD: STATUS TOGGLE
    ═══════════════════════════════════════ */
    $(document).on('change', '.naxoorbu-status-toggle', function() {
        var $t = $(this), id = $t.data('id');
        $t.prop('disabled', true);
        $.post(naxoorbuAdmin.ajaxUrl, { action: 'naxoorbu_toggle_bump', id: id, nonce: naxoorbuAdmin.nonce }, function(res) {
            if (!res.success) { $t.prop('checked', !$t.prop('checked')); alert(naxoorbuAdmin.i18n.error || 'Error.'); }
        }).fail(function() {
            $t.prop('checked', !$t.prop('checked'));
            alert(naxoorbuAdmin.i18n.error || 'Error. Please try again.');
        }).always(function() {
            $t.prop('disabled', false);
            // Toggle is an AJAX action, not a form edit — clear dirty flags.
            obpClearDirtyFlags();
        });
    });

    /* ═══════════════════════════════════════
       DASHBOARD: DELETE
    ═══════════════════════════════════════ */
    $(document).on('click', '.naxoorbu-action-delete', function(e) {
        e.preventDefault();
        if (!confirm(naxoorbuAdmin.i18n.deleteConfirm || 'Delete this Order Bump?')) return;
        var id = $(this).data('id'), nonce = $(this).data('nonce');
        var $btn = $(this);
        $btn.text(i18n.deleting || 'Deleting…').css('pointer-events', 'none');
        $.post(naxoorbuAdmin.ajaxUrl, { action: 'naxoorbu_delete_bump', id: id, nonce: nonce }, function(res) {
            if (res.success) window.location = naxoorbuAdmin.ajaxUrl.replace('admin-ajax.php', '') + 'admin.php?page=naxolabs-order-bump&deleted=1';
            else { alert(naxoorbuAdmin.i18n.errorDeleting || 'Error deleting.'); $btn.text(i18n.delete || 'Delete').css('pointer-events', ''); }
        }).fail(function() {
            alert(naxoorbuAdmin.i18n.error || 'Error. Please try again.');
            $btn.text(i18n.delete || 'Delete').css('pointer-events', '');
        });
    });

    /* ═══════════════════════════════════════
       MEDIA LIBRARY — Custom Image Select
    ═══════════════════════════════════════ */
    $('#naxoorbu-select-img-btn').on('click', function(e) {
        e.preventDefault();
        var frame = wp.media({ title: 'Select Image', multiple: false, library: { type: 'image' } });
        frame.on('select', function() {
            var url = frame.state().get('selection').first().toJSON().url;
            $('#naxoorbu-custom-img-url').val(url).trigger('input');
        });
        frame.open();
    });

    /* ==========================================
       LIVE SYNC: Products tab -> Design tab
    ========================================== */
    function syncDesignTabProducts() {
        var products = [];
        $('#naxoorbu-products-list .naxoorbu-product-row').each(function(i) {
            var name = $(this).find('.naxoorbu-product-row-info strong').text();
            var thumb = $(this).find('.naxoorbu-product-thumb').attr('src') || '';
            var id = $(this).data('product-id');
            products.push({ idx: i, name: name, thumb: thumb, id: id });
        });

        var $descCard = $('#naxoorbu-design-desc-card .naxoorbu-card-body');
        var $switcherWrap = $descCard.find('.naxoorbu-desc-switcher-wrap');

        if (products.length === 0) {
            $switcherWrap.hide();
            $descCard.find('.naxoorbu-desc-panel').hide();
            $descCard.find('.naxoorbu-help').hide();
            if (!$descCard.find('.naxoorbu-no-prod-hint').length) {
                $descCard.append('<p class="naxoorbu-help naxoorbu-no-prod-hint" style="padding:12px 0;text-align:center;">' + escHtml(i18n.addProductsFirst || 'First add products in the %1$sProducts tab%2$s.').replace('%1$s', '<strong>').replace('%2$s', '</strong>') + '</p>');
            }
            $descCard.find('.naxoorbu-no-prod-hint').show();
            renderPreviewHeadline();
            return;
        }

        $descCard.find('.naxoorbu-no-prod-hint').remove();

        if (!$switcherWrap.length) {
            $descCard.html('');
            $descCard.append('<div class="naxoorbu-desc-switcher-wrap"></div>');
            $descCard.append('<div class="naxoorbu-desc-editors-wrap" style="position:relative;"></div>');
            $descCard.append($('<p class="naxoorbu-help">').text(i18n.descriptionHelp || 'Use short promotional text. HTML supported: <b>, <i>, <ul>, <li> etc.'));
            $switcherWrap = $descCard.find('.naxoorbu-desc-switcher-wrap');
        }

        $switcherWrap.empty();
        products.forEach(function(p, idx) {
            var shortName = p.name.length > 40 ? p.name.substring(0, 40) + '...' : p.name;
            var activeClass = idx === 0 ? ' naxoorbu-switch-active' : '';
            $switcherWrap.append('<button type="button" class="naxoorbu-desc-switch-btn' + activeClass + '" data-index="' + idx + '" data-name="' + escHtml(p.name) + '" id="naxoorbu-swbtn-' + idx + '">' + escHtml(shortName) + '</button>');
        });
        $switcherWrap.show();
        renderPreviewHeadline();

        var $editorsWrap = $descCard.find('.naxoorbu-desc-editors-wrap');
        if (!$editorsWrap.length) {
            $switcherWrap.after('<div class="naxoorbu-desc-editors-wrap" style="position:relative;"></div>');
            $editorsWrap = $descCard.find('.naxoorbu-desc-editors-wrap');
        }

        products.forEach(function(p, idx) {
            var panelId = 'naxoorbu-desc-panel-' + idx;
            var editorId = 'naxoorbu_prod_editor_' + idx;
            if (!$('#' + panelId).length) {
                var display = idx === 0 ? 'display:block;' : 'display:none;';
                $editorsWrap.append('<div id="' + panelId + '" class="naxoorbu-desc-panel" style="' + display + '"><textarea id="' + editorId + '" name="naxoorbu_settings[products][' + idx + '][description]" rows="8" style="width:100%;min-height:180px;"></textarea></div>');

                document.getElementById(editorId).value = naxoorbuAdmin.offerDescription || ''; // Text of the ready-made offer.

                // Initialize TinyMCE on the new textarea
                if (typeof wp !== 'undefined' && wp.editor) {
                    wp.editor.initialize(editorId, {
                        tinymce: {
                            wpautop: true,
                            toolbar1: 'formatselect,fontsizeselect,|,bold,italic,underline,strikethrough,|,forecolor,backcolor,|,alignleft,aligncenter,alignright,|,bullist,numlist,|,link,unlink,|,removeformat',
                            plugins: 'textcolor,lists,link',
                            block_formats: 'Paragraph=p;Heading 3=h3;Heading 4=h4;Heading 5=h5',
                            fontsize_formats: '12px 13px 14px 16px 18px 20px 24px',
                            toolbar2: '',
                            height: 220
                        },
                        quicktags: true,
                        mediaButtons: false
                    });

                    // Bind live preview sync
                    setTimeout(function() {
                        if (typeof tinyMCE !== 'undefined' && tinyMCE.get(editorId)) {
                            var editor = tinyMCE.get(editorId);
                            editor.on('keyup change input NodeChange', function() {
                                var panelIdx = editorId.replace('naxoorbu_prod_editor_', '');
                                var panel = document.getElementById('naxoorbu-desc-panel-' + panelIdx);
                                if (panel && panel.style.display !== 'none') {
                                    naxoorbuSyncDescToPreview(editorId);
                                }
                            });
                            editor.isNotDirty = true;
                        }
                    }, 500);
                }
            }
        });

        // Remove extra panels for deleted products
        $descCard.find('.naxoorbu-desc-panel').each(function() {
            var panelIdx = parseInt($(this).attr('id').replace('naxoorbu-desc-panel-', ''));
            if (panelIdx >= products.length) {
                var editorId = 'naxoorbu_prod_editor_' + panelIdx;
                if (typeof wp !== 'undefined' && wp.editor) {
                    wp.editor.remove(editorId);
                }
                $(this).remove();
            }
        });

        $descCard.find('.naxoorbu-help').not('.naxoorbu-no-prod-hint').show();
    }
    /* ═══════════════════════════════════════
       TINYMCE LIVE PREVIEW
    ═══════════════════════════════════════ */
    function naxoorbuSyncDescToPreview(editorId) {
        refreshPartsPreview();
        var descTextEl = document.getElementById('naxoorbu-preview-desc-text');
        if (!descTextEl) return;
        var content = '';
        if (typeof tinyMCE !== 'undefined' && tinyMCE.get(editorId)) {
            content = tinyMCE.get(editorId).getContent();
        } else {
            var ta = document.getElementById(editorId);
            if (ta) content = ta.value;
        }
        descTextEl.innerHTML = content || '<em style="color:#9CA3AF">' + (naxoorbuAdmin.i18n.noDescription || 'No description set.') + '</em>';
    }

    // Also sync on textarea change (Code view)
    $(document).on('input change', 'textarea[id^="naxoorbu_prod_editor_"]', function() {
        naxoorbuSyncDescToPreview(this.id);
    });

    function obpBindTinyMCELive() {
        if (typeof tinyMCE === 'undefined') {
            setTimeout(obpBindTinyMCELive, 300);
            return;
        }

        tinyMCE.on('AddEditor', function(e) {
            var editor = e.editor;
            var eid = editor.id;
            if (eid.indexOf('naxoorbu_prod_editor_') !== 0) return;

            editor.on('keyup change input NodeChange', function() {
                var panelIdx = eid.replace('naxoorbu_prod_editor_', '');
                var panel = document.getElementById('naxoorbu-desc-panel-' + panelIdx);
                if (!panel) return;
                var style = window.getComputedStyle(panel);
                var isVisible = (style.display !== 'none' && style.opacity !== '0' && panel.offsetWidth > 1);
                if (isVisible) naxoorbuSyncDescToPreview(eid);
            });
        });

        if (tinyMCE.editors && tinyMCE.editors.length) {
            tinyMCE.editors.forEach(function(editor) {
                var eid = editor.id;
                if (eid.indexOf('naxoorbu_prod_editor_') !== 0) return;
                editor.on('keyup change input NodeChange', function() {
                    var panelIdx = eid.replace('naxoorbu_prod_editor_', '');
                    var panel = document.getElementById('naxoorbu-desc-panel-' + panelIdx);
                    if (!panel) return;
                    var style = window.getComputedStyle(panel);
                    var isVisible = (style.display !== 'none' && style.opacity !== '0' && panel.offsetWidth > 1);
                    if (isVisible) naxoorbuSyncDescToPreview(eid);
                });
            });
        }
    }

    obpBindTinyMCELive();

    // ─── Cross-tab overlap badges + notice bar (unified) ───
    function naxoorbuUpdateOverlapBadges() {
        // Get IDs from Products tab
        var productIds = [];
        $('#naxoorbu-products-list .naxoorbu-product-row').each(function() {
            productIds.push(String($(this).data('product-id')));
        });
        // Get IDs from Rules tab
        var triggerIds = [];
        $('#naxoorbu-trigger-tags .naxoorbu-tag').each(function() {
            triggerIds.push(String($(this).data('id')));
        });

        // Products tab: add/remove overlap warning
        $('#naxoorbu-products-list .naxoorbu-product-row').each(function() {
            var pid = String($(this).data('product-id'));
            $(this).find('.naxoorbu-overlap-warn').remove();
            if (triggerIds.indexOf(pid) !== -1) {
                $(this).append(
                    '<div class="naxoorbu-overlap-warn">' +
                    '<span class="naxoorbu-warn-icon">⚠️</span> ' +
                    'Also in Rules — this product is both a bump offer and a trigger condition.' +
                    '</div>'
                );
            }
        });

        // Rules tab: add/remove overlap on trigger tags
        $('#naxoorbu-trigger-tags .naxoorbu-tag').each(function() {
            var tid = String($(this).data('id'));
            $(this).removeClass('naxoorbu-tag-warn');
            $(this).find('.naxoorbu-overlap-badge').remove();
            if (productIds.indexOf(tid) !== -1) {
                $(this).addClass('naxoorbu-tag-warn');
                $(this).find('.naxoorbu-tag-remove').before(
                    '<span class="naxoorbu-overlap-badge naxoorbu-badge naxoorbu-badge-amber">' + escHtml(i18n.alsoInProducts || 'Also in Products') + '</span>'
                );
            }
        });

        // Page-level notice bar
        var overlap = productIds.filter(function(id) { return triggerIds.indexOf(id) > -1; });
        $('.naxoorbu-overlap-page-warn').remove();
        if (overlap.length > 0) {
            var msg = '<div class="naxoorbu-overlap-page-warn">' +
                      '<span class="naxoorbu-warn-icon">⚠️</span> <strong>' + escHtml(i18n.overlapTitle || 'Overlap detected:') + '</strong> ' +
                      escHtml(i18n.overlapText || 'Some products are added in both Products and Rules sections. This may cause the bump to show a product the customer already has in cart.') +
                      '<button type="button" class="naxoorbu-overlap-dismiss" aria-label="' + escHtml(i18n.dismiss || 'Dismiss') + '">✕</button>' +
                      '</div>';
            $('.naxoorbu-name-bar').after(msg);
        }
    }

    // Run on page load
    naxoorbuUpdateOverlapBadges();


        // Prevent false "unsaved changes" popup
    function obpClearDirtyFlags() {
        if (typeof tinyMCE !== 'undefined' && tinyMCE.editors) {
            tinyMCE.editors.forEach(function(editor) {
                editor.isNotDirty = true;
            });
        }
        $(window).off('beforeunload');
        window.onbeforeunload = null;
    }
    // Clear on page load (TinyMCE init can set dirty flags).
    setTimeout(obpClearDirtyFlags, 500);
    setTimeout(obpClearDirtyFlags, 1500);
    // Clear on form submit (also fired by the header Save button, which targets the form).
    $('#naxoorbu-edit-form').on('submit', function() {
        obpClearDirtyFlags();
    });

    $(document).on('click', '.naxoorbu-overlap-dismiss', function() {
        $('.naxoorbu-overlap-page-warn').slideUp(200, function() { $(this).remove(); });
    });

    /* ═══════════════════════════════════════
       NOTICE HELPER
    ═══════════════════════════════════════ */
    function showNotice(msg, type) {
        var cls = type === 'info' ? 'naxoorbu-notice-info' : 'naxoorbu-notice-success';
        var $n = $('<div class="naxoorbu-notice '+cls+'">'+msg+'</div>');
        $('.naxoorbu-name-bar').before($n);
        setTimeout(function() { $n.fadeOut(400, function() { $(this).remove(); }); }, 3000);
    }



    /* ===== Category Multi-Select Dropdown ===== */
    (function() {
        var $toggle = $('#naxoorbu-cat-toggle');
        var $dropdown = $('#naxoorbu-cat-dropdown');
        var $tags = $('#naxoorbu-cat-tags');
        var $search = $('#naxoorbu-cat-search');

        if (!$toggle.length) return;

        // Toggle dropdown
        $toggle.on('click', function() {
            var isOpen = $dropdown.is(':visible');
            $dropdown.toggle(!isOpen);
            $toggle.toggleClass('naxoorbu-cat-open', !isOpen);
            if (!isOpen) $search.val('').trigger('input').focus();
        });

        // Close on outside click
        $(document).on('click', function(e) {
            if (!$(e.target).closest('.naxoorbu-cat-select-wrap').length) {
                $dropdown.hide();
                $toggle.removeClass('naxoorbu-cat-open');
            }
        });

        // Search filter
        $search.on('input', function() {
            var q = $(this).val().toLowerCase();
            $dropdown.find('.naxoorbu-cat-item').each(function() {
                var text = $(this).text().toLowerCase();
                $(this).toggle(text.indexOf(q) > -1);
            });
        });

        // Checkbox change — add/remove tag
        $dropdown.on('change', 'input[type="checkbox"]', function() {
            var $cb = $(this);
            var id = $cb.val();
            var name = $cb.closest('.naxoorbu-cat-item').text().trim();

            if ($cb.is(':checked')) {
                // Add tag
                var tag = '<span class="naxoorbu-cat-tag" data-id="' + escHtml(id) + '">' +
                          escHtml(name) +
                          '<button type="button" class="naxoorbu-cat-tag-remove">&times;</button>' +
                          '</span>';
                $tags.append(tag);
            } else {
                // Remove tag
                $tags.find('.naxoorbu-cat-tag[data-id="' + id + '"]').remove();
            }
            updatePlaceholder();
        });

        // Remove tag click
        $tags.on('click', '.naxoorbu-cat-tag-remove', function() {
            var $tag = $(this).closest('.naxoorbu-cat-tag');
            var id = $tag.data('id');
            // Uncheck checkbox
            $dropdown.find('input[value="' + id + '"]').prop('checked', false);
            $tag.remove();
            updatePlaceholder();
        });

        function updatePlaceholder() {
            var count = $tags.find('.naxoorbu-cat-tag').length;
            if (count > 0) {
                $toggle.find('.naxoorbu-cat-placeholder').text(count + ' ' + (count === 1 ? 'category' : 'categories') + ' selected');
            } else {
                $toggle.find('.naxoorbu-cat-placeholder').text('Select categories...');
            }
        }
        updatePlaceholder();
    })();



    /* ===== Overlap Warning: Bump Products vs Trigger Products ===== */

});
