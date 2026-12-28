=== Powerbeans – Text to Speech Audio Player for Publishers ===
Contributors: ericzucho, powerbeans
Tags: text to speech, tts, audio player, text to audio, accessibility
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Text to speech for news sites. Add AI audio to your posts with a player. Reach people who'd rather listen, boost engagement, and earn new ad revenue.

== Description ==

The Powerbeans Player turns every post you publish into natural-sounding audio, with a player above the text. Readers who'd rather listen, like commuters, multitaskers and people with low vision, get every article in the format that suits them, and they stay on your site longer. Publishers with the player see an average of 155% more time on site, 33% lower bounce rates and 45% more articles read per session.

Audio can also bring in money. Make it a reason to subscribe (subscriber-only audio is in beta), or let Powerbeans sell ads in the player and share the revenue with you. Sites with enough traffic can use the player for free, with the ad revenue covering the plan.

= How it works =

1. Install and activate the plugin.
2. Go to Settings → Powerbeans, click Connect to Powerbeans, and log in or create an account.
3. Publish a post. Its audio is ready in less than a minute, and the player appears above the text.

= What you can do =

* **Summary or full article.** Listeners hear a short audio summary, the full text, or both. Summaries get 5.3 times more plays than full-length audio.
* **Audio on every new post,** created when you publish or only on the posts you choose.
* **A player that fits your site.** Set its colors, texts and voice, and place it above the text or anywhere with a block or shortcode.
* **Carousel.** When an article ends, the next relevant one starts, so people keep listening. Listeners finish 2.9 times more audios per session.
* **Ad revenue.** Powerbeans sells audio and display ads in the player and shares the revenue with you. Our team sets it up with you.
* **Stats.** See plays, listening time and ad revenue in the Powerbeans dashboard.
* **Audio that matches the text.** Regenerate it after you edit a post.
* **Your archive, too.** Add audio to the posts you published before installing the plugin.

= Audio that reads like a person =

Text to speech often stumbles on raw text. Before an article becomes audio, Powerbeans rewrites numbers, prices and dates the way they are spoken. "$4.5M" is read as "four point five million dollars", and "Dr. Smith" as "Doctor Smith".

The player reads posts in more than 40 languages, with regional accents for Spanish, English, French and Portuguese. See the full list at [help.powerbeans.ai](https://help.powerbeans.ai).

= Works with your site =

The player works with any theme and with these page builders: Elementor, WPBakery, Divi 4, Avada, tagDiv, Enfold, Cornerstone, Beaver Builder and SiteOrigin. Divi 5, Bricks, Oxygen and Breakdance are not supported yet.

Powerbeans creates audio for posts, not pages. Password-protected posts are never sent.

= Tokens and plans =

A full-length audio uses 5 tokens, and an audio summary uses 1. New accounts get 10 free tokens to try it on their own posts. Paid plans start at $100 a month, and sites with enough traffic can use the player for free with Free via Ads: the ad revenue covers the plan. [See plans](https://powerbeans.ai/pricing)

= Requirements =

* WordPress 6.2 or later
* PHP 7.4 or later
* A public site served over HTTPS

== Installation ==

1. In WordPress, go to Plugins → Add New, search for Powerbeans, then install and activate it.
2. Go to Settings → Powerbeans and click Connect to Powerbeans.
3. Log in or create a Powerbeans account, approve your site, and publish a post.

== Frequently Asked Questions ==

= Do I need a Powerbeans account? What does it cost? =

Yes. The plugin connects your site to Powerbeans, which creates and hosts the audio. New accounts get 10 free tokens to try it. After that, paid plans start at $100 a month, and sites with enough traffic can use the player for free with Free via Ads: the ad revenue covers the plan. [See plans](https://powerbeans.ai/pricing)

= Which languages and voices are available? =

The player reads posts in more than 40 languages, with regional accents for Spanish, English, French and Portuguese. See the full list at [help.powerbeans.ai](https://help.powerbeans.ai). When you connect your site, you choose the language and accent your articles are written in.

= How long does the audio take? =

Usually less than a minute after you publish. The Audio column in your posts list shows when it's ready, and readers don't see the player until then.

= Does it work with my theme or page builder? =

It works with any theme, and with Elementor, WPBakery, Divi 4, Avada, tagDiv, Enfold, Cornerstone, Beaver Builder and SiteOrigin. Divi 5, Bricks, Oxygen and Breakdance aren't supported yet.

= Can I put the player somewhere else? =

Yes. By default it sits above the text. To choose the spot, add the Powerbeans player block or the `[powerbeans_player]` shortcode to a post or to your single post template, and the player shows only there.

= What about posts I published before installing the plugin? =

Go to Settings → Powerbeans → Older posts and send them. Each post uses tokens, and sending stops on its own when you run out.

= What happens if I edit a post? =

The audio stays as it was. To update it, click Regenerate audio in the post's Powerbeans audio box, or turn on automatic regeneration in Settings → Powerbeans. Regenerating uses tokens.

= What happens when I run out of tokens? =

New posts wait without audio, and the audio you already have keeps playing. Posts without audio don't show the player, so readers never see an empty one. To keep creating audio, choose a plan on the Powerbeans dashboard.

= What data is sent to Powerbeans? =

For each post: its title, text, URL, featured image and main category. When you connect, your WordPress admin email, so the signup form comes filled in. The details are in the External services section below and in our [Privacy Policy](https://powerbeans.ai/privacy-policy).

= My posts are behind a paywall. Can the audio be locked too? =

Soon. Subscriber-only audio is in beta. Until it's out, anyone who has a post's URL can listen to its audio, even if the text is for subscribers only. To keep restricted posts out, turn off automatic audio for them or exclude them with the `powerbeans_is_eligible` filter. Password-protected posts are never sent to Powerbeans.

= Does it work with any page? =

No, only with posts.

== Screenshots ==

1. Settings → Powerbeans shows your plan, the tokens you have left and when audio is created.
2. The player sits above the text of every post that has audio.
3. Create or regenerate a post's audio from the Powerbeans audio box in the editor.
4. The Audio column shows which posts have audio and which are still waiting.
5. Older posts adds audio to the posts you published before installing the plugin.
6. The Powerbeans player block puts the player anywhere in a post or template.

== External services ==

This plugin connects to Powerbeans (https://powerbeans.ai), a service that turns your posts into audio and hosts the player. Data goes to Powerbeans in these cases:

* When you click Connect to Powerbeans, you go to dashboard.powerbeans.ai to log in and approve the site. The link carries your site's address, your WordPress and plugin versions, and your WordPress account's email, which fills in the signup form if you don't have an account yet.
* While connected, the plugin reads your plan and the tokens you have left from the Powerbeans API.
* When you publish a post, or send older posts, the plugin sends the post's title, text, URL, featured image URL and main category to the Powerbeans API to create the audio.
* On posts with audio, the player is a script loaded from the Powerbeans CDN (cdn.powerbeans-ai.com). It runs in your visitors' browsers and asks the Powerbeans API for the audio of the page, so their IP address and the page's URL reach Powerbeans.

Anyone who has a post's URL can play its audio. Password-protected posts are never sent. If a membership or paywall plugin restricts some of your posts, turn off automatic audio or exclude those posts with the `powerbeans_is_eligible` filter.

Powerbeans [Terms and Conditions](https://powerbeans.ai/terms-and-conditions) · [Privacy Policy](https://powerbeans.ai/privacy-policy)

== Changelog ==

= 0.1.0 =
* Connect to Powerbeans, account status, disconnect.
* Send posts to Powerbeans when they are published.
* Player above posts, or anywhere with the Powerbeans player block or the [powerbeans_player] shortcode.
* Audio column in the posts list.
* Create audio for older posts from the settings page, stopping when tokens run out.
* Audio box in the post editor: status, create audio, regenerate after edits.
* Settings to create audio on publish or by hand, and to regenerate after edits automatically or by hand.
