=== GTM Kit - Google Tag Manager & GA4 integration ===
Contributors: tlamedia, torbenlundsgaard, gtmkit
Donate link: https://github.com/tlamedia/gtm-kit
Tags: google tag manager, gtm, woocommerce, analytics, ga4
Requires at least: 7.0
Tested up to: 7.2
Stable tag: 2.26.0
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Google Tag Manager and GA4 integration. Including WooCommerce data for Google Analytics 4 and support for server side GTM.

== Description ==

GTM Kit puts the Google Tag Manager container code on your website so that you don't need to touch any code. It also pushes data from WooCommerce, Easy Digital Downloads (EDD) and Contact Form 7 to the data layer for use with for Google Analytics 4, Facebook and other GTM tags.

The goal of GTM Kit is to provide a flexible tool for generating the data layer for Google Tag Manager. It is easy to use and doesn't require any coding, but it allows developers to customize the plugin as needed.

The settings are organised around what you are trying to do (Setup, Events & data layer, Commerce, Consent & privacy, and Tools), so related options live together and the setting you need is quick to find.

## Know when your tracking breaks

Tracking fails quietly. A caching plugin strips the container out of the page, a second plugin loads it a second time, a staging copy reports into your live property, and nothing on the settings screen says so.

GTM Kit checks one of your own pages once a day, the way a visitor receives it, and tells you when nothing on your site is loading your container, or when your pages load tracking twice. Where it recognises the plugin or tool adding the second copy, it names it.

WordPress's own Site Health screen reports on GTM Kit directly: whether your container is set up and reaching your pages, whether consent is configured, whether GTM Kit's settings can be saved at all, and, if you serve the Google tag from your own domain, whether that is still working. A GTM Kit section on the Info tab lists your whole configuration on one screen and copies it into a support request with one click.

On sites WordPress reports as staging, development or local, GTM Kit leaves the container out, so test traffic never reaches your live analytics. The data layer is still built there, and a setting loads the container anyway when you are measuring a test site on purpose.

## eCommerce events tracked with Google Analytics 4
The following GA4 events are automatically included in the dataLayer:

### WooCommerce
- view_item_list
- select_item
- view_item
- add_to_wishlist **[Premium]**
- add_to_cart
- view_cart
- remove_from_cart
- begin_checkout
- add_shipping_info
- add_payment_info
- purchase
- refund **[Premium]**
- order_paid **[Premium]**
- order_processing **[Premium]**
- order_completed **[Premium]**
- order_refunded **[Premium]**
- subscription_started **[Premium]**

Unlock all features with [GTM Kit Premium](https://gtmkit.com/).

### Easy Digital Downloads
- view_item
- add_to_cart
- begin_checkout
- purchase


## Serve the Google tag from your own domain

Ad blockers and browser tracking restrictions treat a script loaded from Google differently from one loaded by your own site. GTM Kit can serve the Google tag from your own domain instead, so the tag loads where a request to Google's domain would have been blocked. The measurement the tag sends still goes to Google; moving that to your domain as well needs Google's tag gateway through a CDN or host that supports it.

Before you can switch it on, GTM Kit checks that your server can reach Google and that the address it would serve the tag from is actually reachable, and it repeats both checks once a day afterwards. If either stops working, GTM Kit goes back to loading the container the standard way and tells you, so your tracking never stops without warning.

It is off by default, and it is an alternative to pointing GTM Kit at your own server-side container domain rather than something you run alongside one.

## Flexible container implementation

Depending on how you use Google Tag Manager you can delay the loading of the container script until the browser is idle. This may be relevant to you be if are focusing on pagespeed.

You may enter a custom domain name if you are using a custom server side GTM (sGTM) container for tracking. It's also possible to specify a custom loader. GTM Kit has full support for Stape server GTM hosting.

You can also exclude specific pages from GTM entirely. Add URL patterns on the Container settings page and GTM Kit holds back the container, the noscript fallback, and its data layer scripts on matching pages. Useful for third-party checkout iframes, partner-hosted subpages, and in-app webview routes that run their own tracking. Glob patterns are supported by default, with optional regex for advanced matching.

## Moving from another Google Tag Manager plugin

GTM Kit imports settings from Google Tag Manager for WordPress, Google Tag Manager for WooCommerce, Metronet Tag Manager and other GTM plugins, at any time, from the Tools page. Your container ID, data layer variables, Consent Mode defaults, excluded user roles and container environment come across in one step.

Before anything is written you see exactly which of your settings will be replaced, and only settings the other plugin actually configured are touched.

## Post data

You may specify which post data elements you wish to include in the dataLayer for use in Google Tag Manager.
- Post type: include the type of the current post or archive page.
- Page type: include a defined page type. I.e. post, page, product, category, cart, checkout etc.
- Categories: include the categories of the current post or archive page.
- Tags: include the tags of the current post or archive page.
- Post title: include the post title of the current post.
- Post ID: include the Post ID of the current post.
- Post date: include the post date.
- Post author name: include the post author name.
- Post author ID: include the post author ID.


== Screenshots ==

1. GTM Kit Dashboard
2. Setup: container code, server-side GTM, and page exclusions
3. Events & data layer: post data and GA4 events
4. Consent & privacy: Google Consent Mode and CMP script attributes
5. Commerce: WooCommerce and Easy Digital Downloads tracking
6. Tools: import settings from another Google Tag Manager plugin
7. Site Health: GTM Kit's checks for the container, consent, settings and tag serving

== Installation ==

1. Install GTM Kit either via the WordPress.org plugin repository or by uploading the files to your server.
1. Activate the plugin through the 'Plugins' menu in WordPress
1. Enter your GTM Container ID and click 'Save changes'.

== Frequently Asked Questions ==

= Where do I get a GTM Container ID? =

Create an account and container in <a href="https://tagmanager.google.com/">Google Tag Manager</a> and get it there.

= Is Google Analytics 4 (GA4) supported? =

Yes! We strive to support the full feature set of Google Analytics 4 and will implement any future features of Analytics 4.

= Is this plugin cache friendly? =

Yes! Pagespeed is one of our main focus points, and we strive to make the plugin compatible with full page caching.

= How can I report security bugs? =

You can report security bugs through the Patchstack Vulnerability Disclosure Program. The Patchstack team help validate, triage and handle any security vulnerabilities. [Report a security vulnerability.](https://patchstack.com/database/vdp/gtm-kit)

== External services ==

= Stape =

If your server-side Google Tag Manager container is hosted on Stape, GTM Kit can use the loader Stape issues for it. This is off by default. When you switch on "Get the loader from Stape" under Server-side Tagging, GTM Kit asks Stape's API (api.app.stape.io, or api.app.eu.stape.io for containers in Stape's EU region) for the loader.

The request is sent only when you save a change to the settings the loader depends on, or press "Refresh loader". It is never sent on a schedule or when a visitor views a page. It contains your sGTM container identifier, your GTM container ID, your sGTM container domain, your data layer name and, when Cookie Keeper is on, the name of the Cookie Keeper cookie. No visitor data is sent.

Stape terms of service: https://stape.io/terms-conditions
Stape privacy policy: https://stape.io/privacy-notice

== Changelog ==

= 2.26.0 =

Release date: 2026-12-15

Find out about what's new in [our release post](https://gtmkit.com/changelog/gtm-kit-2-26/).

#### New:
* GTM Kit now declares the short-lived cookie it uses to count logins, sign-ups and single-result searches to the WP Consent API, so consent plugins can list it.
* A button on the Consent Mode region setting fills in the countries of the EEA plus the United Kingdom and Switzerland, so they no longer have to be typed one by one.

#### Bugfixes:
* On the order confirmation page, GTM Kit now recognises a consent default set by a consent platform that runs as a Google Tag Manager template. A granted default sends the purchase as soon as Google Tag Manager has loaded, instead of after 3 seconds. A denied default means the purchase is sent without the customer's contact details when the visitor has not answered. Shops with such a consent platform will see fewer purchases carrying contact details after this update, because before it they were also sent for visitors who had not consented.
* On the order confirmation page, the purchase is now sent without the customer's contact details when Google Tag Manager has not loaded by the end of the 3 second consent wait. Before, they were sent, although a consent platform running inside Google Tag Manager had not yet had the chance to say no. A shop without a consent platform whose container loads later than that, for example because a performance plugin delays it until the visitor interacts, will see purchases without contact details.
* The page type and other page data on the order confirmation page are available immediately again when the purchase waits for consent, so triggers and exceptions on DOM Ready or later that depend on them work. With the standard container code, a Page View trigger still runs before the page data arrives, as in earlier versions.
* With WP-CLI 3, the first plugin or theme command after installing GTM Kit no longer stops without doing anything while reporting success.
* Settings sections with a help panel no longer squeeze their controls on mid-size screens. When there is not enough room beside the controls, the help panel moves below them, and the list of user roles to exclude no longer shows overlapping names.
* A page excluded by a URL pattern that contains a space or a character such as æ, ø or å is now excluded as intended. Before, the container and data layer still loaded on it.

#### Other:
* GTM Kit now requires WordPress 7.0 or newer. A site on WordPress 6.9 keeps running the version it has, and is offered updates again once WordPress is updated. The minimum supported WooCommerce is now 10.7.
* The short-lived cookie GTM Kit uses to count a login, a sign-up or a search with a single result on the next page is no longer set for a visitor who has declined statistics cookies in a consent plugin that supports the WP Consent API. Those three events are not counted for such visitors, even if they consent later in the visit. Sites without such a consent plugin are not affected.
* New filter `gtmkit_consent_default_payload` over the Consent Mode default GTM Kit sends, so a parameter can be added or changed before the default is printed.

= 2.25.0 =

Release date: 2026-12-01

Find out about what's new in [our release post](https://gtmkit.com/changelog/gtm-kit-2-25/).

#### New:
* GTM Kit now tells you when your CDN or host adds its own Google tag loader for your container, as Cloudflare's Google tag gateway does.

#### Bugfixes:
* Saving the settings no longer fails because of a switch stored in an older format, such as "on" or "yes", and such a switch no longer locks the WooCommerce settings or shows the wrong state. GTM Kit converts it and saves, converts such switches once when you update, and a refused save now names each setting the way the settings screen shows it.
* Dismissing a GTM Kit notice now sticks. Viewing your site or the dashboard while logged in no longer clears your notices, which made the Dismiss button stop working.
* A switch saved as text such as "false" by another tool, for example WP-CLI, is now read as off everywhere, the Google tag gateway included. Before, it acted as on until the settings were next saved.
* Uninstalling GTM Kit now removes all of its data, including the review prompt state and any leftover locks from settings changes.
* The dashboard no longer says GTM Kit is sending data to your container when it may not be, and the Container card reads "Not injected" when the container is switched off or not set.

#### Other:
* Add-ons can now show their own cards on the GTM Kit dashboard.
* GTM Kit is now tested with WordPress 7.2.

= Earlier versions =
For the changelog of earlier versions, please refer to [the changelog on gtmkit.com](https://gtmkit.com/changelog/).

