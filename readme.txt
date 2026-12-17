=== AxiomSoftware Autopost and Share Scheduler ===
Contributors: josephmosley
Tags: social media, auto post, schedule posts, bluesky, instagram
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Auto-share and schedule posts to Bluesky, X, Facebook, Instagram and Discord. Restyle every screen with AxioStyle Design.

== Description ==

AxiomSoftware Autopost and Share Scheduler posts to your social accounts straight from WordPress. Publish on your blog and it's shared for you, or write a social post, pick the places and the time, and it goes out on schedule.

It's built for people who aren't technical. Every platform has a step-by-step setup page in the plugin, every connection has a test button, and a Status page tells you in plain words if anything would stop your posts from going out.

= Where it posts =

* **Bluesky**: text, pictures and proper link preview cards (free).
* **X (Twitter)**: text, pictures and links. X charges for posting through its API; the setup guide explains how that works.
* **Facebook Pages**: text, pictures and link previews (free).
* **Instagram** (professional accounts): picture posts with captions (free).
* **Discord**: posts into any channel through a webhook (free).

= Share new blog posts automatically =

* Turn on Auto-share and every new post goes out a few minutes after you publish, so you have time to fix a typo.
* Write the wording once with placeholders like {title}, {excerpt} and {tags}. The summary is shortened word by word to fit each platform's limit.
* Use a link preview card, or post the featured image.
* Choose which post types and categories are shared.
* Every post gets a "Share on social" box: share it, skip it, or write its own text. There's also a "Share now" button and a "Share now" link in the posts list.

= Write and schedule posts =

* One text for every platform, or a different text for any of them.
* Add a link (or pick one of your posts) and a picture from your Media Library.
* Live character counts for each platform. X counts links as 23 characters, just like X does.
* Post now, or schedule for any date and time in your site's time zone.
* The Queue shows what's coming up. Edit, post early or cancel. History shows what went out and where, with links, "Try again" for anything that failed and "Use again" to repost.

= Hashtags and placeholders =

* Save hashtag groups and use them as {#name}: all of the hashtags, or a few picked at random so posts don't all look the same.
* Save bits of text you use a lot, like a sign-off, and use them as {name}.
* Built-in placeholders like {site}, {date} and {day}. Everything is on one page, and you can click any placeholder to copy it.

= Reliable =

* Temporary problems (a site that's down for a moment) are retried automatically, without ever posting twice where it already worked.
* Pictures are resized automatically for each platform.
* The Status page checks your site's scheduler, time zone and image tools, and warns about late posts.
* Passwords and keys are saved encrypted with your site's own security keys.

= AxioStyle Design: change the look without opening a file =

Changing how a plugin looks usually means digging through its files, or right-clicking things in your browser and guessing which class name does what. AxioStyle puts all of it in one place under AxiomSoftware Social > Design.

* **Selectors tab (free):** every class name the plugin uses, grouped by screen and part ("Queue: post cards", "Compose: places to post"), each with a plain-English note on what it styles.
* Search by what you see ("queue", "button", "badge") or by a class name you found with Inspect.
* Click any selector to copy it.
* **CSS tab (Pro):** the plugin's CSS split into small labeled boxes, one per part of the screen, with tips under each box such as "raise the padding for more room inside the card". Type your changes, then Save that box or Save all. Reset puts any box back to the original, and your changes survive updates.

= Pro =

[AxiomSoftware Autopost and Share Scheduler Pro](https://flyingmittshockey.com/product/axiomsoftware-autopost-and-share-scheduler-pro/) is an optional add-on that adds video posts (Reels on Facebook and Instagram, Shorts on YouTube, video on Bluesky, X and Discord), YouTube and TikTok (as drafts), a video pool, content tags, a post builder, re-sharing older posts, image cards, a calendar, approvals, sharing rules by category, post stats, and the AxioStyle CSS editor (edit the plugin's styles block by block, with Save and Reset on every block). Everything listed above is free and stays free.

= Trademarks =

AxiomSoftware Autopost and Share Scheduler is an independent plugin. It is not affiliated with, endorsed by or sponsored by Bluesky, X Corp., Meta Platforms (Facebook, Instagram) or Discord. Those names are trademarks of their owners and are used here only to describe which services the plugin can post to.

== External services ==

This plugin connects to the services below, only the ones you set up, and only to sign in and publish what you ask it to.

= Bluesky =
Used to sign in with your app password and publish posts. Sent: your handle, app password, the post text and picture, when you test the connection or post. For a link post without a picture, the plugin reads that link's page (title, description, picture) to build Bluesky's preview card. Service: https://bsky.social — Terms: https://bsky.social/about/support/tos — Privacy: https://bsky.social/about/support/privacy-policy
The Status page's "Run checks again" button also contacts https://bsky.social/xrpc/_health once to check that your site can reach the internet (nothing about you or your site is sent).

= X (Twitter) =
Used to check your keys and publish posts on your X account. Sent: your four API keys (to sign each request) and the post text, when you test or post. X charges for API use from credits you buy from X; this plugin doesn't charge anything. Service: https://api.x.com — Terms: https://developer.x.com/en/developer-terms/agreement-and-policy — Privacy: https://x.com/en/privacy

= Meta (Facebook and Instagram) =
Used to connect your Facebook Page and the Instagram account linked to it, and to publish posts. Sent: your Meta App ID and App Secret and the token you paste (to get a Page token), then the post text and, for Instagram, the address of a temporary copy of the picture on your site (Instagram downloads it; the copy is deleted right after). Service: https://graph.facebook.com — Terms: https://developers.facebook.com/terms/ — Privacy: https://www.facebook.com/privacy/policy/

= Discord =
Used to publish posts into the channel of the webhook you add. Sent: the post text, picture and the display name you choose, when you test or post. Service: https://discord.com — Terms: https://discord.com/terms — Privacy: https://discord.com/privacy

= Our website (only if you click) =
The "Go Pro" and "Learn more" links open the AxiomSoftware Autopost and Share Scheduler Pro page on https://flyingmittshockey.com in your browser. Nothing is sent from your site automatically; the links only open when you click them. Terms: https://flyingmittshockey.com/terms-and-conditions/ — Privacy: https://flyingmittshockey.com/privacy-policy/

= Our support desk (only when you click Send) =
The plugin's Support page has a short form. When you click Send, your name, email, subject and message, plus the site details shown on that page (site address, WordPress, PHP and theme versions, this plugin's version, and the list of active plugins only if you tick that box), go to our support desk at https://flyingmittshockey.com so we can reply. Nothing is sent until you click Send. Terms: https://flyingmittshockey.com/terms-and-conditions/ — Privacy: https://flyingmittshockey.com/privacy-policy/

== Installation ==

1. In WordPress, go to Plugins → Add New, search for "AxiomSoftware Autopost and Share Scheduler", then click Install and Activate.
2. Go to AxiomSoftware Social → Setup and follow the steps for each platform you want.
3. Open AxiomSoftware Social → Connections, paste in your details and click "Test".
4. Check AxiomSoftware Social → Status. Everything should be green.
5. Write your first post on the Compose tab, or turn on Auto-share.

== Frequently Asked Questions ==

= Do I need to pay for anything? =
No. The plugin is free. Bluesky, Facebook, Instagram and Discord are free to post to. X charges for posting through its API, billed by X from credits you buy from them. The X setup page explains exactly how it works.

= Is my password safe? =
For Bluesky you use an app password, not your real password, and you can cancel it any time in Bluesky. All passwords and keys are saved encrypted on your own site, and are only sent to the service they belong to.

= Why didn't my scheduled post go out on time? =
WordPress runs scheduled jobs when someone visits your site. On quiet sites that can make posts late. The Status page tells you if this is happening, and Setup → Posting on time shows how to add a server cron job so posts go out exactly on time.

= Why can't Instagram post from my test site? =
Instagram downloads the picture from your website, so your site has to be on the public internet. Sites on your own computer (like localhost) can't be reached by Instagram.

= Can I post different text to each platform? =
Yes. In Compose, open "Different text for a platform". In Auto-share, you can set a different template for each platform.

= Will it share my old posts when I turn on Auto-share? =
No. Only posts published after you turn it on are shared, and each post is only auto-shared once. You can share any older post by hand with "Share now".

= How do I change how the plugin looks? =

Go to AxiomSoftware Social > Design. The Selectors tab lists every class name the plugin uses and what it styles, so you know exactly what to target. With Pro, the CSS tab lets you edit the plugin's styles block by block, right there, with a Reset button on every block.

= What happens to my data if I delete the plugin? =
Deleting the plugin from the Plugins page removes its settings, saved keys, queue and history. Your posts on social media aren't touched.

== Privacy ==

This plugin doesn't track you or your visitors and doesn't add anything to the front of your site. It stores your connection details (encrypted), your queued posts and their history in your own WordPress database, and only sends data to the services you connect, when you post or test a connection. See "External services" above for exactly what is sent where.

== Screenshots ==

1. Compose: one post for every platform, with live character counts and scheduling.
2. The Queue: everything that's coming up, with auto-shared posts previewed the way they'll go out.
3. History: what went out where, with links to each post.
4. Auto-share: share new blog posts automatically, worded your way.
5. The "Share on social" box in the post editor.
6. Hashtags & Placeholders: hashtag groups, saved text and built-in placeholders in one place.
7. Connections: connect each platform and test it with one click.
8. Setup: step-by-step instructions for every platform.
9. Status: checks that your site can post on time.
10. AxioStyle Design: every class name the plugin uses, grouped by screen, with what each one styles. Search it, and click to copy.
11. AxioStyle CSS tab: what the block-by-block CSS editor in Pro does.

== Changelog ==

= 1.0.5 =
* New: AxioStyle Design page (AxiomSoftware Social > Design). The Selectors tab lists every class name the plugin uses, grouped by screen, with what each one styles, a search box and click-to-copy.
* The admin stylesheet is now split into labeled blocks and written one setting per line, so it's easy to read and to override.

= 1.0.4 =
* Page scripts now load as enqueued files instead of inline code.
* Bluesky link previews only fetch public http(s) pages and pictures, with redirects checked and a size limit.
* Forms read only the fields they use, each cleaned as it's read.

= 1.0.3 =
* New: a Support page with a short form that sends your question to our support desk (only when you click Send).

= 1.0.2 =
* New name: AxiomSoftware Autopost and Share Scheduler (the menu is now "AxiomSoftware Social"). Nothing else changes.

= 1.0.1 =
* For add-ons: each platform can get its own link (apss_platform_link), and add-ons can send a post themselves, for example with a video (apss_pre_send).

= 1.0.0 =
* First public release.
* Post to Bluesky, X, Facebook Pages, Instagram and Discord, now or on a schedule.
* Auto-share new posts with templates, placeholders and per-post choices.
* Hashtag groups, saved text and placeholders.
* Queue and history with automatic retries.
* Step-by-step Setup guide, connection tests and Status checks.

== Upgrade Notice ==

= 1.0.5 =
Adds the AxioStyle Design page: every class name the plugin uses, with what it styles.

= 1.0.2 =
The plugin has a new name. Your settings and scheduled posts stay as they are.

= 1.0.1 =
A small update for add-ons. Nothing changes in how your posts go out.

= 1.0.0 =
First public release.
