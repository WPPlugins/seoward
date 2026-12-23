=== SEOWard: Lean SEO, Schema and Redirects ===
Contributors: omniswp
Tags: seo, schema, redirects, xml sitemap, meta description
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lean SEO with no Pro version: titles, schema, sitemaps, redirects and a page inspector, plus AI agents with permissions and a change log.

== Description ==

SEOWard is a lean SEO plugin with no Pro version, no licence key and no feature held back for a paid tier. It sets your page titles, meta descriptions, robots rules, canonical URLs and structured data from templates you set once, lets you say something different on any page, and shows you what search engines really receive.

= What makes SEOWard different =

* **No Pro version.** Redirects, the bulk editor, schema, share cards, importers and the page inspector are all free. There is nothing to unlock and nothing to renew.
* **Nothing added to your pages.** No scripts, no stylesheets, no credit comment. SEOWard only prints the tags search engines read.
* **See what search engines see.** Inspect a page fetches it the way a visitor without an account gets it and compares it with what SEOWard meant to print: a second title tag from the theme, a stale page cache, a noindex header from the server, schema printed twice. Check every page does the same for the whole site, a few pages at a time, while you watch. No score, no traffic lights: a finding is there or it is not.
* **Safe for AI agents.** AI assistants such as Claude can read and fix your SEO through WordPress's own Abilities API and the official MCP Adapter. They work with the permissions of the person who connects them, you choose which abilities they may use (or read only), every change they make is logged, and page changes can be put back.
* **Works with WordPress, not around it.** Titles, robots and canonicals go through WordPress's own filters, sitemaps extend WordPress's own, and the inspector reads pages with WordPress's own HTML API.
* **Quiet admin.** No dashboard widgets, no admin bar menu, no upgrade prompts, no rating requests. The only notice outside SEOWard's own screens is a warning if a live site is still asking search engines to stay away.

= Features =

* Title and description templates for the home page, every public post type, taxonomy and post type archive, author, date and search pages, and the 404 page, with tokens such as {title}, {site} and {excerpt}.
* Per page and per term: title, description, noindex, nofollow, nosnippet, canonical URL, a shorter breadcrumb title, the main category, and extra robots rules (noimageindex, max-snippet and others).
* A search result preview in the block editor, measured in real pixel widths, plus the same fields in the Classic Editor and on category, tag and term screens. An optional focus keyword shows where the phrase appears, without a score.
* Site checks and the page inspector: one list of what is worth fixing across the site, and what each page really sends to search engines.
* Bulk editor: every page's search title and description in one list, with missing, duplicate and over-long ones flagged, plus an SEO column and Quick Edit fields on the Posts, Pages and category lists.
* XML sitemaps built on WordPress's own: noindex pages left out, lastmod added, post types and taxonomies to leave out, at the familiar /sitemap_index.xml address.
* Schema for who runs the site (organisation, local business or person, with legal name, parent company, contact points, offices and topics) and for each page (article, product, software, web app, video, how-to, FAQ, service, event, person, business location, and page types such as About and Contact). Custom JSON-LD on any page, and schema templates that print on every page matching your rules. Each type says honestly whether Google still shows a special result for it.
* Social sharing tags, with 1200 by 630 JPEG share cards made from your images, and JPEG or PNG stand-ins for AVIF and WebP.
* Redirects: 301, 302, 307, 410 and 451, exact or by pattern, added by hand or automatically when a page, post or category gets a new address. An optional 404 log (off by default). Imports redirects from Redirection, Rank Math and Yoast SEO Premium.
* Imports titles, descriptions, robots rules and settings from Yoast SEO, Rank Math (schema included), All in One SEO, SEOPress, The SEO Framework and Slim SEO, plus focus keywords and main categories where the other plugin keeps them, without changing their data.
* AI agents: 22 abilities for AI assistants, an AI agents screen with connection steps, an on and off switch for each ability, a read-only mode and a log of every change agents made.
* AI crawler controls (training, AI search and assistants, each on its own), robots.txt rules, site verification codes, optional llms.txt and optional IndexNow submissions.
* Change history: each page keeps its last 10 SEO changes, whoever or whatever made them, and any of them can be put back.
* Image alt text: a list of images without it, decorative marks, and pages that pick up alt text added to the media library later.
* Breadcrumbs block and shortcode, matching the breadcrumb schema, and a plain link that lets readers add the site to their Favorites on Google.
* For agencies: choose who may change SEO fields, copy settings between sites as a blueprint file, and WP-CLI commands (wp seoward import, export, inspect, redirects, blueprint).
* Works with Bricks, Elementor, Breakdance, Oxygen and Divi page text, WooCommerce, Polylang and WPML.

== Installation ==

1. Install SEOWard from Plugins, Add New, or upload the zip under Plugins, Add New, Upload Plugin, and activate it.
2. Titles, descriptions, canonicals, schema and sitemaps work straight away from sensible templates. Open SEOWard, Site checks to see what is worth fixing.
3. Moving from another SEO plugin? Run SEOWard, Import first, check the result, then deactivate the other plugin. SEOWard prints nothing while it is still active.

== Frequently Asked Questions ==

= Does SEOWard have a Pro version? =

No. Everything in SEOWard is free.

= Can I run it alongside another SEO plugin? =

SEOWard detects the common SEO plugins and prints nothing while one is active. Import their titles and descriptions under SEOWard > Import (or with `wp seoward import`), then deactivate the other plugin. SEOWard is not affiliated with any other SEO plugin.

= My theme ignores the titles. =

Your theme writes its own title tag. SEOWard sets titles on every block theme and on classic themes that declare "title-tag" support, which almost every modern theme does; the Settings screen tells you if yours does not.

= Does SEOWard contact any outside service? =

Not unless you turn on IndexNow, or press an AI "Suggest" button on a site with its own AI provider (see below). SEOWard collects nothing about your visitors.

= Will it slow my site down? =

No front-end scripts or stylesheets at all, and a few kilobytes of tags in the head of a page. Once WordPress's object cache is warm, printing them runs no database queries of its own. Settings live in a few small options. The only custom table holds redirects.

= Will it ever nag me, show ads or ask for a review? =

No. There are no dashboard widgets, no admin bar menu, no upgrade prompts and no rating requests. The only notice outside SEOWard's own screens warns you if a live site still asks search engines to stay away.

= Does it work with my page builder? =

SEOWard reads page text from Bricks, Elementor, Breakdance, Oxygen and Divi for descriptions and checks, and reads Bricks' own SEO fields as fallbacks. The breadcrumbs shortcode works in any builder.

= Does it work with WooCommerce, Polylang and WPML? =

Yes. The Shop page's own fields title the shop, cart and checkout pages stay out of the sitemap, and WooCommerce's product data is linked into SEOWard's structured data rather than repeated. With Polylang or WPML, each translated page has its own fields and the templates you write can be translated.

= Which schema types get a special result in Google? =

The Schema tab says so for each type. Google stopped showing FAQ results in 2026 and how-to results in 2023; those types still help other search engines and AI assistants understand the page, and SEOWard says that plainly instead of promising a result.

= Can I stop AI companies using my site? =

You can ask them to stay away, under SEOWard > Settings, AI crawlers: block AI training, AI search, or assistants fetching pages for a user, each on its own. Search engines are never affected. Google's AI Overviews come from its ordinary crawler and are controlled in Google Search Console.

= Can AI assistants manage SEOWard? =

Yes, through the WordPress Abilities API (WordPress 6.9 and later) and the official MCP Adapter plugin: 22 abilities that read and change titles, descriptions, schema, redirects, image alt text and settings, and inspect pages. SEOWard > AI agents shows what is in place, how to connect Claude Desktop, Claude Code or Cursor, and lets you switch each ability off or allow reading only. Agents work with the same permissions as the person they work for, every change they make is logged, and page changes can be put back from the page's history. SEOWard never creates users, passwords or connections by itself.

= Does SEOWard give my site an SEO score? =

No. Site checks and the page inspector list what is worth fixing and where, and say nothing when there is nothing to fix. Scores reward chasing a number rather than fixing what search engines actually see.

= Does llms.txt help my rankings? =

No. Google has said its search does not use llms.txt, and most AI crawlers do not read it yet. It is off by default; turn it on under SEOWard > llms.txt if you want AI assistants that do read it to find a clean summary of your site.

== External services ==

**IndexNow** (off by default; SEOWard > Settings > IndexNow). When you turn it on, SEOWard sends the addresses of pages you publish, update or unpublish, and on request every indexable page, to the IndexNow API at https://api.indexnow.org/indexnow, which shares them with participating search engines (such as Bing, Yandex, Seznam and Naver). Only page addresses, your site's host name and a key that proves the site is yours are sent; nothing about visitors or users. Nothing is sent while "Discourage search engines" is on. IndexNow terms: https://www.indexnow.org/terms. Privacy policy of the API operator (Microsoft Bing): https://privacy.microsoft.com/privacystatement.

**AI suggestions** (only on WordPress 7.0 and later, only when the site owner has set up an AI provider under Settings, Connectors, and only when you press "Suggest a title" or "Suggest a description"). The page's title and text, the site name and any focus keyword are sent to that provider through WordPress's own AI Client, under the provider's terms and privacy policy, which the site owner accepted when connecting it. SEOWard runs no AI service and sends nothing anywhere else.

**Your own pages** (Site checks, Inspect a page, Check every page, and the Rank Math import comparison). When you press one of these, SEOWard fetches pages of your own site, the way a visitor without an account sees them, to read what search engines receive. Nothing is sent anywhere else.

**AI agents** (SEOWard, AI agents). The screen shows commands you can copy into an AI app (for example the MCP Adapter's `@automattic/mcp-wordpress-remote` helper, run by that app on your computer). SEOWard itself runs and fetches nothing there; your AI app connects to your site with an application password you create.

The Bulk editor's "Test in Google" and "Validate schema" links open Google's Rich Results Test and validator.schema.org in a new tab only when you click them; SEOWard itself sends them nothing.

== Screenshots ==

1. The search preview in the block editor: what Google will show, measured in real pixel widths, with the focus keyword checks.
2. Inspect a page: what search engines really receive from a page, compared with what SEOWard prints.
3. Site checks: what is worth fixing across the site and where, with no score.
4. AI agents: whether the Abilities API and MCP Adapter are in place, and how to connect Claude, Cursor or Claude Code.
5. AI agents: which abilities agents may use, and every change they made.
6. Bulk editor: every page's search title and description in one list, with missing, duplicate and over-long ones flagged.
7. Titles and meta: templates for every kind of page, with tokens such as {title} and {site}.
8. Schema: who runs the site, as an organisation, local business or person.
9. Redirects, added by hand, by an AI agent or automatically when an address changes.
10. AI crawlers: block AI training, AI search or AI assistants separately, without touching search engines.
11. Import from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework or Slim SEO, without changing their data.

== Changelog ==

= 1.0.5 =
* First release on WordPress.org.
* Titles, meta descriptions, robots rules and canonical URLs from templates, with per-page and per-term fields in the block editor, the Classic Editor and on term screens.
* Schema for who runs the site and for each page (article, product, software, video, how-to, FAQ, service, event, person, business location and page types), custom JSON-LD and schema templates.
* XML sitemaps built on WordPress's own, social sharing tags and share cards, breadcrumbs.
* Redirects (301, 302, 307, 410, 451) with automatic redirects on address changes and an optional 404 log.
* Site checks and a page inspector that show what search engines really receive. No score.
* Bulk editor, image alt text list, change history per page.
* Imports from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework and Slim SEO, and redirects from Redirection, Rank Math and Yoast SEO Premium.
* 22 abilities for AI agents through the WordPress Abilities API, with per-ability switches, a read-only mode and a log of agent changes.
* AI crawler controls, robots.txt rules, verification codes, optional llms.txt and optional IndexNow.
