# Changelog

All notable changes to this project are documented in this file.

## 1.6.0

### Added

- Check for duplicate registrations on events with attendee forms, for both online and offline payments. If all requested participants are already registered together, send the customer their booking details by email at most once every five minutes. If only some match, let the customer review the new participant list before submitting again.
- Add separate admin email templates for online bookings paid in full and online bookings that expire with an outstanding balance.

### Changed

- Show booking results and duplicate notices in a consistent, responsive card. Display bank details beside the QR code on larger screens and above it on narrow screens. Highlight the amount due and the next step for online payments.
- Let CTX Mailer style payment and retry links with `a.button`.
- Show email descriptions in the event editor and place the Close button below the template table.
- Update German translations for Austria, Germany and Switzerland.

### Fixed

- Renew expired online payment reservations from signed payment links when booking is still open and enough places remain, including before scheduled reconciliation runs.
- Preserve the payment result and signed retry link when the booking form loads after a payment redirect.

## 1.5.2

### Changed

- Move the choice between My events and All events to Screen Options in the event overview.
- Place the test email button beside the recipient field when space permits. Show success and error messages in a Gutenberg snackbar for three seconds.

### Fixed

- Preserve all selected tags and categories in Upcoming and Upcoming Table. Events match any selected tag and any selected category when both filters are set.
- Keep booking counts and availability bars within narrow table cells.
- Restore the active row indicator in plugin-style tables without checkboxes and show it for enabled email templates in the event editor.

## 1.5.1

### Changed

- Include the event title, ticket count, booking name and booking reference in new Mollie payment descriptions.

## 1.5.0

### Changed

- Move the shared email layout, custom CSS and logo to the standalone CTX Mailer plugin. Install and activate CTX Mailer to keep the existing email design; it copies existing settings on activation.
- Keep booking email content, reply addresses, inline payment images and calendar attachments in Events while passing messages to WordPress for delivery.

## 1.4.0

### Added

- Allow events to automatically approve bookings for free tickets when no payment is outstanding.
- Send individual email templates as test emails with fictitious booking and event data.

### Changed

- Attach event calendars only to customer booking confirmations after approval.
- Move email template import, export, and reset actions into their lists.
- Use a shared reply address from the email settings instead of individual template addresses.
- Show authors their own events in the administrative overview by default, with a choice to browse all published events.
- Allow authors to manage bookings for their own events, including exports and booking actions.

### Fixed

- Preserve donations on free-ticket bookings and prevent ticket coupons from reducing donations.
- Preserve special characters in event-specific email templates and other metadata when duplicating events.

### Security

- Restrict booking data and actions through the REST API to administrators and the respective event author.
- Protect person contact details from anonymous REST requests while retaining contact links on event pages.
- Revalidate coupons during booking and count redemptions atomically, preserving the agreed discount on the booking.
- Prevent untrusted spreadsheet data from being interpreted as formulas or markup in booking and coupon exports.

## 1.3.3

### Changed

- Replace the event location selector with a compact menu and show whether the token inserts the venue name or address.
- Move the compact import and export buttons to the email editor footer and shorten the reset label.

### Fixed

- Mark the booking as expired when its payment expires, including after the event. Reconcile previously expired payments whose bookings are still pending.

## 1.3.2

### Added

- Show example previews of the registration, attendee and payment blocks in the email editor.

### Fixed

- Pass the email logo and payment QR images to WordPress as inline embeds.
- Format event dates in emails using the WordPress language and date and time settings, in the event's time zone.

## 1.3.1

### Added

- Allow an optional logo width in email layouts, for example `{{logo:120}}`.
- Send a dedicated customer email when a ticket is added to an open booking. It includes the updated total and the outstanding amount.
- Show positive cancellation fees in the ticket cancellation email's ticket table.
- Add WordPress status icons to the email template list and edit dialog.

### Fixed

- Prevent adding or removing attendees on cancelled bookings and preserve individually cancelled attendees.
- Translate the administrator notification template for manually confirmed bookings into German.

## 1.3.0

### Added

- Add a configurable Mollie reservation window. Customers can retry payment for the same booking from a signed link, with a new capacity check after the reservation expires.
- Let admins record an optional cancellation reason when cancelling a participant. The reason is available in the booking log and email templates.
- Add recipient filters and a full-address display option to the email template editor.

### Changed

- Show ticket quantities and prices in booking emails without an attendee form. With an attendee form, show the ticket type, name, date of birth and price per participant. Both views show the booking total.
- Prevent additional attendees from being added to confirmed bookings.

### Fixed

- Show a red cross when an online payment fails.
- Preserve paragraph spacing and blank lines in outgoing emails.
- Load German translations for the email editor and its insertion menus through the registered WordPress script handles.

## 1.2.2

### Changed

- Hide payment links and bank-transfer QR codes in administrator emails while keeping payment details visible.
- Improve the settings layout and show a snackbar after saving.
- Update German translations for booking and email administration.

### Fixed

- Recognize birth dates stored under the `birthdate` form field in attendee details and booking emails.
- Stack upcoming event cards on mobile screens.

## 1.2.1

### Added

- Notify administrators when a booking is denied or cancelled, using configurable email templates.

## 1.2.0

### Added

- Import and export individual global and event-specific email templates as versioned JSON files.
- Select an email logo from the media library and embed it in messages with the `{{logo}}` layout placeholder.
- Configure iCal attachments per email template, with event-specific overrides and inherited booking defaults.
- Add Event structured data to public event pages with a venue and address.

### Changed

- Use the WordPress calendar icon in the administration menu.
- Clarify when the payment information block is omitted from booking emails.

### Fixed

- Label attendee birth dates clearly and format them using the WordPress date settings in emails.
- Handle locations without addresses without failing when event details are loaded.

## 1.1.6

### Fixed

- Keep events without an available registration form from being booked and show a warning in the event editor.
- Remove the event archive so a page can use the event URL slug without a conflict.
- Hide payment method selection when the booking total is zero, including after discounts.

## 1.1.0

### Added

- Add a global email layout and custom CSS under Events settings, with syntax highlighting for HTML and CSS.

### Changed

- Send all CTX Events emails as HTML, including messages generated from existing plain-text templates.

### Fixed

- Prevent ticket sales dates without a time from breaking event pages. Date-only sales periods use the event timezone, and tickets with invalid saved dates cannot be booked.

## 1.0.0

### Changed

- Restore the `v` prefix for GitHub release tags.

## 0.7.1

### Fixed

- Use the actual GitHub release tag in WordPress update download URLs, including tags with a `v` prefix.

## 0.7.0

### Changed

- Use the shared wp-ui runtime for booking forms, admin screens, and event-list blocks. Compatible plugins share one copy of the runtime per major version.

### Fixed

- Reject invalid offline gateway bank details with a validation error and show a toast when saving gateway settings fails. Keep the form open so the details can be corrected.
- Refresh the gateway status immediately after enabling or disabling it.

## 0.6.3

### Fixed

- Localize booking history details and email warnings, including entries from existing bookings.
- Skip event-contact booking emails without a warning when no event contact is assigned.
- Keep the admin calendar's month grid at a usable minimum height.

### Changed

- Refresh the German language catalogs for Austria, Germany, and Switzerland.

## 0.6.2

### Fixed

- Show only the display text for checkboxes and toggles in booking and attendee forms when it is configured.

## 0.6.1

### Fixed

- Keep daily event schedules from repeating the date in their time range.
- Let registration-data and attendee tables in email templates use their natural width.

## 0.6.0

### Added

- Show each location's featured image, or an accessible placeholder, in the admin list.
- Expose operational payment-gateway states, including Mollie test mode.

### Changed

- Let the event calendar grow to the content of the selected view instead of scrolling internally.
- Refresh German language catalogs.

## 0.5.1

 - Added translation strings

## 0.5.0

### Added

- Add a configurable, localized consent message that customers must accept before submitting a booking.
- Add a dedicated booking-created email template for the responsible event contact.
- Add browser autofill metadata to text form fields.
- Add contact-person images and selectable event-image, contact-person or date leading content to Upcoming Events lists.

### Changed

- Refresh booking and event-list interfaces with the shared WordPress UI components.
- Present online payment handoff as one prominent checkout action.
- Update Upcoming Events card and list displays.

### Fixed

- Use form labels instead of internal keys and localize payment and attendee tables in booking emails.
- Remove the legacy `dbem_version` option and old booking-script localization data.

## 0.4.5 - 2026-11-16

### Fixed

- Restore payment method selection when multiple gateways are enabled.

## 0.4.4 - 2026-11-16

### Fixed

- Load booking translations and frontend styles using plugin-specific identifiers.
- Preserve form content when duplicating and render checkbox descriptions as sanitized HTML.
- Clarify translation placeholders and update German translations.

## 0.4.3 - 2026-11-13

### Fixed

- Update email and booking test fixtures to match the current APIs and a fixed clock.

## 0.4.2 - 2026-11-13

### Added

- Add an event countdown block with category, location and tag filters.
- Add numbered lists and links to the email editor.

### Changed

- Organize email editor insert options into formatting, booking and event groups.
- Use consistent typography for event details.

### Fixed

- Update featured event countdowns in the editor and format their time consistently.

## 0.4.1 - 2026-11-12

### Fixed

- Restore event images and other details in recurring-enabled event lists.
- Avoid errors when an event's location, person or image is missing.
- Apply the selected Upcoming card column count at every screen size.

## 0.4.0 - 2026-11-12

### Added

- Validate attendee age limits using a marked date field in the attendee form.
- Add richer formatting options to email templates, including tables and colour boxes.
- Allow the Upcoming Events card view to use one to four columns on large screens.

### Changed

- Include recurring occurrences in Upcoming Events and Events Table blocks by default.

### Fixed

- Prevent browser link styling and duplicate dates in Events Table title cells.

## 0.3.0 - 2026-11-10

### Added

- Support multi-day events that occur at the same hours on every day of their
  date range.

### Changed

- Replace the ineffective all-day event toggle with an explicit daily-event
  setting.
- Format daily event times as "Each day …" in event details and block
  bindings.

### Fixed

- Exclude draft events from the public Upcoming Events and Upcoming Events
  Table blocks, including for logged-in users.

## 0.2.5 - 2026-11-10

### Fixed

- Regenerate WordPress rewrite rules for event URLs after installation, updates,
  and event-slug changes.
- Clearly label payment gateways as configured or not configured for activation.

## 0.2.4 - 2026-11-10

### Added

- Allow setting a shared title while duplicating events.

### Changed

- Reworked the event-duplication dialog as a compact table with directly
  editable date fields.

### Fixed

- Persist Mollie live and test API keys from the gateway form and correctly
  show the selected live/test operating mode.

## 0.2.3 - 2026-11-10

### Fixed

- Load block-editor script translations from the plugin language directory so
  translated block titles remain visible in the editor.

## 0.2.2 - 2026-11-10

### Changed

- Replaced the event calendar header with WordPress components: native date
  input, view selector, navigation controls, and a responsive three-part
  layout.
- Added text domains to all block metadata and refreshed German translations.
- Improved calendar affordances with hover feedback for days and pointer
  cursors for clickable events.

## 0.2.1 - 2026-11-10

### Added

- Display draft events in the admin calendar with a distinct, subdued style.

### Changed

- Allow editors to access the event and recurring-event administration areas.
- Refined the event calendar styling.

## 0.2.0 - 2026-11-03

### Added

- Create and automatically email additional payment links when a booking's
  price increases after attendees are added or changed.

### Changed

- Treat a booking as paid only when the sum of its successful transactions
  covers its current total, while retaining approved bookings during an open
  additional-payment request.
- Keep already paid transactions when bookings or attendees are cancelled;
  refunds remain an explicit external process.

### Fixed

- Reconcile open payment requests with booking price reductions and cancel
  obsolete Mollie payment requests instead of leaving them payable.

## 0.1.19 - 2026-11-03

### Changed

- Simplified transaction history in the booking editor to the payment amount,
  status, payment type, and transaction ID or booking reference.
- Clarified activity-log colours: created and approved bookings are green;
  cancellations and rejected bookings are red.

### Fixed

- Made DataTable selection columns explicit and corrected empty-table spans for
  tables with an enabled selection column.

## 0.1.18 - 2026-11-03

### Added

- Added an admin action to send a stable payment link for pending online
  bookings, creating a replacement payment when the previous one expired.

### Changed

- Removed post-booking payment-gateway changes to prevent pending payments
  from being assigned to the wrong payment method.

### Fixed

- Send Mollie's classic payment webhook URL in addition to configured Next-gen
  webhooks, validate the API key for the selected mode, and recheck online
  payments before marking them expired.

## 0.1.17 - 2026-11-03

### Changed

- Hide WordPress admin notices on ctx-events administration screens.

## 0.1.16 - 2026-11-03

### Changed

- Improved event calendar actions and cancellation handling.

### Fixed

- Duplicated events retain their original title and are published immediately.

## 0.1.15 - 2026-10-30

### Changed

- Updated the GitHub updater integration.

## 0.1.14 - 2026-10-30

### Added

- npm commands for patch, minor, and major releases through the central
  `wp-github-release` CLI.

### Changed

- The calendar UI now uses German labels and appropriate date formats for all
  German WordPress locales.
- The GitHub updater dependency is configured through Composer as version
  `^0.4.0`.
- Extracted calendar modal actions into their own component.

### Fixed

- Reduced duplicate calendar requests for the same date range to one request.
- Simplified the calendar event overlap query now that all events have an end
  date, substantially improving calendar response times.

## 0.1.12 - 2026-10-30

### Fixed

- Fixed frontend styles for the Events Table block.

## 0.1.11 - 2026-10-30

### Added

- Added German translations for email templates.

## 0.1.10 - 2026-10-30

### Changed

- Added the standalone Events Table block for tabular event lists, including
  configurable columns, filters, and table options.
- Added dedicated Featured Event pattern blocks.
- Widened the title column in the event overview.

### Fixed

- Fixed event list refreshes after cancellations.
- GitHub updater release downloads now use tags without a `v` prefix.
