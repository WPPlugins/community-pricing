=== Community Pricing for WooCommerce ===
Contributors: mmcplugins
Tags: woocommerce, community pricing, dynamic pricing, group buy, discount threshold
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
WC requires at least: 8.0
WC tested up to: 11.3
Stable tag: 2.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Community pricing for WooCommerce: one threshold, live price from paid sales, essential logs — fair and transparent.

== Description ==

**Community Pricing for WooCommerce** lets you run a fair community campaign on a single product: as more **eligible paid** units sell, the **live catalog price** drops for everyone.

It is built for shops that want **transparent thresholds** — not fake counters, and not “the cart alone sets the price.”

= What FREE does =

* **Per-product** community promotion with start/end dates
* **One** discount threshold (**percentage only**)
* Live product price driven by **eligible paid** orders only (Mode A — the cart **projects** progress; it does **not** change the live price)
* Configurable eligible order statuses
* Shopper clarity: progress bar `[cmmpr_progress_bar]` and “how it works” panel `[cmmpr_consumer_trust]`
* **Essential** campaign log in wp-admin (what happened — not the full PRO ops suite)
* WooCommerce **HPOS** compatible

= Why the counter stays honest =

Only **confirmed eligible** purchases move the community counter. Pending, failed, or abandoned checkouts do **not** inflate the threshold.

= When the campaign ends (important) =

FREE **calculates** how much each eligible paid buyer overpaid relative to the final community price — then **you** complete equalization **manually** (your bookkeeping / offline process).

If you need the shop to **run equalization automatically** (Store Credit or payment-gateway partial refunds **where supported**, plus Safety Guard and Manual Dispatch for physical goods), that is **PRO**.

Compare editions: [Free vs PRO](https://communitypricingpro.com/free-vs-pro/) · see how Mode A works: [How Community Pricing Works](https://communitypricingpro.com/how-community-pricing-works/)

= Upgrade to PRO =

**PRO** is for live shops that want automation, deeper ops tools, and license-term support:

1. **Automatic equalization** — Store Credit or gateway partial refunds where supported (Safety Guard + Manual Dispatch)
2. **Support included** (annual license) — tickets for **plugin defects** within the stated requirements, or when behavior **doesn’t match** documentation — not campaign consulting or custom setup
3. **Growth & depth** — unlimited thresholds (% / fixed amount / fixed price), Partner referral, shopper timeline / My Rewards, extended Global Log + audit trail + archives, hub updates

* [View plans & pricing](https://communitypricingpro.com/pricing/)
* [Buy Starter (1 site)](https://communitypricingpro.com/product/wccp-pro-starter-new/)
* [Upgrade guide: Coming from LITE](https://communitypricingpro.com/community-pricing-technical-manual/coming-from-lite/)
* [PRO technical manual](https://communitypricingpro.com/community-pricing-technical-manual/)

You can upgrade without losing an existing campaign: deactivate FREE, activate PRO (do **not** run both at once). Campaign meta is migrated.

**Requirements:** WordPress 6.2+, PHP 8.0+, WooCommerce 8.0+.

== Installation ==

1. Upload the `community-pricing` folder to `/wp-content/plugins/`, or install from WordPress.org
2. Activate **Community Pricing for WooCommerce**
3. Ensure **WooCommerce 8.0+** is active (PHP 8.0+)
4. Open the plugin settings and choose eligible order statuses
5. On a product, open the Community Pricing metabox: enable the promo, set dates, one % threshold

== Frequently Asked Questions ==

= Do unpaid orders count toward the threshold? =

No. Only configured eligible/paid statuses increment the counter.

= Does FREE auto-refund buyers when the price drops? =

No. LITE calculates amounts; you equalize manually. Automatic Store Credit / payment gateway refund (where supported) is **PRO**.

= Is there a promotion timeline in FREE? =

No. Timeline / My Rewards / Blocks projection are **PRO**. FREE includes the base progress bar and trust panel.

= Does FREE support pricing by product category? =

Not available — not in PRO either.

= What support do I get with PRO? =

**Support included:** tickets for plugin defects within stated requirements, or when behavior doesn’t match documentation — not campaign consulting or custom setup.

= Can I upgrade to PRO without losing the campaign? =

Yes. Deactivate LITE, activate PRO; campaign meta is migrated. Do not run both plugins at once. Guide: [Coming from LITE](https://communitypricingpro.com/community-pricing-technical-manual/coming-from-lite/).

== Changelog ==

= 2.0.3 =
* Requires PHP 8.0. Verified on PHP 8.0.30, 8.1.34, 8.2.36, 8.3.37, and 8.4.28.

= 2.0.2 =
* Requires PHP 8.2. Verified on PHP 8.2.36, 8.3, and 8.4.

= 2.0.1 =
* Inclusive-tax shops: equalization compares the cash the customer paid (line net + tax, rounded to the store decimals) with the final community price, so a €100 order and a €90 final price record €10 and an order already at €90 does not record €0.00
* Order lookup is limited to shop orders (HPOS refunds are not treated as campaign orders)
* Tested up to WordPress 7.2 and WooCommerce 11.3

= 2.0.0 =
* Product contract: usable-minimal FREE for wp.org → PRO path
* Save/enable campaign meta + one-shot infer for configured products
* HPOS-safe order tracking (increment/decrement including trash)
* Sale-price exclusivity guard
* `[cmmpr_consumer_trust]` + `[cmmpr_progress_bar]` (Mode A)
* Campaign log admin tab (essential events) + honest PRO upsell
* Campaign end equalization report (no WooCommerce refund objects)
* Requires: WooCommerce ≥ 8.0, PHP ≥ 8.0, WordPress ≥ 6.2

== Upgrade Notice ==

= 2.0.0 =
Major LITE rebuild: HPOS-safe counters, trust/progress shortcodes, Campaign log, and honest equalization copy. Requires WooCommerce 8+ and PHP 8+.
