=== Event_O ===
Contributors: hubertoink
Tags: events, gutenberg, blocks
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.1.4
License: GPLv2 or later

A clean event management plugin with Gutenberg blocks (list/accordion + carousel).

== Description ==

Event_O provides:
- Custom Post Type: Event
- Taxonomies: Event Category, Venue, Organizer
- Simple event fields: start/end datetime + price + status
- Gutenberg blocks (dynamic): Event List (Accordion) + Event Carousel
- Optional single template (toggle in Settings → Event_O)

== Installation ==

1. Copy the `event-o` folder into `wp-content/plugins/`.
2. Activate “Event_O” in WP Admin → Plugins.
3. Add events in WP Admin → Event-O.
4. Use blocks “Event_O – Event List” and “Event_O – Event Carousel”.

== Frequently Asked Questions ==

= Does it support recurring events? =
Not in v0.1.0.

== Changelog ==

= 1.1.4 =
- Support block theme headers and footers on single event pages.
- Mark password-protected calendar downloads as private and non-storable.
- Verify compatibility with WordPress 7.2 and PHP 8.2 through 8.6. The minimum PHP version remains 8.2.

= 1.1.3 =
- Fixed PHP 8.4/8.5 nullable-parameter deprecations in all six block renderers.
- Preserved publication/private-event checks for scoped contributors.
- Allowed permitted event taxonomy assignments without broad WordPress post rights.
- Enforced contributor scope after term assignment and hid unreadable event titles.
- Protected password-protected reference cards and prevented list/program recursion.
- Preserved image credits, Open Graph previews, layout changes and query limits.

= 1.1.2 =
- Hardened contributor permissions and REST taxonomy validation.
- Limited public event queries and excluded password-protected events from public feeds and blocks.
- Raised the minimum PHP version to a maintained release line.

= 0.8.0 =
- Show price in Event List sidebar (when set)
- Show price in Event Grid cards (when set)

= 0.1.0 =
- Initial release.
