=== Smappo Event Management ===
Contributors: smappo
Tags: events, tickets, ticketing, registration, event calendar
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell tickets for your Smappo events from your WordPress site. Guests buy without leaving the page.

== Description ==

Smappo Event Management shows the events you organize on [Smappo](https://smappo.com) on your WordPress site, always up to date, and lets your guests buy tickets or register right on the page.

* **Your events, always up to date.** Dates, places, prices and seats left come from your Smappo account and refresh by themselves every few minutes.
* **Buying without leaving your site.** The checkout opens over the page: your guests pay, get their tickets by email and are back on your site.
* **A block and a shortcode.** Add the «Smappo Events» block to any page, or the shortcode `[smappo_events]`. Grid or list, as many events as you like, your button colour and text.
* **A page for each event.** With photo, description, tickets and prices, seats left, and the details search engines read (schema.org Event).
* **Free events too.** The button says «Register» and guests sign up in a moment.
* **Your theme's look.** The events use your site's fonts and fit phones and computers.
* **Your language.** Italian, English, French, German, Spanish or Portuguese: as your site, or the one you choose in the settings. The checkout speaks it too.

= What you need =

A Smappo account with your events. For paid tickets, set up your Smappo account to receive payments.

= Privacy =

The plugin sets no cookies on your site and reads nothing about your visitors.

== External services ==

This plugin works with [Smappo](https://smappo.com), the event management platform where you organize your events: without it there would be no events to show and no tickets to sell.

* **When you press «Connect»** in Settings > Smappo Event Management, your server sends Smappo (smappo.com) your connection code and your site's address (so that the checkout may open over your pages). Nothing is sent before you enter a code.
* **Every few minutes**, your server asks Smappo (smappo.com) for your upcoming events, with your connection code, and receives their titles, dates, places, prices, seats left and the addresses of their images. Nothing about your visitors is sent.
* **When a visitor looks at your events**, their browser loads the events' images from Smappo.
* **When a guest presses the ticket button**, the checkout opens over your page (or on smappo.com, if you choose so), served by Smappo (smappo.com) in the language of your events: it is a Smappo page, and what the guest types there goes to Smappo.

Smappo's [terms](https://smappo.com/terms) and [privacy policy](https://smappo.com/privacy) apply to it.

== Installation ==

1. Install the plugin from Plugins > Add New, and activate it.
2. In Smappo, open Site & Social > WordPress plugin and copy your connection code.
3. In WordPress, open Settings > Smappo Event Management, paste the code and press «Connect».
4. Add the «Smappo Events» block to a page, or the shortcode `[smappo_events]`.

== Frequently Asked Questions ==

= Where do I find the connection code? =

In your Smappo account: Site & Social > WordPress plugin. The code is shown once: if you lose it, create a new one there and paste it in the plugin.

= Can I use the same code on two sites? =

No: a code works on one site. Creating a new code disconnects the site that used the old one.

= How often are the events updated? =

Every five minutes. A new event, a change of time or the last seats sold show up on your site by themselves.

= My site has no JavaScript, or I'd rather send guests to Smappo =

Choose «On smappo.com» under Purchase: the button opens the event's page on smappo.com. Without JavaScript this happens anyway.

= Which language do the events speak? =

The language of your site, or the one you choose in Settings > Smappo Event Management > Language: dates, buttons and the checkout follow it.

= Can I choose how many events and which look? =

Yes, in the settings and for each block. The shortcode takes `layout` (grid or list) and `count`: `[smappo_events layout="list" count="3"]`.

== Screenshots ==

1. Your events on your site, as a grid.
2. An event's page, with its tickets and seats left.
3. The checkout over the page.
4. Settings > Smappo Event Management.

== Changelog ==

= 1.0.0 =
* First version: events block and shortcode, a page for each event, checkout over the page, six languages.

== Upgrade Notice ==

= 1.0.0 =
First version.
