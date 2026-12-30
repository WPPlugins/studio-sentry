=== Studio Sentry ===
Contributors: dotcomtek
Tags: dance studio, registration, class schedule, waiver, studio management
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.5.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Online registration, class schedules and a complete website for dance, yoga, martial arts, music, pilates and arts studios.

== Description ==

* **Classes and schedule.** Classes with ages, capacity and sessions; a class list with filters and a weekly schedule.
* **Online registration.** A step-by-step form with the family's details, class choice, age checks, your waiver and any release forms, signed online. Duplicate students are recognised.
* **Payments through Studio Sentry (optional).** Families pay class fees on Stripe Checkout when they register. The money goes to the studio's own Stripe account. See External services.
* **Setup wizard.** Pick your kind of studio and Studio Sentry builds the site: sample classes, pages, menu, homepage wording, colours and fonts. Everything stays editable.
* **Pages.** Homepage sections, header and footer, colours and fonts, instructors, a contact form, and Studio Documents (tuition, dress code, policies, privacy and terms) with starter wording.
* **Emails.** Registration emails to families (received, confirmed, waitlisted and cancelled), the studio's new-registration alert and contact form messages.
* **Site Health for studios.** A checklist: updates, the security certificate, email, classes and registration.
* **Spam protection (optional).** Cloudflare Turnstile on the forms, with your own keys.

Works with any theme; the free Studio Sentry theme matches it.

= Studio Sentry Pro =

Studio Sentry Pro is a separate, paid add-on from [studiosentry.com](https://studiosentry.com/). It adds wait lists, pre-registration, events and a studio calendar, a recital page, every other email with editable templates and delivery through your own mail account, imports, exports and printing, homepage video, an Away Message, PDF to Page, Bring your own Stripe, and monthly tuition billing. Studio Sentry itself is complete without it: nothing in this plugin is locked or time-limited.

== Installation ==

1. In WordPress go to Plugins > Add New Plugin, search for "Studio Sentry" and click Install, then Activate.
2. Go to Studio Sentry > Setup, choose your kind of studio and fill in your studio's details.
3. Review the sample classes, pages and Studio Documents, and replace them with your own.

== Frequently Asked Questions ==

= Do I need Studio Sentry Pro? =

No. Classes, the schedule, online registration, pages, the essential emails and payments through Studio Sentry all work without it.

= Does Studio Sentry contact any outside server? =

Only for features you switch on: payments through Studio Sentry, Cloudflare Turnstile, Google Fonts for the fonts you choose, and Google Analytics or a Meta Pixel when you add your own IDs. See External services.

= What happens to my information if I delete the plugin? =

It stays in your site's database: classes, families, registrations, signed forms and payment records, in tables whose names start with `sentry_` after your site's prefix. Install it again and everything is there. To remove the information for good, delete those tables and the options that start with `sentry_`.

= Is the waiver wording legal advice? =

No. The waiver and the Studio Documents are starting wording. You are responsible for your studio's documents; have them checked for your location.

== External services ==

Studio Sentry connects to these outside services only when the studio uses the feature that needs them.

= Studio Sentry Pay (payments through Studio Sentry) =

Used only when the studio sets up online payments in Studio Sentry > Settings > Payments. Studio Sentry Pay is Dot Com Technologies' payments service (pay.studiosentry.com), built on Stripe Connect; card and bank details are entered on Stripe's own pages, never on the studio's site. The studio accepts the Studio Sentry Pay terms before it starts. The service takes a fee from each online payment through Stripe: 1% of the payment; with Studio Sentry Pro, 0.5%, at most $2 on a bank payment. Stripe's own processing fees are separate.

What the site sends, and when:

* When the studio clicks to set up payments (and again if the service no longer knows the site): the site's address, the studio name, the WordPress admin email (Stripe gets it as the account's contact), the version of the terms accepted, a one-time code to prove the request came from this site, and the address of the Payments screen to return to.
* The account's status: asked for when an administrator opens the Payments tab while payments are on, returns from Stripe, or clicks "Check again". The request identifies the site and holds nothing else.
* Prices: each class's name, price, price label and registration fee, when they change and before a family pays.
* When a family pays: the classes and amounts, the registration numbers, the family's email address, a payment reference, whether a place is held, and the page to return to.
* When the studio refunds a payment: the payment reference and the amount.

What the service sends to the site: a payment's new status or the status of the studio's Stripe account, to /wp-json/sentry/v1/payment-event (signed, and checked by the site), and a question to /wp-json/sentry/v1/pay-verify at setup, to confirm the site asked to connect.

"Disconnect" on the same screen stops all of this and deletes the connection from the site.

Terms: https://studiosentry.com/terms.html#pay - Privacy: https://studiosentry.com/privacy.html
Stripe's terms: https://stripe.com/legal/ssa - Stripe's privacy policy: https://stripe.com/privacy

= Cloudflare Turnstile =

Used only when the studio enters its own Turnstile keys in Studio Sentry > Settings > Spam Protection. Cloudflare's script then loads in the visitor's browser on the registration, contact and online document forms, and Cloudflare receives the visitor's IP address and browser details from it. When a form is sent, the site sends Cloudflare the result code from that check and the studio's secret key, to confirm it.

Terms: https://www.cloudflare.com/website-terms/ - Privacy: https://www.cloudflare.com/privacypolicy/

= Google Fonts =

Off by default. Nothing is requested from Google Fonts until an administrator turns it on, in one of two places:

* On the website: only after an administrator ticks "Load fonts marked Google Fonts from Google on my website" in Pages > Brand. Then a font marked Google Fonts that the studio chooses in Pages > Brand, or a Google Fonts address the studio enters for the header in Pages > Header, loads from Google in each visitor's browser. Unticking it stops this. A header font address on any other host is not loaded.
* In the WordPress admin only: the font previews in Pages > Brand and Studio Sentry > Setup load from Google after an administrator clicks "Show font previews", and stop when they click "Stop loading them".

When a font loads from Google, the browser requests the font files from Google, which receives its IP address. Lexend, Libre Franklin, Lora, Playfair Display and Oswald (the setup wizard's choices for each studio type) are bundled with the plugin, so a site set up with the wizard makes no request to Google Fonts.

Terms: https://developers.google.com/fonts/terms - Privacy: https://policies.google.com/privacy

= Google Analytics and Meta Pixel =

Used only when the studio enters its own Google Analytics ID or Meta Pixel ID in Studio Sentry > Settings > Analytics. The visitor's browser then loads Google's tag (www.googletagmanager.com) or Meta's Pixel script (connect.facebook.net), which sends page views to that service under the studio's own account. They load only after the visitor clicks Allow in the studio's cookie notice (Studio Sentry > Studio Documents > Cookie Policy); with the cookie notice off, they do not load. A visitor who later chooses No thanks stops them, and their cookies are deleted. Visits from logged-in staff are not sent unless the studio turns that off.

Google Analytics terms: https://marketingplatform.google.com/about/analytics/terms/us/ - Google privacy policy: https://policies.google.com/privacy
Meta Business Tools terms: https://www.facebook.com/legal/terms/businesstools - Meta privacy policy: https://www.facebook.com/privacy/policy/

== Credits ==

Lexend, Libre Franklin, Lora, Playfair Display and Oswald are bundled under the SIL Open Font License 1.1 (`assets/fonts/`, from Fontsource). The setup wizard's pictures were drawn for the plugin and are released with it under the GPL.

== Source code ==

The class list, schedule and registration screens are written in React. Their source is in `public/js/` (`classes-app.js`, `schedule-app.js`, `register-app.js`); `public/js/dist/` is built from it with esbuild 0.24, for example:

`npx esbuild public/js/register-app.js --loader:.js=jsx --jsx-factory=React.createElement --jsx-fragment=React.Fragment --format=iife --target=es2017 --minify --outfile=public/js/dist/register-app.min.js`

== Screenshots ==

1. The class list with age and style filters.
2. The registration form.
3. The weekly schedule.
4. The setup wizard.

== Changelog ==

= 2.5.3 =
* Payments: messages from the payments service are checked field by field.
* Site health emails go only to the alert address saved in Settings.

= 2.5.2 =
* Footer newsletter column: a link to your sign-up page; pasted form code is no longer shown.
* Studio documents and emails to families show only the email address entered in Studio Sentry, never the WordPress administrator's.
* Forms: each field is checked by its type, and a damaged form changes nothing.
* Database: queries name their tables through `$wpdb->prepare()` placeholders.

Older versions: see changelog.txt in the plugin folder.
