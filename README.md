# Drina Fishing Tours

Online booking for guided fishing trips, built as a WordPress plugin. Guests pick a trip, see which days still have free seats, choose a departure and book. You get a calendar in wp-admin with every booking, seat counts per departure, and one-click confirm and cancel.

Payments run through **WooCommerce** if the shop has it. Otherwise bookings are requests that you confirm, and guests pay on the day.

**Live demos in WordPress Playground:**

- [Pay on the day →](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/zebicninoslav/drina-fishing-tours/main/playground/blueprint.json) (opens fast)
- [With WooCommerce payments →](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/zebicninoslav/drina-fishing-tours/main/playground/blueprint-woocommerce.json) (installs WooCommerce first, so allow a minute)

Both demos open on the booking page. The admin calendar is under **Drina Tours** in wp-admin (`admin` / `password`).

## For guests

- **Pick a trip.** Each card shows the photo, duration, group size, departure times and the price per person.
- **See live availability.** The month calendar marks days as available, few seats left, or full or closed. Months load on demand and are cached while you browse.
- **Choose a departure and guests.** Each departure shows the seats left. The guest count can't go above that number or below the trip's minimum, and the total updates as you go.
- **Book in one step.** Name, email, phone and a note. With WooCommerce, you go straight to the shop's payment page and the seats are held while you pay.
- **Personal booking link.** The confirmation email links to a page that always shows the latest status, with a button to finish an unpaid payment.
- Works on phones and is keyboard accessible.

## For the owner

- **Month calendar.** Every booking appears on its day. Days waiting for your answer are flagged, and the header shows this month's trips, guests and revenue.
- **Day sheet.** Each departure has a seat bar, the guest list with phone and email links, payment status and a link to the WooCommerce order.
- **Confirm, cancel or restore** a booking. The guest gets an email, and restoring can never overbook the boat.
- **Phone bookings.** Add one from the day sheet. It is confirmed straight away, still respects the seat limit, and the email address is optional.
- **Close a day** for high water or a storm, with a reason guests see in the calendar. Existing bookings are kept.
- **Upcoming list** of the next 60 days, filterable by status.
- **Settings** for payment mode, how long unpaid seats are held, and the email that receives new bookings.

Tours are a normal post type. Each one has its own price, duration, seats per departure, departure times, weekdays, season (it can run over New Year), minimum guests, and how many hours ahead it must be booked.

## How it works

| Part | Details |
| --- | --- |
| Data | Two custom tables, `dft_bookings` and `dft_closures`, plus the `dft_tour` post type with settings in post meta. Every query is prepared. |
| Seats | A seat is taken by a confirmed booking, or by a pending one that is still inside its payment window. Pay-on-the-day requests hold seats until you answer. |
| Double booking | Seats are checked before saving, then counted again after the row is written. If two guests take the last seats at the same moment, the earlier booking keeps them and the other guest is asked to pick another time. |
| Payments | A booking becomes a WooCommerce order with one fee line, so every gateway in the shop works. `woocommerce_order_status_changed` confirms the booking or releases the seats. After paying, the guest returns to their booking page instead of the shop's thank-you page. |
| Unpaid seats | A five-minute cron job cancels expired holds and their orders. Availability ignores expired holds even before the job runs. If a guest pays after the hold expired and the boat has filled, the order is put on hold with a note to refund. It is never overbooked. |
| API | `drina-tours/v1`. Public routes are tours, availability, book, and view or pay your own booking. Your booking is protected by a secret per-booking key. Staff routes for the calendar, bookings, closed days and settings need the `manage_drina_tours` capability. |
| Spam | Hidden honeypot field and a limit of 10 attempts per IP address per 10 minutes. |
| Frontend | Two React apps on WordPress's own React (`@wordpress/element`, `api-fetch`, `i18n`), one for guests and one for the admin. They are bundled with esbuild into `build/`, with `*.asset.php` dependency files. |
| Time | Dates and departure times use the site's time zone. The browser never shifts a date. |

```
drina-fishing-tours.php
includes/
  class-dft-install.php     tables, capability, cron
  class-dft-tours.php       tour post type and trip settings
  class-dft-bookings.php    availability, seats, bookings, closed days
  class-dft-payments.php    WooCommerce orders and payment status
  class-dft-emails.php      guest and owner emails
  class-dft-rest.php        REST API
  class-dft-frontend.php    [drina_tours] shortcode and booking page
  class-dft-admin.php       wp-admin screen
src/booking/                guest booking app
src/admin/                  admin calendar app
tests/php/                  tests against a real SQLite database
playground/                 live demo blueprints and demo content
```

## Install

1. Download the repository as a ZIP and upload it in **Plugins → Add New → Upload**.
2. Activate it. A **Book a Fishing Trip** page is created with the `[drina_tours]` shortcode.
3. Add your tours under **Drina Tours → Tours**. Use the excerpt for the short description and the featured image for the photo.
4. Optional: activate WooCommerce with at least one payment method to take payments online.

To show a single tour on its own page, use `[drina_tours tour="123"]`.

Requires WordPress 6.4+ and PHP 8.1+. WooCommerce is optional.

## Development

```bash
npm install
npm run build      # or: npm run start (watch)
php tests/php/test.php
```

The PHP tests run the plugin's real SQL against an in-memory SQLite database, with a small stand-in for WooCommerce orders. They cover the following:

- Availability, weekdays, seasons, closed days and booking cut-offs.
- Overbooking, the minimum group size and validation.
- The spam limit and the guest's secret link.
- Staff permissions.
- The full payment flow: paid, failed, expired holds, and paying too late.
- Every email.

### Hooks

- `dft_booking_created` (booking) and `dft_booking_status` (booking, old status, reason) let you connect a CRM, SMS or calendar.
- `dft_send_emails` (filter) turns off the built-in emails.
- `dft_booking_rate_limit` (filter) sets how many booking attempts are allowed per 10 minutes.
- Define `DFT_KEEP_DATA` to keep bookings when the plugin is uninstalled.

## License

GPL-2.0-or-later
