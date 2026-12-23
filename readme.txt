=== Naxolabs Order Bump ===
Contributors: zishanali0909
Tags: woocommerce, order bump, checkout upsell, one click upsell, sales boost
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add smart order bumps to your WooCommerce checkout page to boost revenue with one-click upsells.

== Description ==

**Naxolabs Order Bump** lets you create beautiful, conversion-optimized order bumps that display on your WooCommerce checkout page. When customers check a box, the bump product is instantly added to their cart at a special discounted price.

Increase your average order value effortlessly by offering relevant products right before checkout.

= Key Features =

* **3 Beautiful Skins** - Classic yellow header, modern teal border and Minimal, a clean card that takes your theme's font. Choose from a gallery with pictures
* **Ready-Made Offers** - Start a bump from an extended warranty, gift wrap, matching accessory, extra pack or priority handling; you only pick the product
* **Test Mode** - See a bump on your real checkout before your shoppers do
* **Prices in Your Texts** - `{{price}}`, `{{regular_price}}`, `{{savings}}` and `{{savings_percent}}` show the real amounts in headline, badge and description
* **4 Checkout Positions** - After the customer details, before the order summary, or before or after the payment methods
* **Per-Product Discounts** - Set percentage or flat discounts for each bump product
* **Smart Display Rules** - Show bumps based on cart items, categories, or minimum order total
* **Custom Badges** - Add eye-catching ribbons like "Special Offer" or "Limited Deal"
* **Product Images** - Display product or custom images with configurable width and position (left/right)
* **Live Admin Preview** - See exactly how your bump will look while editing in real-time
* **Highlighted Headline Words** - Make words like "Yes!" stand out in a colour you choose
* **AJAX Add to Cart** - Smooth, no-reload experience on checkout
* **Per-Product Descriptions** - Rich text descriptions with full WordPress Editor support
* **Revenue Tracking** - See the total bump revenue, and the orders and revenue of each bump, in your admin dashboard
* **Overlap Detection** - Smart warnings if bump product matches trigger product
* **Fully Responsive** - Works perfectly on mobile, tablet, and desktop
* **Block and Classic Checkout** - Compatible with both WooCommerce checkout types
* **Several Languages** - With WPML or Polylang, translate the texts of your bumps where you translate everything else; shoppers are offered the product in their language
* **HPOS Compatible** - Works with WooCommerce High-Performance Order Storage
* **Lightweight** - Styles and scripts load only on the checkout page; no external requests
* **Developer Friendly** - Extendable via filters and action hooks

= Free Version Includes =

* Up to 2 order bumps per store
* Up to 2 products per bump
* All display rules (all orders, cart items, cart categories, minimum order total)
* 3 design skins with full color customization
* Ready-made offers, test mode and 4 checkout positions
* Product images with position control
* Custom badges and descriptions
* AJAX checkout integration
* Revenue tracking dashboard

= Pro Version =

[Naxolabs Order Bump Pro](https://naxolabs.net/products/naxolabs-order-bump-pro) is an add-on for growing stores: unlimited bumps and products, more skins and a builder for your own, A/B testing, analytics, a rule builder, scheduling with a countdown, BOGO offers, size and colour choice inside the bump, products picked from what your customers buy together, bumps on the cart page, product pages and mini-cart, and a checkout designer. The free plugin keeps working on its own and is not limited in time.

= How It Works =

1. Navigate to **Naxo Order Bump** in your admin dashboard
2. Click **Add New Order Bump**, start from a ready-made offer or from scratch, and give it a name
3. Go to **Products** tab - search and add products with optional discounts
4. Go to **Design** tab - customize headline, description, badge, colors, and image
5. Go to **Rules** tab - choose when to display (always, specific products, categories, or minimum order)
6. Click **Save** - your bump appears on the checkout page instantly! Set the status to **Test mode** to look at it on your checkout first

= Use Cases =

* Offer a warranty or insurance product at checkout
* Upsell complementary products (e.g., phone case with a phone)
* Promote digital downloads alongside physical products
* Offer a discount on a related product to increase cart value

== Installation ==

1. Upload the `naxolabs-order-bump` folder to `/wp-content/plugins/`
2. Activate the plugin through the **Plugins** menu in WordPress
3. Make sure **WooCommerce** is installed and active
4. Navigate to **Naxo Order Bump** in the admin sidebar
5. Click **Add New Order Bump** to create your first bump

= Minimum Requirements =

* WordPress 5.8 or later
* WooCommerce 6.0 or later
* PHP 7.4 or later

== Frequently Asked Questions ==

= Does this plugin require WooCommerce? =

Yes, WooCommerce must be installed and active. The plugin will show an admin notice if WooCommerce is not found.

= How many order bumps can I create? =

The free version supports up to 2 order bumps, each containing up to 2 products.

= Can I add multiple products to one bump? =

Yes! Each bump can contain up to 2 products, each with its own discount and description.

= Does the discount actually apply in the cart? =

Yes, discounted prices are correctly applied during cart calculation using WooCommerce standard hooks. The discount is visible in the cart, checkout, and order confirmation.

= Can I control when bumps appear? =

Yes, you can set display rules based on:
* **All orders** - always show the bump
* **Specific products in cart** - show only when certain products are in the cart
* **Product categories in cart** - show based on cart product categories
* **Minimum cart total** - show only when cart value exceeds a threshold

= Can I check a bump before my customers see it? =

Yes. Set its status to **Test mode**: only store managers see it on the checkout, with a small "Test mode" label. Switch it to Active when you are happy with it.

= How do I show the price or the saving in the text? =

Write `{{price}}`, `{{regular_price}}`, `{{savings}}` or `{{savings_percent}}` in the headline, badge or description, e.g. "Save {{savings}} today". The amounts are always the ones the shopper pays. Without a real saving, a badge with a savings tag is not shown.

= Does it work with the new WooCommerce Block Checkout? =

Yes! Naxolabs Order Bump is compatible with both the classic shortcode checkout and the newer WooCommerce Block-based checkout.

= Can I use it in several languages? =

Yes, with WPML or Polylang. Write headline, badge and description in your store's main language and translate them in WPML > String Translation or Languages > Translations, in the group "Naxolabs Order Bump". A bump offers the translated product when there is one, and display rules match products and categories in every language. We tested it with Polylang; for WPML the plugin uses the functions WPML documents for other plugins.

= Is it compatible with HPOS (High-Performance Order Storage)? =

Yes, the plugin fully declares HPOS compatibility and works seamlessly with WooCommerce High-Performance Order Storage.

= Will it conflict with my theme or other plugins? =

Naxolabs Order Bump is designed with full isolation. All CSS classes use the `naxoorbu-` prefix, all JavaScript is namespaced, and all PHP functions, classes, options and hooks use the `naxoorbu_` prefix to prevent conflicts. Its styles and scripts load only on the checkout page.

= Does it track revenue from order bumps? =

Yes! The admin dashboard shows the net revenue of bump products from paid orders (processing and completed by default), excluding tax and with refunds subtracted.

= Does the plugin collect data or contact external services? =

No. The plugin does not send any data to external services and does not track visitors. It only stores, in the order item meta, which bump an item came from and the discount it got, so bump revenue can be reported.

= What happens when I deactivate or delete the plugin? =

When deactivated, bumps simply stop showing on checkout. Your bump configurations are preserved. When deleted, only temporary cache data is removed. Your bumps remain in the database in case you reinstall.

= Can developers extend it? =

Yes. Commonly used hooks include:
* `naxoorbu_max_bumps` and `naxoorbu_max_products_per_bump` (filters) - change the limits
* `naxoorbu_passes_conditions` (filter) - add your own display conditions
* `naxoorbu_discount_price` (filter) - adjust the bump price
* `naxoorbu_skins` and `naxoorbu_offer_templates` (filters) - add skins and ready-made offers
* `naxoorbu_bump_products` (filter) - change the products a bump offers
* `naxoorbu_blocks_bump_placement` (filter) - show block checkout bumps in the order summary or in the checkout form
* `naxoorbu_after_bump_saved`, `naxoorbu_bump_rendered` and `naxoorbu_bump_added_to_cart` (actions) - react to saves, views and accepted bumps

== Screenshots ==

1. Admin Dashboard - Manage your order bumps, with orders and revenue of each
2. Edit Bump - Choose a skin and its colours, with a live preview
3. Products Tab - Add products with discounts
4. Rules Tab - Configure display conditions
5. Checkout - Offers as customers see them, and after one click
6. Mobile - Offers on a phone; the order total updates with one click

== Changelog ==

= 1.3.0 =
* New: **Minimal** skin, a clean card that takes your theme's font, with its own colours. Works right-to-left too
* New: Choose the skin from a gallery with pictures. Changing the skin keeps your texts and colours
* New: Ready-made offers on "Add New": extended warranty, gift wrap, matching accessory, extra pack and priority handling
* New: **Test mode**, a status next to Active and Draft: only store managers see the bump on the checkout
* New: `{{price}}`, `{{regular_price}}`, `{{savings}}` and `{{savings_percent}}` in the headline, badge and description show the prices the shopper sees
* New: Two more checkout positions: after the customer details and before the order summary
* New: Orders and revenue of each bump on the dashboard
* New: Works with WPML and Polylang: translate headline, badge and description, and offer the product in the shopper's language
* Fixed: Bumps now also show on a classic checkout page when the page set in WooCommerce is the block checkout, e.g. a second checkout page or one for another language
* Fixed: On the classic checkout, bumps before the payment methods now appear and disappear when the address or the cart changes, without a reload
* Fixed: Saving a bump while its Pro skin is not available no longer changes the skin and its colours
* Fixed: When an offer has ended and is removed as the order is placed, the classic checkout now shows the new total right away
* Fixed: Two messages of the block checkout could not be translated
* Tested with WordPress 7.2, WooCommerce 11.4 and PHP 8.6. Your bumps, their look and their place on the checkout stay as they are
* Developers: new filters `naxoorbu_skins`, `naxoorbu_offer_templates`, `naxoorbu_bump_products`, `naxoorbu_bump_product_settings`, `naxoorbu_bump_quantity` and `naxoorbu_can_offer_product`, action `naxoorbu_after_bump_content`, `naxoorbu.bumpExtras` and `naxoorbu.bumpGroup` for the block checkout (wp.hooks), and `Naxoorbu_Admin::save_bump()`, filter `naxoorbu_translatable_texts`, and `naxoorbu_items_to_replace`, `naxoorbu_bump_tags`, `naxoorbu_shown_offer` and `naxoorbu_bump_depends_on_cart` for offers whose price depends on the cart

= 1.2.0 =
* New: "Go Pro" on the Plugins screen and an "Upgrade to Pro" button on the plugin's screens link to the Pro version's page (hidden while Pro is active)
* New: The plugin has its own menu, **Naxo Order Bump**, right below WooCommerce (it was under WooCommerce > Order Bumps). Your bumps and settings are unchanged
* New: Highlight words in the bump headline by wrapping them in `<mark>…</mark>`, in a colour you choose. New bumps start with a highlighted "Yes!"
* New: Offer a single variation of a variable product (e.g. "T-shirt – Large"). The Products search lists variations; a variable product, or a variation with an "Any…" option, needs the shopper to choose and is not offered
* New: Works with multi-currency plugins (CURCY, FOX, WooPayments Multi-Currency, Aelia, WPML): the bump discount applies once, in your store currency, and the shopper sees and pays the converted price. Minimum order amounts are compared in the shopper's currency
* New: Works with WooCommerce Subscriptions: subscription products (also variable ones) show their billing details (e.g. "/ month"), sign-up fees are charged once, and a bump that would make WooCommerce Subscriptions empty the cart is not offered (with "Mixed checkout" on, subscriptions can be offered next to other products and other subscriptions)
* Improved: The edit screen preview shows the product's name in place of {{product_name}}, as the checkout does
* Improved: Bumps use your theme's font with a lighter headline, so they match the rest of the checkout
* Improved: In the Rules tab, the chosen categories show below the box, like the chosen products, so the rule reads on one line
* Developers: new `naxoorbu_bump_placements` filter, `naxoorbu_admin_after_position` action and `Naxoorbu_Frontend::render_bump_list()`, so extensions can show bumps in more places (e.g. the cart page), a `naxoorbu_bump_toggled` browser event when a bump is added or removed, `Naxoorbu_Admin::sanitize_settings()` / `can_create_bump()` for saving bumps from elsewhere (e.g. an import), and `naxoorbu_can_edit_bump` / `naxoorbu_bump_locked_message` filters
* Fixed: The block checkout could show bumps not offered to the shopper for a split second while loading, and count impressions for them
* Fixed: When the same bump showed twice on a page (e.g. in a theme's desktop and mobile header cart), clicking a headline could tick the other copy
* Fixed: With Skin 2, editing the headline in the preview could replace the price
* Fixed: A bump's badge could cover the text: with Skin 2 the start of the description, and on phones with Skin 1 the old price. The bump now leaves room for it
* Fixed: "Replace Cart Items with Order Bump" now works: ticking the bump swaps out the items that made it show (e.g. to upgrade to a bundle), and unticking it puts them back, with what other plugins stored on them (e.g. add-ons, a gift note)
* Fixed: Backslashes in a product description were removed when the bump was saved

= 1.1.0 =
* Improved: Rules tab search now shows product image and price
* New: Live "Already in Products/Rules" indicator in search results
* Improved: Search shows top 10 recent products on focus (click to browse)
* Improved: Escape key closes search dropdowns
* Fixed: Dashboard "unsaved changes" popup on status toggle
* Fixed: Security — the save request could turn any post into an order bump
* Fixed: Offers are re-checked at checkout; an offer that is no longer available is removed with a notice, like an expired coupon
* Fixed: A bump's own price no longer counts towards its display rules
* Fixed: Products the customer already has in the cart are not offered again, and unticking a bump never removes the customer's own item
* Fixed: Bump revenue counts all paid order statuses, subtracts refunds and reads the right order storage (HPOS or posts)
* Fixed: Saving a bump never drops products it already has; the bump limit is also checked on save
* Improved: Classic and block checkout use the same skin and visibility rules
* Improved: Faster checkout — far fewer database queries, and bump styles and scripts load only on the checkout page
* Improved: Block checkout renders bumps once (no hidden duplicate) and sends no tracking requests unless an add-on records them
* Improved: Cleaner, consistent admin screens (buttons, colors, spacing) with proper browser tab titles
* Improved: All admin and checkout messages can be translated
* Improved: Declares compatibility with the WooCommerce Cart and Checkout blocks
* Fixed: Products with an apostrophe in their name could not be added from search
* Fixed: A flat discount above 100 could stop the bump from saving later; decimal discounts are accepted
* Fixed: New product rows showed the rupee sign instead of the store currency
* Fixed: An unexpected value in the bump form no longer causes an error on save

= 1.0.0 =
* Initial public release
* 2 design skins (Classic and Modern) with color customization
* Per-product percentage and flat discounts
* Smart display rules (all orders, cart items, cart categories, minimum order total)
* Custom badges and ribbons
* Product images with configurable width and position (left/right)
* Live admin preview with real-time sync
* AJAX add/remove on checkout (no page reload)
* Per-product rich text descriptions via WordPress Editor
* Revenue tracking on admin dashboard
* Overlap detection warnings
* Block and Classic checkout support
* HPOS (High-Performance Order Storage) compatibility
* Full input validation and security hardening
* WordPress coding standards compliance
* Developer hooks and filters for extensibility

== Upgrade Notice ==

= 1.3.0 =
New Minimal skin, skin gallery, ready-made offers, test mode, prices and savings in your texts, two more checkout positions and sales per bump. Existing bumps stay as they are.

= 1.2.0 =
The plugin moves to its own menu, Naxo Order Bump. Highlight words in your bump headline, offer single variations of variable products, a working "Replace" option, and support for multi-currency plugins and WooCommerce Subscriptions. Existing bumps keep their text and colours.

= 1.1.0 =
Faster checkout, a cleaner admin and several fixes (security, offer checks, revenue totals, saving). Recommended for all users.

= 1.0.0 =
Initial release. Install and start boosting your checkout revenue!
