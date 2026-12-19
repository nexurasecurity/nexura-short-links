# Nexura Short Links

Free URL shortener and link management plugin for WordPress: branded short links, 301/302/307 redirects, QR codes, link cloaking, UTM tags and click analytics.

[![WordPress plugin version](https://img.shields.io/wordpress/plugin/v/nexura-short-links)](https://wordpress.org/plugins/nexura-short-links/)
![Requires WordPress 5.6+](https://img.shields.io/badge/WordPress-5.6%2B-21759b)
![Tested up to WordPress 7.2](https://img.shields.io/badge/tested%20up%20to-7.2-21759b)
![Requires PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4)
[![License: GPL v2 or later](https://img.shields.io/badge/license-GPLv2%2B-blue)](https://www.gnu.org/licenses/gpl-2.0.html)

There is no Pro version and no feature lock.

## Features

- **Redirects:** 301, 302, 307, cloaking (iframe) and meta-refresh
- **Custom slugs and domains:** nested (`/go/promo`) and non-Latin slugs, plus a custom domain per link
- **Traffic routing:** different destinations by country or device
- **Access control:** password protection, expiry date and time, IP blocking, minimum role
- **Analytics:** total and unique clicks, referrers, countries, devices, browsers and platforms, with bots filtered out
- **QR codes:** generated in the browser and downloaded as PNG
- **Campaign tools:** UTM parameters, parameter forwarding, Facebook Pixel and Google Analytics on cloaked and meta-refresh pages
- **Automation:** short links for new posts, pages and custom post types, and an email digest
- **CSV import and export**, including UTM and routing settings
- **Privacy options:** anonymize IP addresses or all personal click data

## Installation

**From WordPress:** go to **Plugins → Add New**, search for "Nexura Short Links", then install and activate it.

**From this repository:**

```bash
cd wp-content/plugins
git clone https://github.com/nexurasecurity/nexura-short-links.git
```

Activate the plugin, then open **Short Links → Links** and click **Add New**.

Short links need pretty permalinks: under **Settings → Permalinks**, choose any structure other than "Plain".

## Shortcodes

| Shortcode | Purpose |
| --- | --- |
| `[nexura_shorten_link]` | Link shortening form. Anyone who can see it can create links. |
| `[nexura_user_dashboard]` | Lists the links created by the logged-in user. |

## External services

- **ip-api.com** receives the visitor's IP address to look up the country, when a link has tracking or a country rule. Its free endpoint is for non-commercial use only. It is not contacted when a country header such as Cloudflare's `CF-IPCountry` is present.
- **Facebook Pixel and Google Analytics** load only on cloaked and meta-refresh pages, and only if you enter an ID in the settings.

See the *External services* section of [readme.txt](readme.txt) for the full details.

## Project structure

```text
nexura-short-links.php    Plugin bootstrap
uninstall.php             Optional data removal
includes/
  class-helpers.php       Slugs, URLs and shared sanitizing
  Admin/                  Admin pages, list tables, auto-create, email digest
  Database/               Table schema
  Frontend/               Redirect engine and shortcodes
assets/                   Styles, scripts and images
languages/                Translation template
```

## Support

- Questions and bug reports: [WordPress.org support forum](https://wordpress.org/support/plugin/nexura-short-links/) or [GitHub issues](https://github.com/nexurasecurity/nexura-short-links/issues)
- Changelog: [readme.txt](readme.txt)

## License

[GPLv2 or later](https://www.gnu.org/licenses/gpl-2.0.html). Made by [Nexura Security](https://nexurasecurity.com/).
