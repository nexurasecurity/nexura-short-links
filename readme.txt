=== Nexura Short Links – URL Shortener, Redirects, QR Codes & Link Analytics ===
Contributors: nexurasecurity, prokashsarker2026
Donate link: https://nexurasecurity.com/
Tags: url shortener, short links, redirects, qr code, affiliate links
Requires at least: 5.6
Tested up to: 7.2
Stable tag: 1.0.2
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free URL shortener for WordPress: branded short links, 301/302/307 redirects, QR codes, link cloaking, UTM tags and click analytics.

== Description ==

**Nexura Short Links** is a completely free URL shortener and link management plugin for WordPress. Whether you need to shorten long affiliate URLs, track campaign clicks, generate QR codes, inject retargeting pixels, geo-route visitors, or manage complex redirects, Nexura Short Links gives you a full-featured link management platform directly inside your WordPress admin dashboard.

There is **NO Pro version** and **NO feature lock**. Everything is 100% free and open-source forever.

### 🌟 Key Features

*   **Unlimited Short Links:** Create as many short URLs as you need with no limits.
*   **Custom Slugs & Domains:** Define your own branded aliases, including nested ones such as `/go/promo` and non-Latin ones, and use a custom domain that points to your site.
*   **Advanced Redirect Types:** Full support for 301 (Permanent), 302 (Temporary), and 307 (Temporary) redirects for maximum SEO flexibility.
*   **Link Cloaking (Iframe) & Meta-Refresh:** Hide and protect your affiliate links using Iframe cloaking or HTML Meta-Refresh redirects.
*   **Traffic Routing:** Dynamically redirect visitors to different destination URLs based on their Country or Device type (Desktop / Mobile / Tablet).
*   **Password Protected Links:** Secure sensitive short links behind a custom password page.
*   **Expiring Links:** Automatically disable a short link after a specific date and time (site timezone) — perfect for flash sales and time-limited campaigns.
*   **Retargeting Pixels:** Fire Facebook Pixel and Google Analytics tags on your Cloaked or Meta-Refresh pages to build powerful retargeting audiences.
*   **UTM Parameter Builder:** Automatically append UTM parameters (Source, Medium, Campaign, Term, Content) to destination URLs for precise campaign tracking in Google Analytics.
*   **Detailed Click Analytics:** Track Total vs. Unique clicks, Top Referrers, Browsers, Operating Systems, Devices, and visitor Country — with a 30-day chart of total and unique clicks.
*   **QR Code Generator:** Instantly generate and download print-ready PNG QR codes for every short link. Codes are created in your browser, without any external service.
*   **Link Groups & Categories:** Organise your links into logical groups or campaigns for easier management.
*   **Auto-Create Short Links:** Automatically generate short links when new Posts, Pages, WooCommerce products or other public custom post types are published.
*   **Email Digest:** Receive a daily, weekly or monthly summary of your link activity by email.
*   **Shortcodes:** Let visitors shorten links with `[nexura_shorten_link]` and show users their own links with `[nexura_user_dashboard]`.
*   **Role-Based Access Control:** Choose the minimum role that can manage links (Administrator, Editor, Author, Contributor). Plugin settings always stay with administrators.
*   **IP Blacklisting:** Block specific IP addresses from accessing your short links. The rest of your site stays available to them.
*   **Bot Filtering:** Automatic detection and exclusion of known bot traffic from your click analytics.
*   **CSV Import & Export:** Bulk import links from CSV or export your entire link library, including UTM and routing settings, with a single click.
*   **High Performance:** Links and clicks live in their own indexed database tables (`wp_nexura_links`, `wp_nexura_clicks`), so they never bloat your posts or options tables.
*   **Privacy & GDPR Friendly:** Built-in options to anonymize IP addresses or all personal click data, to help you meet GDPR requirements.
*   **Nexura Security Integration:** The settings panel displays the live status of the [Nexura Security](https://wordpress.org/plugins/nexura-security/) plugin — install it directly from the settings page for malware and brute-force protection.

### 🔗 Perfect For

*   Affiliate marketers who want to cloak and track affiliate links
*   Digital agencies managing multiple campaign URLs
*   Bloggers who want clean, branded short URLs
*   WooCommerce store owners tracking marketing campaigns
*   Any WordPress site owner who needs a free, privacy-first link shortener

### 🛡️ Recommended Companion Plugin

Pair **Nexura Short Links** with the free **[Nexura Security](https://wordpress.org/plugins/nexura-security/)** plugin to protect your WordPress site from malware and brute-force attacks.

== Installation ==

1. Upload the `nexura-short-links` folder to the `/wp-content/plugins/` directory, or install directly from the WordPress Plugin Repository.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. A new **Short Links** menu item will appear in your WordPress admin sidebar.
4. Go to **Short Links → Settings** to configure redirect defaults, access control, analytics, and display options.
5. Go to **Short Links → Links** and click **Add New** to shorten your first URL!

Short links need pretty permalinks: under **Settings → Permalinks**, choose any structure other than "Plain".

== Frequently Asked Questions ==

= Is this really 100% free with no hidden features? =
Yes! There is absolutely no premium version, no feature paywalls, and no upsells. Every advanced feature — including Traffic Routing, Retargeting, Custom Domains, QR Codes, and CSV Import/Export — is completely free and open-source forever.

= Does this plugin slow down my WordPress website? =
No. The plugin adds no scripts or styles to your public pages. On each front-end request it only looks up the requested address in its own indexed table, and redirects before your theme is loaded.

= Can I use this for affiliate links? =
Absolutely! You can protect your long affiliate URLs behind clean, branded short links using 301/307 redirects, or completely hide them using our **Cloaking** (Iframe) or **Meta-Refresh** features. All while tracking exactly how many people click — by country, device, browser, and referrer.

= How do Retargeting Pixels work? =
When you select "Cloak" or "Meta-Refresh" as your redirect type, Nexura Short Links briefly loads an intermediate HTML page. We inject your Facebook Pixel or Google Analytics tracking code into this intermediate page, allowing you to capture the visitor in your retargeting audience before they ever reach the destination URL.

= How do I generate a QR code for a short link? =
Open any link from your **Short Links** list and click the **QR Code** button. A high-resolution PNG QR code is instantly generated and available to download — ready for print or digital use.

= Can I block bots and spam clicks from my analytics? =
Yes. The plugin automatically filters known bot user-agents from your click data. You can also block specific IP addresses from the **Settings → General** tab. Blocked visitors see an "Access Denied" page when they open a short link, and their clicks are never recorded.

= Can visitors create short links from the front end? =
Yes. Add the `[nexura_shorten_link]` shortcode to any page to show a link shortening form. Logged-in users can also choose a custom alias. The `[nexura_user_dashboard]` shortcode lists the links created by the current user. Anyone who can see the form can create links, so only add it to pages where you want that.

= Can I use a custom domain for my short links? =
Yes. Point the domain to the same WordPress installation (for example as a domain alias in your hosting panel), then enter it in the **Custom Domain** field of the link. The link then works on that domain only.

= Why is my short link showing a 404 page? =
Check that the link is switched on and that **Settings → Permalinks** is not set to "Plain". A link with a custom domain only opens on that domain.

= Does it support GDPR? =
Yes. You can configure the plugin to anonymize only the IP address, or to completely wipe all personal click data (IP, User Agent, Referrer, Country, Browser, Device). Choose your preferred anonymization level from **Settings → General → Anonymise Clicks Data**.

= How do I get support? =
You can reach the developer via WhatsApp from the **Settings → Support** tab inside the plugin. This tab also contains a full feature guide and a bKash donation option for those who want to support the project.

== External services ==

Click data (IP address, user agent, referrer, country) is stored in your own WordPress database. Built-in anonymization options are available under **Settings → General**. The plugin uses the following external services:

**Third-Party Tracking (Facebook Pixel & Google Analytics):**
This plugin can optionally connect to external tracking services if you enable Retargeting (Pixels) in the plugin settings and enter your Facebook Pixel ID or Google Analytics Measurement ID.

* **What the service is and what it is used for:** When enabled, the plugin injects third-party tracking scripts into your Cloaked and Meta-Refresh redirect pages to track visitor analytics, measure campaign performance, and build retargeting audiences.
* **What data is sent and when:** The scripts send the visitor's IP address, user agent, requested URL, page view events, and other standard browser data directly from the visitor's browser to Facebook (Meta) or Google — every time a cloaked or meta-refresh short link is loaded. We do not relay or process this data on our servers.
* **Google Analytics:** [Terms of Service](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy).
* **Facebook (Meta):** [Terms of Service](https://www.facebook.com/legal/terms), [Privacy Policy](https://www.facebook.com/privacy/policy/).

**Geolocation (ip-api.com):**
This plugin connects to ip-api.com to determine the visitor's country for click analytics and for country-based Traffic Routing.

* **What the service is:** ip-api.com is an IP geolocation API. No account or API key is required. Its free endpoint is limited to non-commercial use and 45 requests per minute, and is served over plain HTTP.
* **What data is sent:** The visitor's IP address, from your server to ip-api.com, to retrieve the two-letter country code. The result is cached in WordPress transients for 24 hours per IP address.
* **When it is called:** When a visitor opens a short link that has **Tracking** enabled or that has a country-based routing rule.
* **When it is not called:** When the country is already available in a server header (e.g. Cloudflare's CF-IPCountry), for local IP addresses and bots, when a link has neither tracking nor a country rule, and when **Anonymise All Clicks Data** is selected and the link has no country rule.
* **ip-api.com:** [Terms of Service](https://ip-api.com/docs/legal), [Privacy Policy](https://ip-api.com/docs/legal).

== Changelog ==

= 1.0.2 =
* Fix: QR codes could not be read by scanners. Please download and replace every QR code created with an earlier version.
* Fix: Passwords of protected links are no longer re-sent to the destination site by 307 redirects.
* Fix: Short links are now auto-created when publishing from the block editor, on schedule, or via the REST API.
* Fix: Editing a link no longer breaks slugs with a prefix (such as `go/promo`) or moves the expiry date forward.
* Fix: Non-Latin slugs (Bangla, Arabic and others) now work, and forwarded parameters keep their encoded characters.
* Fix: UTM and forwarded parameters are added before the `#fragment` of a destination URL.
* Fix: Blocked IPs are denied access to short links only, not to the whole site.
* Fix: iPad, Android and iPhone visitors are reported with the correct device and platform, and Tablet routing rules work.
* Fix: The front-end shortener form shows the new short link after submitting.
* Fix: Links with a custom domain show the correct address in the link list, copy button and QR code.
* Fix: Switching off an auto-created link no longer creates a replacement link.
* Fix: Dates and daily charts follow the site timezone, whatever timezone the database server uses.
* Fix: Search results are kept when sorting or changing pages, and long CSV rows import correctly.
* Fix: PHP 8.2 and later deprecation notices in the analytics table and CSV tools.
* New: Expiry time in addition to the date, auto-create for custom post types, and Cloak and Meta-Refresh as default redirect types.
* New: CSV export and import include UTM parameters, custom domain and routing rules.
* Improved: Only administrators can change plugin settings; the minimum role applies to managing links.
* Improved: Redirects are no longer cached by browsers, so repeat clicks, routing and expiry work reliably.
* Improved: Link-preview fetchers and HEAD requests are not counted as clicks.
* Improved: The readme now describes exactly when ip-api.com is contacted.
* Removed: "Password Page" and "Default domain" settings, which had no effect.
* Tested with WordPress 7.2.

= 1.0.1 =
* Fix: Allow external destination URLs in 301/302/307 redirects (`wp_redirect` instead of `wp_safe_redirect`).
* Fix: Load Email Digest on WP-Cron and fix `created_at` SQL column + timezone display.
* Fix: Wire up Auto-Generator for Posts/Pages, `unique_clicks` tracking, Reset Stats, Bulk Delete, and Display options.
* Fix: Add Meta-Refresh option to Add/Edit link forms, enforce role-based capability checks, prevent duplicate slugs, and run DB upgrades only on version change.
* New: Added offline local JS QR Code generator modal with high-resolution PNG download for every short link.

= 1.0.0 =
* Initial Release: Core engine for URL shortening, redirection, QR codes, click analytics, group management, CSV import/export, retargeting pixels, UTM builder, traffic routing, password protection, expiring links, role-based access control, IP blacklisting, and bot filtering.

== Upgrade Notice ==

= 1.0.2 =
Important: QR codes made with earlier versions cannot be scanned. Update, then download and replace them. Also fixes a password leak on protected links, block editor auto-create and many other bugs.
