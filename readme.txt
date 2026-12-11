=== Couch Coder Booking Calendar with Approval ===
Contributors: couchcoder
Tags: booking, appointment, calendar, scheduling, approval
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let visitors book appointments on your site. Confirm each request yourself, or accept bookings automatically.

== Description ==

Couch Coder Booking Calendar with Approval adds a booking form to your site. Visitors pick a free time, you get an email, and you stay in control.

**Approval or automatic**

* **Approval mode:** every request waits for you. Approve or decline it from the admin or straight from the email. Requests that are not answered in time expire.
* **Automatic mode:** bookings are confirmed the moment they are made.

**Hold or open**

For requests that wait for approval, choose whether the time is held for that visitor, or stays open for others. If it stays open and another booking is confirmed first, the later request is declined with a polite message.

**Built-in calendar**

* A calendar in the admin shows pending and confirmed bookings by month.
* Set weekly hours, days off and special days, appointment length, buffers, minimum notice and how far ahead people may book.
* Times are shown to visitors in their own timezone.

**Emails**

Visitors and the site owner get an email when a request is received, confirmed, declined, expired or cancelled. Visitors can cancel from a link in the email.

**Add it to a page**

Use the Booking calendar block, or the `[couchcoder_booking event="123"]` shortcode.

Couch Coder Booking Pro, a paid add-on, adds white-label and Google Calendar sync.

== Installation ==

1. Upload the `couchcoder-booking-calendar-with-approval` folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate the plugin.
3. Go to Booking Calendar, then Event types, and add one. Set your hours under Booking settings.
4. Add the Booking calendar block (or the shortcode) to a page.

== Frequently Asked Questions ==

= Does the plugin contact any external service? =

No. The plugin does not contact any external service. Everything runs on your site and emails are sent with your own WordPress mail setup.

= What is the "Scheduling by Couch Coder" link? =

A small credit line. On your website it is off until an administrator chooses Yes when the plugin asks; you can change your answer later under Booking Calendar, then Settings. If you choose No, or never answer, nothing is shown on your site. Booking emails end with a one-line "Scheduling by Couch Coder" link. Couch Coder Booking Pro removes it or replaces it with your own brand.

= Where are bookings stored? =

In a table in your WordPress database. Deleting the plugin removes that table, the events and the plugin settings.

= Can visitors cancel? =

Yes, with the link in their confirmation email.

= What happens to other requests when I approve one? =

On an event that leaves other requests open, approving one declines every other pending request that overlaps that time, including requests on other events that hold the same slot. Those customers are told the time went to another booking.

= Does uninstall work on multisite? =

Deleting the plugin removes data only for the site it runs on. Other sites on the network keep theirs.

== Screenshots ==

1. The booking form: visitors pick a day, then a time, shown in their own timezone.
2. The admin calendar with pending and confirmed bookings and open times per day.
3. Pending requests waiting for your approval.
4. Setting up an event type step by step, with help and an example for every field.
5. Notification and sender settings.

== Changelog ==

= 0.2.0 =
* New name: Couch Coder Booking Calendar with Approval. The shortcode is now `[couchcoder_booking]`; the old one keeps working.
* Event type screen scripts are now loaded as a file instead of inline.

= 0.1.4 =
* New "Booking Calendar Tester" user role: access to Booking Calendar (calendar, bookings, event types, settings) and nothing else in WordPress. Useful for staff or reviewers.
* The plugin now uses its own manage_meetable permission. Administrators have it automatically; post editors can no longer edit event types.
* "Add Event Type" is now in the plugin menu.

= 0.1.3 =
* New guided Add/Edit Event Type screen: four steps with Back and Next, the name inside the card, and help with an example for every field.
* Event type screens say "Event type" instead of "Post".
* The booking form no longer shows "Pick a day" after a day is picked.

= 0.1.2 =
* The calendar attachment in confirmation emails is now named booking-{id}.ics.

= 0.1.1 =
* Booking calendar shows how many times are open per day, the admin calendar shows open times per day, and the "Scheduling by" credit is now a replaceable badge. Booking emails carry a "Scheduling by" line.

= 0.1.0 =
* First release.

== Upgrade Notice ==

= 0.2.0 =
New plugin name; nothing to change on your site.

= 0.1.4 =
Adds a tester role for giving someone access to this plugin only.

= 0.1.3 =
A guided, step-by-step screen for setting up event types.

= 0.1.2 =
Confirmation emails attach the calendar file as booking-{id}.ics.

= 0.1.1 =
Adds availability badges to the booking and admin calendars.

== Developers ==

**Filter `meetable_branding`**

Changes the branding used in the booking widget and emails. Receives and returns `array{name: string, logo_url: string, url: string, accent_color: string, show_credit: bool, show_admin_badge: bool, show_email_credit: bool}`. `name`, `logo_url` and `url` set the badge on the booking page (shown only when `show_credit` is true) and the ribbon on the plugin's admin screens (hidden when `show_admin_badge` is false). Booking emails end with a "Scheduling by Couch Coder" line linking to `url`, on by default; `show_email_credit` false removes it.

**Action `meetable_booking_status_changed`**

Runs after a booking is created or changes status: `do_action( 'meetable_booking_status_changed', array $booking, string $old_status, string $by )`. `$old_status` is empty for a new booking. `$by` is `customer`, `admin` or `system`. Statuses are `pending`, `confirmed`, `declined`, `cancelled` and `expired`.
