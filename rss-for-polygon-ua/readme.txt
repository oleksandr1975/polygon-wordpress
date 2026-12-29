=== RSS for POLYGON.UA ===
Contributors: polygonua
Tags: news, rss, feed, aggregator, ukraine
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A ready-made news feed for the Ukrainian news aggregator POLYGON (polygon.ua). Works right after activation.

== Description ==

POLYGON (polygon.ua) is a Ukrainian news aggregator. It groups articles from different outlets into stories and sends readers to the outlet's own site to read the article.

This plugin is for news sites that want their articles to appear in POLYGON. It adds a feed at `/polygon.xml` that contains exactly what the aggregator needs, so you do not have to tune the standard WordPress feed.

The plugin interface is in Ukrainian, because POLYGON works with Ukrainian-language outlets only.

= What the feed contains =

* The 50 latest published posts: title, link, date of publication and date of the last edit.
* The full text of each article, without shortcodes, ad blocks and "read also" inserts.
* The featured image, the categories and the author.
* The site avatar, so your outlet is shown with the right logo.
* Posts in Ukrainian only, when the site uses Polylang or WPML.

= What you can set up =

* Which categories go to POLYGON. Untick horoscopes, advertising or greetings.
* A "Do not send to POLYGON" checkbox for a single post.
* The avatar of the outlet.

= Connection check =

The settings page has a "Check connection" button. It asks POLYGON whether it can open your feed and tells you, in plain words, what to fix: for example, articles without a featured image.

If your outlet is not in POLYGON yet and the feed is fine, you can apply right from the plugin. The plugin then shows what happened to the application: waiting, under review, or declined and why.

Being in the feed does not mean being in POLYGON: the POLYGON editors decide which outlets are shown.

= What the plugin does not do =

* It does not show anything to your readers and adds no links or badges to your site.
* It does not track visitors and sends nothing in the background.
* It does not change the standard WordPress feeds.

== External services ==

This plugin connects to the POLYGON server at `https://polygon.ua` . It does so only when an administrator presses a button on the plugin settings page. Nothing is sent automatically.

**"Check connection" button.** The plugin sends the address of your site, the address of the feed and a one-time code. POLYGON then opens `/?polygon_feed=CODE` on your site to make sure the request really came from it, reads the feed and answers.

**"Send application" button.** In addition to the above, the plugin sends what you typed into the form: the name of the outlet, the publisher, the contact person, the e-mail and, if you filled it in, the phone number. The POLYGON editors use them to answer you.

No data about your readers, visitors or other users is sent.

The service is provided by POLYGON: [terms of use](https://polygon.ua/help/legal/terms-of-use), [privacy policy](https://polygon.ua/help/legal/privacy).

Apart from that, POLYGON reads the public feed `/polygon.xml` the same way any feed reader does.

== Installation ==

1. Install the plugin from the "Plugins" screen and activate it.
2. The feed is ready at `https://your-site/polygon.xml`. If the site does not use pretty permalinks, the address is `https://your-site/?polygon_feed=1`.
3. Open "Settings → POLYGON.UA" to choose categories and the avatar and to check the connection.

== Frequently Asked Questions ==

= Do I have to register anywhere? =

No. The feed works without registration. To be shown in POLYGON, apply from the plugin settings page.

= Will the plugin slow my site down? =

No. The feed is built once and cached; it is rebuilt when you publish or edit a post. Nothing is added to the pages your readers see.

= Does it work with cache plugins and page builders? =

The feed is served before the theme and tells cache plugins not to cache it. The article text is taken from the post content and cleaned from shortcodes.

= Why is a post missing from the feed? =

Check that it is published, is not password protected, its category is ticked on the settings page and the "Do not send to POLYGON" checkbox is off.

= My site is in two languages. What goes to POLYGON? =

Only posts in Ukrainian, if the site uses Polylang or WPML.

= What is removed when I delete the plugin? =

All plugin settings and the per-post marks.

= Where do I get help? =

Write to us: [support for partners](https://polygon.ua/help/for-media/support).

== Screenshots ==

1. The settings page: the feed address, the connection with POLYGON, the avatar and the categories.
2. The answer of the connection check.
3. The application form.
4. The checkbox in the post editor.

== Changelog ==

= 0.5.2 =
* The first version prepared for the WordPress plugin directory.

== Upgrade Notice ==

= 0.5.2 =
The first public version.
