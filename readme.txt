=== Noboru Connector ===
Contributors: givehopestudio
Tags: seo, meta description, title, search console, alt text
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects your site to Noboru-kun, a service that improves titles, meta descriptions and other on-page SEO using your Google Search Console data.

== Description ==

Noboru-kun (https://seo.givehopestudio.app) is a monthly SEO service for small businesses. It reads your Google Search Console data, decides which pages to improve, and makes the changes through this plugin. Every change is recorded on the Noboru-kun side together with the previous value, so it can be reverted at any time from the customer dashboard.

This plugin is the connector. It does nothing until you connect it with a connection code issued in your Noboru-kun dashboard. After connecting, it adds signed REST endpoints that let Noboru-kun:

* list published posts and pages, and read their SEO title and meta description;
* update the SEO title and meta description of a post or page (written to Yoast SEO, Rank Math or SEOPress when one of them is active; otherwise stored by this plugin and printed in the page head);
* add alt text to images in the media library that have none (shown in post content at display time only; post content itself is not modified);
* add basic Organization structured data (JSON-LD) to the front page, only when no other SEO plugin outputs it;
* report basic site settings (search engine visibility, permalink structure, HTTPS) for the monthly health check;
* for the upper plan, create posts, and switch posts created by this plugin between published and draft. Posts you wrote yourself are never changed.

If a value was edited by hand after Noboru-kun changed it, Noboru-kun does not overwrite it.

Every request from Noboru-kun is signed with a secret shared only between your site and Noboru-kun (HMAC-SHA256, valid for 5 minutes). Requests without a valid signature are rejected.

== External services ==

This plugin connects to Noboru-kun, a service operated by GH Service Co., Ltd. (Give Hope Studio), Japan. It is required for the plugin to work.

* When you press "Connect" on Settings > Noboru-kun, the plugin sends the connection code you entered, your site's home URL, the plugin version, the name of the active SEO plugin, and a newly generated shared secret to https://asia-northeast1-noboru-10a89.cloudfunctions.net/wpPair .
* After that, Noboru-kun sends signed requests to this site's REST API to read and update the data listed above. The plugin itself does not send any other data.
* Noboru-kun also reads your public pages, the way a search engine does, for the monthly health check.

Terms of service: https://seo.givehopestudio.app/terms
Privacy policy: https://seo.givehopestudio.app/privacy

== Installation ==

1. Install and activate the plugin.
2. Open Settings > Noboru-kun.
3. Enter the connection code shown in your Noboru-kun dashboard and press "Connect".

Alternatively, press "Connect WordPress" in your Noboru-kun dashboard. WordPress asks you (an administrator) to approve a one-time Application Password for Noboru-kun. Noboru-kun uses it only to activate this plugin and send the connection code, then deletes that Application Password right away. Your login password is never shared.

== Frequently Asked Questions ==

= Do I need a Noboru-kun account? =

Yes. The plugin is a connector for the Noboru-kun service and does nothing on its own.

= How do I undo a change? =

Use the "Revert" button in your Noboru-kun dashboard, or edit the value by hand. To stop all changes, press "Disconnect" on Settings > Noboru-kun or deactivate the plugin.

= What happens when I delete the plugin? =

The connection settings are deleted. Titles, descriptions, alt text and posts that were already changed stay as they are, because they are part of your site's content.

== Changelog ==

= 0.4.0 =
* Added a connect route for the one-click "Connect WordPress" button. It requires a logged-in administrator (Application Password approved by the site owner) and only accepts a connection code.

= 0.3.2 =
* Sitemap status now uses the core WP_Sitemaps API instead of calling a core filter.

= 0.3.1 =
* Admin notices no longer use URL parameters. Structured data is re-encoded on output. Added uninstall cleanup.

= 0.3.0 =
* Articles for the upper plan: create a post, and switch only posts created by this plugin between published and draft.

= 0.2.0 =
* Site health check, image alt text and site structured data.

= 0.1.0 =
* First version.
