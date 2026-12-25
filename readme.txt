=== Converseo - Topical Authority ===
Contributors: converseo, sh4lin, shahpreksha
Donate link: https://converseo.ai/
Tags: topical authority, seo, ai seo, analytics, elementor
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Topical authority suggestions in the editor, SEO and AI search audits, and Converseo tracking, visits and call bar on your site.

== Description ==

Converseo helps content teams build topical authority by providing AI-powered suggestions directly inside the editor. Use it in Gutenberg or Elementor to discover related topics and talking points while you write, keeping every article comprehensive and on-brief.

Learn more about Converseo at [converseo.ai](https://converseo.ai/).

**Key features**

* AI-generated topical authority suggestions and talking points
* Native integration with Gutenberg sidebar and Elementor panel
* Smart caching to avoid repeated API calls
* SEO and AI search audits: Converseo can read and fix titles, meta, schema, redirects, cache and security settings on a linked site
* Tracking: GA4, Google Ads, Microsoft UET and Clarity lead, phone and email events, set up from your Converseo account
* Visits: first-party page views for your Converseo nurture workspace, collected only after consent
* Mobile call bar: a fixed Call / Get a quote bar on phones and tablets

Tracking, visits and the call bar are configured in your Converseo account and switch on once your keys are verified. A site with nothing configured there outputs nothing on the front end.

**How it works**

1. Open your post or page in Gutenberg or Elementor
2. Enter or update your title
3. Click **Generate Suggestions** in the Converseo panel
4. Review the suggested topics and talking points to strengthen coverage

== Installation ==

1. Upload the `converseo` folder to `/wp-content/plugins/`
2. Activate the plugin through **Plugins** in WordPress
3. Open a post or page; the Converseo panel appears in the editor sidebar

== Frequently Asked Questions ==

= Does this work with Gutenberg? =
Yes. Converseo adds a Topical Authority panel to the Gutenberg editor sidebar.

= Does this work with Elementor? =
Yes. Converseo adds a Topical Authority section to Elementor Page Settings.

= Do I need to configure an API key? =
Yes. You need an API key and client secret to use this plugin. You can configure them under **Settings > Converseo**.

= How long are suggestions cached? =
Suggestions are cached for 24 hours to improve performance. You can clear the cache from **Settings > Converseo**.

= What data is sent to the API? =
For suggestions, only the page or post title is sent, with your API key and client secret for authentication. Linking the site sends its URLs and the WordPress and plugin versions, and audits return the content and settings Converseo asks for. See External services below for every call.

= What can Converseo change on my site? =
Once your API key and client secret are verified, the site is linked to Converseo. Converseo can then call this plugin's audit routes (under /wp-json/converseo/v1/) to read and update posts, SEO metadata (Yoast, Rank Math), redirects, cache and security plugin settings for SEO and AI search audits. Every call is signed with your credentials and recorded in a log on the site. Changing or removing the credentials unlinks the site.

= I already run the Converseo tracking, visits or call bar mu-plugins. =
Each module stays off while its mu-plugin is loaded, so nothing is output twice.

== External services ==

This plugin connects to the Converseo API for topical authority suggestions, site linking, module configuration and audits, and loads the front-end services listed below when they are configured in your Converseo account.

= Service details =

* **Service provider:** Converseo ([https://converseo.ai/](https://converseo.ai/))
* **Service URL:** [https://api.converseo.ai](https://api.converseo.ai)
* **Where to get keys:** in the [Converseo portal](https://portal.converseo.ai/): open your site, then Settings, then "WordPress plugin", then "Make a key"

= What data is sent and when =

* **Generating suggestions:** When a user clicks "Generate Suggestions" in the editor, the post or page title is sent to the API along with the API key and client secret for authentication.
* **Verifying credentials:** When a user clicks "Verify Credentials" on the settings page, and on admin pages after the credentials change, the API key and client secret are sent to confirm they are valid.
* **Fetching usage stats:** When the settings page is loaded and credentials are configured, the API key and client secret are sent to retrieve current API usage information.
* **Linking the site:** After the credentials are verified, after each plugin update and daily after that, the site URL, REST URL, plugin and WordPress versions and the list of audit abilities are sent to `api.converseo.ai/api/wordpress/site`.
* **Site configuration:** At most once an hour, while credentials are configured, the site URL is sent to `api.converseo.ai/api/wordpress/site-config` to fetch the tracking, visits and call bar settings for this site.
* **Audits:** When Converseo runs an audit, it calls this site; the plugin answers with the requested content and settings. Rendering checks fetch this site's own public pages and sitemap, and can return a page's full HTML.

= Services used on the front end when configured in Converseo =

* **Google Analytics 4 and Google Ads** (googletagmanager.com): when tracking is configured, gtag.js loads on public pages and lead, phone and email events are sent to Google. [Google Privacy Policy](https://policies.google.com/privacy), [Terms](https://policies.google.com/terms)
* **Microsoft Advertising UET** (bat.bing.com) and **Microsoft Clarity** (clarity.ms): only when their ids are configured. [Microsoft Privacy Statement](https://privacy.microsoft.com/privacystatement), [Clarity Terms](https://clarity.microsoft.com/terms)
* **Converseo nurture** (nurture.hare.agency): when visits are configured and a nurture key is set in wp-config.php (`CONVERSEO_NURTURE_TRACK_KEY`), page views (URL with only utm parameters, path, title, referrer, time) and a random first-party visitor id are sent after the visitor consents, through this site's own REST route. Do Not Track and Global Privacy Control are respected by default. [Privacy Policy](https://converseo.ai/privacy), [Terms](https://converseo.ai/terms/)

For topical authority suggestions, no post or page content is sent: only the title is transmitted.

= Legal =

* [Privacy Policy](https://converseo.ai/privacy)
* [Terms of Service](https://converseo.ai/terms/), including [the section on this plugin](https://converseo.ai/terms/#wordpress-plugin)

== Source Code ==

The JavaScript and CSS source files are located in the `assets/src/` directory of this plugin. The production-ready files in `assets/build/` are compiled from these sources using `@wordpress/scripts` and webpack.

To build from source:

1. Install dependencies: `npm install`
2. Build for production: `npm run build`

== Screenshots ==

1. Topical Authority panel in Gutenberg editor
2. Topical Authority section in Elementor page settings
3. AI-generated topic suggestions with talking points

== Changelog ==

= 1.2.0 =
* Audits can read the full HTML of this site's public pages
* The list of audit abilities is sent to Converseo right after a plugin update
* The settings page links to the Converseo portal, where keys are now made

= 1.1.1 =
* Links the converseo.ai terms of service, including the section on this plugin
* Fixes the Converseo icon gradient when the icon appears more than once in the editor
* Visits module: ignores malformed entries in the consent event and excluded path lists
* Clearer wording on what is sent for topical authority suggestions

= 1.1.0 =
* SEO and AI search audit routes for Converseo, signed with your credentials, on by default once keys are verified
* Tracking module: GA4, Google Ads, Microsoft UET and Clarity events from your Converseo settings
* Visits module: consent-based first-party page views for Converseo nurture
* Mobile call bar module
* Converseo branding

= 1.0.1 =
* Connects to the Converseo API

= 1.0.0 =
* Initial release
* Gutenberg editor integration
* Elementor page builder integration
* AI-powered topical authority suggestions
* Smart caching system
* Admin settings page

== Upgrade Notice ==

= 1.2.0 =
Lets Converseo audits read the full HTML of your public pages.

= 1.1.1 =
Small fixes to the editor icon and the visits module, and a link to the terms of service.

= 1.1.0 =
Adds Converseo audits, tracking, visits and the mobile call bar. Modules output nothing until they are configured in your Converseo account.

= 1.0.1 =
Connects to the Converseo API at api.converseo.ai.

= 1.0.0 =
Initial release of Converseo.
