/**
 * Draws bumps with frontend/js/blocks-checkout.js and compares the result with a saved file, so
 * that a skin on live stores cannot change by accident. Needs only Node.
 *
 * node tests/js/blocks-snapshot.js <bump data .json> <expected .html>
 *
 * The expected file is written only when it does not exist and NAXO_WRITE_FIXTURES=1. If the
 * comparison fails, the script changed what live stores show: fix the script, not the file.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const [dataFile, expectedFile] = process.argv.slice(2);
const script = fs.readFileSync(path.join(__dirname, '../../frontend/js/blocks-checkout.js'), 'utf8');
const NAMESPACE = 'naxolabs-order-bump';
const UNITLESS = ['flex', 'opacity', 'fontWeight', 'flexShrink', 'flexGrow', 'order', 'zIndex', 'lineHeight'];

/** Stand-in for the few parts of React the script uses. */
let hooks, cursor, changed;
const createElement = (type, props, ...children) => ({ type, props: { ...(props || {}), children } });
const useState = (initial) => {
    const list = hooks, i = cursor++;
    if (!(i in list)) list[i] = initial;
    return [list[i], (value) => { if (list[i] !== value) { list[i] = value; changed = true; } }];
};
const useEffect = (effect, deps) => {
    const list = hooks, i = cursor++;
    const key = JSON.stringify(deps);
    if (list[i] !== key) { list[i] = key; list.effects.push(effect); }
};

function style(value) {
    return Object.entries(value).map(([name, v]) => {
        const css = name.startsWith('--') ? name : name.replace(/[A-Z]/g, (c) => '-' + c.toLowerCase());
        return css + ':' + (typeof v === 'number' && v !== 0 && !UNITLESS.includes(name) ? v + 'px' : v);
    }).join(';');
}

function draw(node, depth, lines, clicks) {
    const indent = '  '.repeat(depth);
    if (node === null || node === undefined || typeof node === 'boolean') return;
    if (Array.isArray(node)) { node.forEach((child) => draw(child, depth, lines, clicks)); return; }
    if (typeof node !== 'object') { lines.push(indent + node); return; }
    if (typeof node.type === 'function') {
        const own = Object.assign([], { effects: [] });
        let output, rounds = 0;
        do {
            hooks = own; cursor = 0; changed = false; own.effects = [];
            output = node.type(node.props);
            own.effects.forEach((effect) => effect());
        } while (changed && ++rounds < 10);
        draw(output, depth, lines, clicks);
        return;
    }
    const attributes = Object.entries(node.props)
        .filter(([name, value]) => !['children', 'key', 'dangerouslySetInnerHTML'].includes(name) && typeof value !== 'function' && value !== undefined && value !== null && value !== false)
        .map(([name, value]) => ` ${name}="${name === 'style' ? style(value) : value}"`).sort().join('');
    lines.push(`${indent}<${node.type}${attributes}>`);
    if (node.props.onClick || node.props.onChange) clicks.push(node.props.onClick || node.props.onChange);
    if (node.props.dangerouslySetInnerHTML) lines.push(indent + '  ' + node.props.dangerouslySetInnerHTML.__html);
    draw(node.props.children, depth + 1, lines, clicks);
}

/** Run the script once for one bump and draw it. */
async function render(bump, { added = false, placement = 'order_meta' } = {}) {
    const sent = [];
    const plugins = {}, blocks = {};
    const cart = {
        items: added ? bump.products.map((product) => ({ id: product.id, extensions: { [NAMESPACE]: { bump_id: bump.id } } })) : [],
        extensions: { [NAMESPACE]: { visible_products: [{ bump_id: bump.id, product_ids: bump.products.map((product) => product.id) }] } },
    };
    const select = () => ({ getCartData: () => cart, hasFinishedResolution: () => true });
    const settings = { bumps: [bump], ajaxUrl: '/ajax', nonce: 'nonce', storeApiNamespace: NAMESPACE, placement };
    const Slot = (props) => props.children.map((child) => ({ ...child, props: { ...child.props, context: 'woocommerce/checkout' } }));

    vm.runInNewContext(script, {
        wp: {
            element: { createElement, useState, useEffect },
            plugins: { registerPlugin: (name, options) => { plugins[name] = options; } },
            data: { useSelect: (callback) => callback(select) },
            hooks: { addFilter() {} },
            i18n: { __: (text) => text, _x: (text) => text, sprintf: (text, ...values) => text.replace(/%(?:\d+\$)?[sd]/g, () => values.shift()) },
        },
        wc: {
            wcBlocksData: { CART_STORE_KEY: 'wc/store/cart' },
            wcSettings: { getSetting: (name, fallback) => (name === 'naxolabs-order-bump_data' ? settings : fallback) },
            blocksCheckout: {
                ExperimentalOrderMeta: Slot,
                extensionCartUpdate: (request) => { sent.push(request); return Promise.resolve(); },
                registerCheckoutBlock: (options) => { blocks[options.metadata.name] = options; },
            },
        },
        document: { body: { dispatchEvent: (event) => sent.push(event) } },
        CustomEvent: function (name, options) { this.name = name; this.detail = options.detail; },
        console,
    });

    const lines = [], clicks = [];
    const root = placement === 'order_meta'
        ? plugins['naxolabs-order-bump-blocks'].render()
        : createElement(blocks['naxolabs-order-bump/order-bumps'].component, { position: bump.position });
    draw(root, 0, lines, clicks);
    for (const click of clicks) {
        click({ preventDefault() {} });
        await new Promise((resolve) => setImmediate(resolve));
    }
    return { html: lines.join('\n') + '\n', sent: sent.map((entry) => JSON.stringify(entry)).join('\n') + '\n' };
}

(async () => {
    const actual = {};
    for (const [name, bump] of Object.entries(JSON.parse(fs.readFileSync(dataFile, 'utf8')))) {
        actual[name] = (await render(bump, { added: name === 'added' })).html;
        if (name === 'two products') {
            actual['clicking adds'] = (await render(bump)).sent;
            actual['clicking removes'] = (await render(bump, { added: true })).sent;
            actual['inside the checkout form'] = (await render(bump, { placement: 'checkout_fields' })).html;
        }
    }

    const text = Object.entries(actual).map(([name, html]) => `=== ${name} ===\n${html}`).join('\n');
    if (!fs.existsSync(expectedFile) && process.env.NAXO_WRITE_FIXTURES === '1') fs.writeFileSync(expectedFile, text);

    const expected = fs.readFileSync(expectedFile, 'utf8').replace(/\r\n/g, '\n').split('\n');
    const now = text.split('\n');
    let section = '';
    for (let i = 0; i < Math.max(expected.length, now.length); i++) {
        if ((expected[i] || '').startsWith('=== ')) section = expected[i];
        if (expected[i] !== now[i]) {
            console.error(`Block checkout changed: ${path.basename(expectedFile)}, line ${i + 1} ${section}\n- ${expected[i]}\n+ ${now[i]}`);
            process.exit(1);
        }
    }
    console.log(`OK ${path.basename(expectedFile)}: ${Object.keys(actual).length} cases`);
})().catch((error) => { console.error(error); process.exit(1); });
