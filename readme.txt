=== Invoice Ninja ===
Contributors: hillel369
Tags: invoice, billing, payments, quotes, subscriptions
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 2.15.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell your Invoice Ninja products, give customers an account for their invoices, take quote requests and subscriptions, or invoice WooCommerce orders.

== Description ==

Invoice Ninja for WordPress connects your site to [Invoice Ninja](https://invoiceninja.com), the source-available invoicing app, either hosted at invoicing.co (Pro or Enterprise plan) or self-hosted (any plan, free).

Your products, prices and stock come from Invoice Ninja. Every order becomes an invoice there, and customers pay on Invoice Ninja's secure payment page with the gateway you already use.

= Features =

* **Store:** Products, Product, Add to Cart, Mini Cart, Checkout and Order Status blocks, each with a matching shortcode. They follow your theme's styles.
* **Guest checkout:** shoppers confirm their email with a 6-digit code (no account needed), with "Remember this device".
* **Reliable orders:** never a duplicate invoice, even when Invoice Ninja is slow; orders placed while it's down are saved and sent once it's back.
* **Customer account:** invoices, quotes, payments, credits and subscriptions on your own site, with Pay and PDF links. The billing portal only opens for customers who confirmed their email.
* **Quote Request Form:** requests become draft quotes with tags. Requests are queued while Invoice Ninja is down, and spam protection is built in.
* **Subscriptions:** Pricing Table and Subscribe Button blocks for your Invoice Ninja Payment Links, lifecycle hooks, and a signed provisioning relay for hosting or memberships.
* **WooCommerce invoicing:** WooCommerce stays the store and Invoice Ninja becomes the ledger. Orders become invoices and payments, refunds are mirrored, and older orders can be backfilled.
* **Built for real sites:** cache-friendly, with nothing loaded on pages without our blocks. HPOS and multisite ready, with status checks in Site Health and WP-CLI commands.
* **Private by design:** encrypted tokens, a staging pause, portal links never printed into pages, and personal-data exporters and erasers.

The full user guide, with screenshots, is at [github.com/invoiceninja/wordpress](https://github.com/invoiceninja/wordpress#readme).

= Upgrading from 1.x =

Your shop looks and works the same after the update: the 1.x display is kept until you choose Switch to blocks on the Welcome screen. Nothing from 1.x is deleted. Carts in progress at the moment of the update are emptied.

== External services ==

This plugin connects to the Invoice Ninja API of the Invoice Ninja server you choose: your own self-hosted server, or the hosted service at invoicing.co.

* When:
    * when you connect and run the checks;
    * hourly, to sync products;
    * when a shopper places an order, asks for a quote, opens their account, or uses a payment or PDF link;
    * when Invoice Ninja sends webhooks to your site.
* What is sent:
    * your API token (an encrypted copy is kept on your site);
    * order details: the buyer's name, email, phone and the items;
    * quote request details;
    * WooCommerce orders, when that module is on;
    * WordPress users, when you choose to export them.
* Hosted service: [Terms of Service](https://invoiceninja.com/terms/) and [Privacy Policy](https://invoiceninja.com/privacy-policy/).

Emails (codes, order and payment links) are sent by your own WordPress site.

If you put a video's address in a product's description, the player is loaded from that video's site (such as YouTube, Vimeo or a PeerTube server) in your visitors' browsers.

== Installation ==

1. Install and activate the plugin.
2. Open Invoice Ninja in the admin menu and follow Setup: your Invoice Ninja address, an admin's API token, and the features you want.
3. In Settings → Store, click Create missing pages to make the Shop, Checkout and Order Status pages, or add the blocks to your own pages.

== Frequently Asked Questions ==

= Do I need a paid Invoice Ninja plan? =

Hosted Invoice Ninja (invoicing.co) needs a Pro or Enterprise plan to connect. Self-hosted Invoice Ninja works on any plan.

= Do shoppers need an account? =

No. Guests confirm their email with a 6-digit code. You can require a login in Settings → Store.

= Where do customers pay? =

On Invoice Ninja's payment page, with the gateways you set up there. The plugin never sees card details.

= Does it work with page caching? =

Yes. The cart, checkout and account load after the page renders, and the cart cookie doesn't start with "wp-", so caches keep serving pages.

= Can I keep the 1.x look? =

Yes. Settings → Store → Display → Legacy 1.x keeps the 1.x products page and cart exactly as they were.

= Is there a staging mode? =

A copy of your site at a new address pauses orders until you allow them, so staging never creates real invoices.

== Screenshots ==

1. A shop built with the Invoice Ninja blocks, in the theme's own style.
2. The checkout on one page: contact, an optional delivery address, a 6-digit email code, then pay on Invoice Ninja's secure page.
3. Order Status, opened from the link in the order email.
4. The customer Account: invoices, quotes, payments, credits and subscriptions.
5. A Pricing Table for Invoice Ninja subscriptions.
6. The Quote Request Form.
7. Home: orders this month, latest orders and features.
8. The Orders screen with statuses and actions.
9. Status checks with plain-language fixes.
10. The setup wizard tests the connection step by step.

== Changelog ==

= 2.16.0 =
* New: Pricing Table: the whole plan is clickable, not just its button.

= 2.15.0 =
* Improved: a product image that's already in your site's media library is used as it is, instead of a second copy. To replace the copies you have, press Sync now.
* Improved: the media library shows Invoice Ninja as the author of the photos copied from it. Click it to see them all.
* Fixed: a featured image you chose yourself could be taken for the plugin's own, and deleted later, when the product got an image in Invoice Ninja.

= 2.14.0 =
* New: product photos copied from Invoice Ninja are marked "Invoice Ninja product photo" in the media library, and can't be deleted there while a product uses them. Delete them in Invoice Ninja and the copies go too.
* Fixed: a product photo deleted from the media library never came back. It's now downloaded again; for photos already missing, press Sync now.

= 2.13.0 =
* New: the "Learn more" popup can show a product's own image last, so it opens on a screenshot instead of the logo (in the Products block and the Quote Request Form).
* Fixed: a video kept playing after its "Learn more" popup was closed.
* Fixed: a product's image was left out for good if its download failed once, or if its server didn't say it was an image.

= 2.12.0 =
* New: Account block: put the tabs in your own order, write your own text for tabs with nothing in them yet (with links), and turn off the Sign out link.
* New: Pricing Table: each plan can have its own button text, and a link that takes the place of subscribing, such as your own sign-up page for a free plan.
* New: product photos whose file names start with a number (1-logo.png, 2-screenshot.png) come first, in that order.

= 2.11.0 =
* New: click a product's photo to see it full size, on its page and in the "Learn more" popup. Arrows move between the photos, and another click shows a large one at its actual size.
* New: PeerTube videos and playlists, from any server, play in a product's description like YouTube and Vimeo ones do.
* Fixed: in Safari, the photo in the "Learn more" popup was narrower than the popup.

= 2.10.0 =
* New: the "Learn more" popup shows all of a product's photos, with thumbnails, instead of only the first one.
* New: a YouTube or Vimeo address on a line of its own in a product's description plays in the "Learn more" popup, as it does on the product's page.
* Improved: a product with several photos shows the whole of each one, so screenshots are no longer cropped to a square.

= 2.9.0 =
* New: the Quote Request Form can follow the shop on any page, such as your home page, for its product order and categories (Products → Page with your shop).
* Improved: text flows around and below the Products block's small images, instead of staying in a narrow column beside them.
* Improved: choosing a product in the quote form no longer moves the rest of the form when "Not sure yet" goes away.
* Improved: Settings → Subscriptions links to the guide for lifecycle events and provisioning.

= 2.8.0 =
* New: the Quote Request Form can show its products as a compact list, which takes much less room when there are a lot of them (Products → Show the choices as → Compact list).
* New: the Quote Request Form can group its products by category, with every product in view or collapsed until opened, and list them by name or in the same order as your shop.
* New: the Products block can show your own default image for products without one, or no image (Show → Products without an image).
* New: the Products block's images can be small, to the left or right of the text (Show → Image position).
* Improved: with the "Learn more" link on, the image, name and short description on a shop card open the popup too. Opening a name in a new tab still goes to the product's page.
* Improved: the "Learn more" link is easier to click and lights up under the pointer.

= 2.7.0 =
* New: the Products block can show products in your own order. Choose Order by → Your own order and move them up or down in the block's settings. The order also applies within each category, and new products go at the end.
* New: a "Learn more" link on the Products block's cards opens the product's photo and whole description in a popup, without leaving the shop (Show → "Learn more" link).
* New: Settings → Store → Product pages can put the price and buttons below the description.
* New: the Pricing Table can be one table, with the plans across the top, every perk down the side, and the Subscribe buttons in the last row (Show what's included → In one table, with the plans across the top).
* New: in a plan's What's included, start a line with "# " for a section heading ("# Support"), and add a note under a perk after a | ("Cloud workspace | For files and passwords"). It works in every Pricing Table layout. If a perk you wrote before has a | in it, the part after it now shows as a note.
* Improved: a plan can list up to 40 lines in What's included.

= 2.6.0 =
* New: a Request quote button on products, in the shop and on their own pages. It opens your Quote Request Form with that product already chosen. Choose the form's page in Settings → Store. It works beside Add to cart or Buy now, and with online ordering off.
* New: the Products block can show only the categories you choose (your Invoice Ninja product tags), so you can have several shops, each on its own page.
* New: the Products block can group products by category on one page, in the order you choose, with each category's description.
* New: write a description for each category, and change its slug, under Products → Categories.
* New: Settings → Store → Product pages chooses what a product's own page shows: photos, price, stock, description and buttons.
* Improved: the Products list says why a product is off your site: deleted, archived or no longer active in Invoice Ninja, or a negative price.
* Improved: Learn more in the Quote Request Form is now a small "i" button. The block can still show it as a link.
* Improved: with several products allowed, "Not sure yet" disappears once a product is chosen.
* Improved: the Products block's button setting is named after your store's button, Add to cart or Buy now.
* Fix: pasting the emailed code as it's written ("123 456") lost its last digit, at checkout and on the Account page.
* Fix: in themes that give every text field a background, the digits of the emailed code were hidden at checkout.
* Fix: Buy now opened the cart instead of going straight to the customer's details.

= 2.5.0 =
* New: add your own questions to the Quote Request Form (short text, number, long text or a dropdown), such as the number of seats. Answers are saved with the request, go in the quote's private notes, and can also fill one of the quote's custom fields in Invoice Ninja.
* New: Learn more links beside the products in the Quote Request Form open the product's photo and description without leaving the page. Off until you turn them on in the block.
* New: the Quote Request Form fills in the name, email and phone of logged-in users.
* New: choose the page people go to after buying a subscription, for each subscription that sends its purchases to this site (Settings → Subscriptions). Connecting a subscription now keeps the Return URL it already has in Invoice Ninja.
* Improved: with several products allowed, choosing "Not sure yet" clears the other choices, and the other way round.
* Improved: Settings → Forms explains that the form's options are in the Quote Request Form block, and which of them the shortcode takes.
* Fix: after you stopped sending a subscription's purchases to this site, Settings → Subscriptions could still show "Reports to this site" for up to an hour.
* Fix: buttons in Settings with a label too long for one line were too tall.
* Tested with WordPress 7.2.

= 2.4.0 =
* New: the Pricing Table can show what's included in a comparison table below the plans, with every perk listed once and a check or a cross for each plan (Show what's included in the block's Settings).
* New: Settings → Subscriptions → Don't suggest other plans at checkout. Invoice Ninja's standard purchase page lists every other plan in the same group under "You might be interested in the following". With this on, Subscribe buttons use Invoice Ninja's v2 purchase page, which leaves that list out.
* Improved: the Pricing Table and Subscribe Button show a free plan as "Free" and whole prices without decimals ($100, not $100.00).
* Improved: the Home screen, Settings → Forms and the Quote Request Form block warn when Store is off, because the form's products only sync from Invoice Ninja while it's on.

= 2.3.0 =
* New: the Quote Request Form can take several products in one request (Allow several products in the block). Each product chosen becomes a line on the quote.
* New: quote for products without selling them. A product hidden from the site can still be offered in a Quote Request Form, so people can ask for a quote but can't buy it in the shop. If a form already listed a product you've since hidden, it's offered in that form again: remove it from the form's products to stop.
* New: Settings → Customers → Confirmed emails. Users in the roles you choose skip the email code, including users who join later. Use it when your site already checks emails, for example through single sign-on.
* New: the Account block can hide its Billing portal button.
* New: the Pricing Table can hide the saving on its Monthly / Yearly toggle.
* Improved: subscriptions are also called by Invoice Ninja's name for them, Payment Links.
* Fix: a free plan in the Pricing Table no longer turns "1 month free" on the toggle into a percentage.
* Fix: a plan without a yearly version at the start of the Pricing Table no longer gives both toggle buttons the same label.

= 2.2.0 =
* New: a redesigned checkout on one page. Numbered steps fold into a summary as you go, the order summary sits beside them (collapsible on phones), the email code has six boxes with Resend and Use a different email, and the Pay button shows the amount.
* New: an optional delivery address step (Settings → Store → Ask for a delivery address). It's saved as the Invoice Ninja client's shipping address and shown on Order Status and in Orders.
* New: a redesigned cart with product photos, a compact quantity control, Undo after removing an item, a proper empty state and a Checkout button that stays in view on phones. Tax is shown when it matches the invoice exactly; otherwise the cart says it's added on the payment page.
* New: the Mini Cart opens as a slide-in panel.
* New: Order Status says where the order stands, with its placed and paid dates, the invoice breakdown, Download invoice and a help link.
* New: shop categories from your Invoice Ninja product tags, with category filters and a price sort in the Products block.
* New: a short line under each product name, from a product custom field you pick in the block.
* New: product photo galleries from a product's public image documents in Invoice Ninja.
* New: the product page has a quantity stepper and an "Add to cart · $64.00" button; the shop shows two columns on phones.
* New: a redesigned Account page with a Balance due panel and Pay button, clearer invoice rows (status, order number, PDF and Pay together), cards on phones, and sign out.
* New: the Quote Request Form shows product choices as buttons, and can ask for a quantity and a "needed by" date.
* New: the Pricing Table can show a description, perks and a display name for each plan, and works out yearly savings from your prices.
* Improved: the setup wizard, Welcome screen and Store, Customers and Forms settings are redesigned. Switching the store display now asks first.
* Fix: "Only N left" shows the stock left, not the per-order limit.
* Fix: Settings → Store options no longer run together, and Home's latest orders fit on phones.

= 2.1.0 =
* New: hide products from your site. In Products, use Hide from site under a product or as a bulk action. Hidden products stay in Invoice Ninja and keep syncing, but shoppers never see them. Setting a product to Draft does the same.
* New: hide subscriptions from your site in Settings → Subscriptions. The blocks and the block editor leave them out; customers who have one still see it in their account.
* Fix: saving the legacy settings page no longer turns product sync off. If it already did, Status → Fix problems turns it back on.
* Fix: products with a negative price (discounts and credits) are never put up for sale, so they can't lower an order's total.
* Fix: a staging copy no longer runs the daily overdue check or sends provisioning updates to your live system. Updates wait until the site is allowed to send.
* Fix: a subscription is suspended again when the payment for its overdue invoice is refunded or reversed, and resumed when you cancel or reverse that invoice.
* Fix: subscription events name a WordPress user only after they confirmed their email.
* Fix (WooCommerce): invoices for orders never auto-bill a saved card, since WooCommerce takes the payment.
* Fix (WooCommerce): when the billing email changes after an order was invoiced, the invoice link is no longer emailed, and the order gets a note explaining what to do.
* Fix (WooCommerce): catalog push no longer brings back products you trashed or deleted in WooCommerce.
* Security: a token or address set in wp-config.php locks the connection, so the token can't be sent to an address typed in Settings. An Invoice Ninja address that doesn't resolve is refused instead of being sent unchecked.

= 2.0.2 =
* Fix: when Invoice Ninja calculates the tax, the order total and emails match the invoice, and the cart says tax is added on the payment page. US buyers enter a ZIP code so they're charged their own state's sales tax.
* Fix: orders whose invoice was cancelled or deleted in Invoice Ninja are closed, and cancelling such an order no longer fails.
* Fix: "Change order" gives tracked stock back in Invoice Ninja.
* Fix: product sync no longer pauses because of stock changes; admins get a notice and an email when it does pause. Large catalogs sync in steps in the background.
* Fix: staging copies stay paused after an update; more staging addresses are recognised.
* Fix: checkout, Mini Cart, Order Status and Account show "couldn't reach the site" with Try again instead of getting stuck, and a cached Checkout page no longer keeps saying ordering is unavailable.
* Fix: with login required, checkout shows and uses the account's email.
* Fix: adding more than is in stock says "Only N available"; Buy Now on a sold-out product no longer opens an empty checkout.
* Fix: product names with "&" display correctly; the order banner no longer lands in the site header.
* Fix: the Quote Request Form hides after sending, shows field errors first, and autofill can no longer drop a request as spam.
* Fix: the Account page works when the browser sends no referrer; tabs and Resend behave when clicked quickly.
* Fix (1.x display): on classic themes Buy Now and Checkout reach the payment page, refreshing after Add to cart doesn't add it again, the company details (like inventory tracking) refresh daily, and hand-placed 1.x buttons work in the blocks display.
* Fix: a non-admin token is reported as "Not an admin", and a private address for subscriptions gets a clear message.
* Fix: order numbers and limits work with read-replica databases; multisite sites keep their own customer links; network deactivation keeps queued jobs; no "connection problem" email for a single failed check; fewer queries on every page; no PHP error on links with unexpected parameters.
* Accessibility: keyboard focus stays on Add to cart and the cart's +, − and Remove buttons; the Mini Cart has a correct label.

= 2.0.1 =
* Fix: sites updated from 1.x with the address left blank connect to hosted Invoice Ninja and keep syncing products.
* Fix: sites updated from 1.x connect themselves in the background, without running setup.
* Fix: a self-hosted Invoice Ninja on your own network keeps working after the update. Addresses with underscores are accepted.
* Fix: a failed update no longer stops the site. It's logged, shown to admins and tried again.
* Fix: live shops whose domain contains a word like "test" or "dev" are no longer paused as staging copies. Paused sites show a notice.
* Fix: going back to 1.0.16 and updating again no longer duplicates products.
* Fix: customers confirm their email on the site before buying, even without an Account page.
* Fix: the first page load after the update keeps the 1.x shop display.
* Fix: when Invoice Ninja calculates tax, checkout asks only for the country (the postcode is optional), so buyers from countries without postcodes can order. The fields appear even on cached pages.
* Fix: orders held up on the shop's side no longer count toward a buyer's unpaid-orders limit, and the limit is now 5.
* Fix: browser autofill and password managers no longer cause checkout or Pay Invoice requests to be dropped as spam.
* Fix: a CAPTCHA set up for the Quote Request Form no longer blocks checkout or Pay Invoice (they have their own filters now).
* Fix: an add-on registering a REST route that isn't allowed no longer breaks the REST API and the block editor.

= 2.0.0 =
* Rebuilt from the ground up, with automatic migration from 1.x.
* New:
    * store blocks with guest checkout and email codes, Order Status and Find my order;
    * the customer Account and Pay Invoice blocks;
    * the Quote Request Form;
    * subscriptions with a provisioning relay;
    * webhooks;
    * WooCommerce invoicing.
* Product sync updates products in place and never deletes them because of an outage.
* Status checks, Site Health, an activity log, WP-CLI, encrypted tokens and a staging pause.

= 1.0.16 =
* Fix: the product import no longer deletes products when Invoice Ninja can't be reached.

== Upgrade Notice ==

= 2.1.0 =
Hide products and subscriptions from your site, plus fixes for product sync, discount products, subscriptions on staging copies and WooCommerce invoices. Recommended for all 2.0 sites.

= 2.0.2 =
Fixes for checkout totals when Invoice Ninja calculates tax, product sync, staging copies and the 1.x display. Recommended for all 2.0 sites.

= 2.0.1 =
Fixes for sites updating from 1.x. Existing customers confirm their email once, with a code, before their next purchase.

= 2.0.0 =
A rebuilt plugin. It requires PHP 8.1 and WordPress 6.7. Your shop keeps its 1.x display until you switch to blocks, and carts in progress are emptied. Shoppers now confirm their email with a code at checkout.
