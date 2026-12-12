# Cookie consent and measuring

The `Consent` domain asks visitors for consent to optional cookies, keeps proof of it, and loads the measuring and advertising tools only as far as the visitor agreed. It is built to the ePrivacy Directive (2002/58/EC, art. 5(3): prior consent for anything stored on the visitor's device that is not strictly necessary), the GDPR and the EDPB guidelines on consent. Each EU country transposes the directive in its own act; the national wording and citations come from a [country pack](country-packs.md) or from the shop's own lawyer.

## What the visitor sees

- **The banner** appears while the visitor has no valid choice and at least one tool needs consent (GA4, Google Ads or the Meta pixel). Without such tools there is nothing to ask and no banner.
- **Only the tools in use are asked about.** Analytics is offered when a GA4 id is set, marketing when Google Ads or the Meta pixel is; a category without a tool is not shown, and the text names just the tools that are set. "Accept all" grants only the categories on offer.
- **"Accept all" and "Reject optional" are equal buttons**, in one row next to the short text (side by side on a phone). "Choose for myself" opens the categories inside the banner (scrolling when long): strictly necessary (always on, shown disabled) and those on offer, **unticked** unless the visitor ticked them before.
- **Cookies** (`/cookies`, linked as "Cookie settings" in the footer) lists the tools in use and the same form, so consent can be changed or withdrawn at any time. It works without JavaScript.
- After a choice the page reloads in full (`HX-Redirect` for htmx), so tools start or stop with the new answer.

## What is stored

- **The choice** in a first-party cookie (`consent.cookieName`, `consent`): HttpOnly, SameSite=Lax, Secure on HTTPS, for `lifetimeDays` (180). It is strictly necessary, as it only remembers the answer.
- **Proof of consent** (GDPR art. 7(1)) in `consent_records`: the random consent id kept in the cookie, the banner version, the choices and the time. No IP address or user agent.
- **The categories offered** are kept in the cookie. A choice that never saw a category now on offer counts for nothing (the visitor is asked again); saving a newly offered tool in the admin also raises the version. A cookie from before this counts as having been offered both.
- **A new version** (Marketing › Cookies and measuring › "ask again") makes every older choice count for nothing, so everyone is asked again, e.g. after adding a tool or a purpose.

## How the tools load

`public/assets/js/consent.js` (first script of the shop bundle) reads the choice and the tool ids that the server renders into `#consent-state` on every page (`Cells\Consent::body()`):

- **Google Consent Mode v2** starts with every optional purpose `denied` and is updated with the choice (`analytics_storage`, `ad_storage`, `ad_user_data`, `ad_personalization`).
- **Basic consent mode:** the Google tag (`gtag.js`) loads only with analytics or marketing consent; GA4 is configured only with analytics consent, Google Ads only with marketing consent. The Meta pixel loads only with marketing consent.
- A boosted (htmx) navigation is a page view for the loaded tools.
- Without consent the cookies these tools may have set on the shop's domain (`_ga*`, `_gid`, `_gcl_*`, `_fbp`, `_fbc`) are deleted.
- **Umami** is cookieless and stores no personal data, so it loads on every page without consent (`Cells\Consent::head()`).

No inline scripts: everything runs from `consent.js`. The CSP gets the origins of the configured tools only (`Libraries\Tools::contentSecurityPolicy()`, added in the app Registrar); with no tools set, it stays `self` only. Google Ads also sends conversions to the Google domain of the visitor's country (`www.google.<TLD>`); Google wants each one listed, so the domains of the countries a shop sells to go in `googleRegionalOrigins` (only `https://www.google.<TLD>` origins are accepted), and a country pack appends its own.

## Admin

Marketing › Cookies and measuring (`admin/consent`, superadmins: `admin.settings`) sets the tool ids, each checked against its format before it reaches a page or the CSP:

| Field | Format |
|---|---|
| Google Analytics 4 | `G-XXXXXXX`, several separated by commas |
| Google Ads | `AW-123456789` |
| Meta pixel | digits |
| Umami | `https://…/script.js` and the website UUID, both |

It also shows how many choices were recorded in the last 30 days and how many consented. Changes go to the audit log.

## Before launch

- The privacy policy (a page in Content › Pages) must describe the tools, their purposes, the retention and the recipients (Google, Meta), and link to the cookie settings.
- Set the tool ids only once the accounts exist; until then no banner is shown.

## Configuration

`IgniterShop\Consent\Config\Consent`, overridable in `.env` with the prefix `consent.`; the admin page stores the tool ids and the version, which win.

| Key | Default | Meaning |
|---|---|---|
| `cookieName` | `consent` | name of the choice cookie |
| `lifetimeDays` | 180 | days before the banner asks again |
| `version` | 1 | consent version; raised by "ask again" |
| `ga4Ids`, `googleAdsId`, `metaPixelId`, `umamiSrc`, `umamiWebsiteId` | empty | the tools |
| `googleRegionalOrigins` | empty list | Google country domains for Google Ads in the CSP, besides www.google.com |
