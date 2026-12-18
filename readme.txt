=== RentDesk Maintenance Requests ===
Contributors: (wordpress.org username)
Tags: maintenance request, property management, landlord, work order, tenant
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Resident maintenance request form with automatic urgency flags, email alerts and a simple work queue for property managers and landlords.

== Description ==

Residents report a problem on your own site. You get an email that already says whether it looks like an emergency, and a queue in wp-admin where every request has a unit, category, urgency and status.

* Shortcode `[rentdesk_maintenance_form]` shows the form: name, unit, email, phone, category, description, permission to enter, pets.
* Urgency is set from words you control. Gas smell, flooding, sparks or no heat become Emergency; leaks, no hot water or a broken lock become High. Edit both lists in Settings.
* The notification email subject starts with [EMERGENCY], [HIGH] or [NORMAL], so phone mail filters can ring for the right ones.
* The resident gets a confirmation email with a reference number and your emergency note.
* Admin list shows urgency (with the matched word), status (New, Scheduled, In progress, Done) and resident.
* Open queue export gives the open requests as plain text without resident contact details, for a vendor email or spreadsheet.
* Honeypot field and nonce on the form. No tracking, no external requests, no accounts.

All data stays in your WordPress database as a private post type.

= Optional hosted service =

The Open queue export page has one link to RentDesk, a hosted service from the same author that writes vendor work orders and resident replies from a pasted request list. The plugin never sends data there. Using it is optional; the first batch is free and paid plans are listed on that page. Privacy: https://4eok.185.8.106.224.sslip.io/privacy

== Installation ==

1. Install and activate the plugin.
2. Maintenance > Settings: set the email that receives new requests and your emergency note.
3. Add `[rentdesk_maintenance_form]` to a page such as /maintenance.

== Frequently Asked Questions ==

= Does it replace calling 911 or an emergency line? =

No. The form shows your emergency note above the fields. Urgency flags are word matches to help you sort, not a safety system.

= Where are requests stored? =

As a private custom post type (rdmr_request) in your database. Uninstalling the plugin deletes them and the settings.

= Can residents see other requests? =

No. The post type is not public and has no front-end pages.

== Changelog ==

= 1.0.0 =
* First release.
