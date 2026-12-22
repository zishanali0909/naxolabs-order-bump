/**
 * Skin gallery: shows the options of the skin dropdown as cards with pictures.
 *
 * The dropdown stays in the form and holds the value; it is only hidden. Extensions can add or
 * disable options at any time, the cards follow. If this script does not run, the dropdown is there.
 *
 * @since 1.3.0
 */
jQuery(function ($) {
    'use strict';

    var select = document.getElementById('naxoorbu-skin-select');
    if (!select) return;

    var skins = (window.naxoorbuAdmin && naxoorbuAdmin.skins) || {};
    var i18n  = (window.naxoorbuAdmin && naxoorbuAdmin.i18n) || {};
    var gallery = $('<div class="naxoorbu-skin-gallery" role="radiogroup">').attr('aria-label', i18n.skins || 'Skin')[0];

    function draw() {
        var hadFocus = gallery.contains(document.activeElement);
        gallery.textContent = '';
        Array.prototype.forEach.call(select.options, function (option) {
            var skin = skins[option.value] || {};
            var card = document.createElement('button');
            card.type = 'button';
            card.className = 'naxoorbu-skin-card';
            card.setAttribute('role', 'radio');
            card.setAttribute('aria-checked', option.selected ? 'true' : 'false');
            card.dataset.skin = option.value;
            card.tabIndex = option.selected ? 0 : -1;
            card.disabled = option.disabled;

            var picture = document.createElement('span');
            picture.className = 'naxoorbu-skin-card-picture';
            if (skin.thumb) {
                var img = document.createElement('img');
                img.src = skin.thumb;
                img.alt = '';
                picture.appendChild(img);
            }
            var label = document.createElement('span');
            label.className = 'naxoorbu-skin-card-label';
            label.textContent = option.textContent.trim();
            card.append(picture, label);
            gallery.appendChild(card);
        });
        if (hadFocus) focusSelected();
    }

    function focusSelected() {
        var card = gallery.querySelector('[aria-checked="true"]');
        if (card) card.focus();
    }

    function choose(value) {
        if (select.value === value) return;
        select.value = value;
        $(select).trigger('change'); // Free's and extensions' scripts listen to the dropdown.
    }

    gallery.addEventListener('click', function (e) {
        var card = e.target.closest('.naxoorbu-skin-card');
        if (card) choose(card.dataset.skin);
    });

    // Arrow keys move and choose, as in any group of radio buttons.
    gallery.addEventListener('keydown', function (e) {
        var step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
        if (!step) return;
        e.preventDefault();
        if (document.documentElement.dir === 'rtl' && e.key.match(/Left|Right/)) step = -step;
        var cards = Array.prototype.filter.call(gallery.children, function (card) { return !card.disabled; });
        var index = cards.indexOf(document.activeElement);
        choose(cards[(index + step + cards.length) % cards.length].dataset.skin);
        focusSelected();
    });

    $(select).on('change', draw);
    new MutationObserver(draw).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });

    draw();
    select.after(gallery);
    select.classList.add('naxoorbu-skin-select-hidden');
});
