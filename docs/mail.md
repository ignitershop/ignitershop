# Mail

The `Mail` domain decides how the shop sends e-mail. An admin picks a provider in **Settings › E-mail** (`admin/mail`, superadmins: `admin.settings`), fills in its connection and the sender, and sends a test e-mail. Every mailer of the other domains keeps calling `service('email')` and gets the chosen provider without knowing about it.

## Providers

| Id | Class | What it needs |
|---|---|---|
| `env` (default) | `Drivers\EnvProvider` | nothing; Config\Email as set in `.env` (`email.*`), and the EHLO domain from `mail.heloHostname` |
| `smtp` | `Drivers\SmtpProvider` | host, port, encryption (STARTTLS, TLS, none), optional username and password, optional EHLO domain |
| `google_workspace` | `Drivers\GoogleWorkspaceRelayProvider` | the EHLO domain; optional username and app password |

`env` is the default, so an installation that never opens the page sends exactly as before.

### The SMTP greeting (EHLO)

The shop greets the SMTP server with `heloHostname`; when it is empty, with the host of `app.baseURL`, and only without one with CodeIgniter's choice (the request's host, then the machine's name). CLI jobs (queues, tasks) have no request, so without `app.baseURL` they would greet with the server's or container's name, which relays such as Google Workspace's reject. With the `env` provider, set the name in `.env`:

```ini
mail.heloHostname = shop.example.com
```

A provider can also be preset from the environment before anyone can sign in to the admin (`mail.provider = google_workspace` with `mail.heloHostname`); the admin's own settings win once they are saved.

### Google Workspace SMTP relay

The provider sends through `smtp-relay.gmail.com:587` with STARTTLS. In the Google Admin console:

1. Apps › Google Workspace › Gmail › Routing › **SMTP relay service** › Add.
2. Allowed senders: only addresses in your domains.
3. Authentication: only accept mail from the specified IP addresses, with the production server's public IP. Turn on SMTP authentication instead only when the server has no fixed IP; then fill in a user's address and an app password in the shop.
4. Encryption: require TLS.

The sender address must exist in Workspace (a user, an alias or a group), e.g. `noreply@` as an alias. Google rejects a greeting from `localhost`, and CLI jobs (queues, tasks) have no request host, so the **EHLO domain is required**: use the shop's domain (see [the SMTP greeting](#the-smtp-greeting-ehlo)). The relay allows about 10,000 recipients a day per licence.

## Defaults per environment

The platform sets only one thing for every environment: HTML e-mails (`Config\Email::$mailType`). In **development** it also points `Config\Email` at a local mail catcher (Mailpit, MailHog): SMTP on `localhost:2525`, no encryption, sender `shop@example.test`. Tests use CI4's `MockEmail` and send nothing.

**Production (and any other environment) must configure mail**: either `email.*` in `.env` (`email.protocol`, `email.SMTPHost`, `email.SMTPPort`, `email.SMTPUser`, `email.SMTPPass`, `email.SMTPCrypto`, `email.fromEmail`) for the default `env` provider, or another provider in **Settings › E-mail**. Without either, CodeIgniter's defaults apply (PHP's `mail()` and no sender), which most hosts reject.

## Sender

- **Sender e-mail** (`fromEmail`): empty means `Config\Email::$fromEmail` (`email.fromEmail` in `.env`).
- **Sender name** (`fromName`): empty means `Config\Email::$fromName`, then the shop name (`IgniterShop\Shop\Config\Shop::$name`).
- **Reply-To** (`replyTo`): set on every message that does not set its own. Empty means replies go to the sender.

## Secrets

The SMTP password is encrypted with the app's encryption key (CI4 Encryption, `encryption.key` in `.env`) by `Libraries\SecretCipher` and stored base64-encoded. A copy of the database alone does not reveal it.

- The form never shows it back. An empty field keeps the stored password, and a checkbox removes it.
- Without an encryption key, a password cannot be saved; the page says so.
- The audit log records changes to the mail settings (`settings.saved` with the group `Mail`) with the password masked.

## How it plugs in

- `Config\Services::email()` of the domain replaces CI4's `email` service. It returns `Libraries\Mailer` built from Config\Email with `Services\MailSettings::emailConfig()` on top. When the settings cannot be read (no database yet), it falls back to Config\Email alone.
- `Libraries\Mailer` extends CI4's Email with `heloHostname` (the EHLO name) and `replyToEmail` / `replyToName` (the default Reply-To).
- An explicit config passed to `service('email', $config)` is used as given. Tests can still inject CI4's `MockEmail`.

## E-mail frame

Every e-mail shares one frame, `IgniterShop\Mail\Views\Email\frame`: the shop name (`setting('Shop.name')`) or a given brand on top, the content in a white card, an optional button or bold link, and an optional footer text with extra HTML under it (the seller's details, who signed in). Inline styles only, as mail clients ignore stylesheets. The look is neutral by default and a shop makes it its own in `Config\Mail` (see below).

### Look of the e-mails

Every setting is optional; with none, the e-mails look as they always did. The theme covers the frame (page, card, header, footer) and the buttons of the e-mails; colours written inside a content view (for example the grey of a note or a code box) are not part of it. Set them in `.env` (`mail.emailCardColor = #fffdf9`) or, for several at once, from a `Config/Registrar.php` of the installation:

```php
public static function Mail(): array
{
    return [
        'emailLogo'        => 'https://example.com/mail-logo.png',
        'emailLogoWidth'   => 140,
        'emailBackgroundColor' => '#faf5ee',
        'emailBarColor'    => '#b45309',
        'emailAccentColor' => '#b45309',
        'emailHeadingFont' => "Georgia, 'Times New Roman', serif",
    ];
}
```

- **Logo**: `emailLogo` is a raster image (PNG or JPEG: Outlook and Gmail do not show SVG, which is why it is not the storefront's `Shop.logo`) as an absolute `http(s)` URL, or a path on the site (`/img/mail.png`) that is made absolute. It replaces the shop's name in the header, with the shop's name as alt text, at `emailLogoWidth` pixels (upload an image twice as wide for sharp screens). Every e-mail with a header shows the logo, whatever brand it passes; without a logo the header is the text. Anything that is not an `http(s)` address is ignored.
- **Colours** are hex colours (`#abc` or `#aabbcc`): `emailBackgroundColor`, `emailCardColor`, `emailBorderColor`, `emailTextColor`, `emailMutedColor` (the footer, and the details block under the sign-in e-mails along with `emailBorderColor`), `emailBarColor` (a bar along the top of the card, empty for none), `emailAccentColor` (the button) and `emailButtonTextColor`. A value that is not a hex colour falls back to the default.
- **Fonts**: `emailFont` for the text and `emailHeadingFont` for the headings and the header's name (empty: the same as the text). Use web-safe stacks, mail clients do not load web fonts. Separate the names with commas and put a name with spaces in **single** quotes (`'Segoe UI', Arial, sans-serif`). A stack with double quotes, an unbalanced quote, other characters or more than 200 characters is ignored and the default is used. In `.env` the whole value must be in double quotes, because it has spaces: `mail.emailFont = "Verdana, Geneva, sans-serif"`; and do not start or end the stack with a single-quoted name there (`.env` loading keeps only the first quoted part of such a value and trims quotes at its ends), put a plain name first and last (`"Verdana, 'Segoe UI', sans-serif"`) or set the stack from a Registrar instead. The font reaches the frame, the buttons and the content boxes of the order, withdrawal, complaint and account e-mails. The heading font is applied to the header's name and to the `<h1>` and `<h2>` tags that start with an inline `style`, which is how the shipped e-mails write their headings; a heading an add-on writes another way keeps the text font.

Each domain keeps a thin layout that its e-mail views extend (`IgniterShop\Orders\Views\Email\layout`, `seller_layout`, `IgniterShop\Returns\…`, `IgniterShop\Inquiries\…`, `IgniterShop\Users\…`); the layout renders the frame with its section. Pass every frame variable, `null` where there is none: CI4's renderer keeps the data of earlier views in the same request, so a missing one would show the previous e-mail's value in a queue worker.

## Extension points

A provider implements `Contracts\MailProviderInterface`:

- `label()` and `description()` for the admin;
- `fields()`: which connection fields the form shows, from `host`, `port`, `encryption`, `username`, `password`, `heloHostname`;
- `rules()`: validation rules for them;
- `emailConfig(array $settings)`: Config\Email values from the stored settings, password decrypted.

Register it from any domain's `Config/Registrar.php`:

```php
public static function Mail(): array
{
    return ['providers' => ['postmark' => PostmarkProvider::class]];
}
```

### Signature, help line and links

For e-mails to customers only (not the staff's), all optional and off until set:

- **Signature** at the end of the card: a short line, the signature itself in a script font (`emailSignatureFont`, a web-safe stack; quote names with spaces in single quotes, never double quotes, and keep it under 200 characters) and a line under it. The three texts are language keys, `Mail.email.signature.line`, `.name` and `.tagline`, empty by default; a shop sets them in its own `app/Language/<locale>/Mail.php` (`['email' => ['signature' => ['name' => 'Jane and Joe']]]`), so each language has its own. All three empty: no signature.
- **Help line** under the card, "Questions? Just reply to this e-mail." (`Mail.email.helpLine`), when `emailHelpLine` is on. The same switch adds a line to the customer's account dashboard (`Mail.account.helpLine`), through the `account.dashboard` slot.
- **Social link** under the card: `emailSocialUrl` (an `http(s)` address) with the label `Mail.email.social.label`; both must be set.
- **Footer links** to the terms, returns (withdrawal) and contact pages when `emailFooterLinks` is on and the pages are published. The links come from providers listed in `linkProviders` (`Contracts\EmailLinkProviderInterface`), Pages registers its own; another domain adds more the same way. The seller's legal details stay as they were.

A domain's layout opts in with `'customer' => true` among the frame variables; the shipped customer layouts (orders, returns, requests, cart reminders, wishlist offers, review requests) do, the staff ones pass `false`. The account layout decides per view: the activation and magic link e-mails have a `customer` section (`1`); the sign-in code (it goes only to staff) and the staff invite have none. An account e-mail to a staff account never gets the extras, whatever its view says.

## Configuration

`IgniterShop\Mail\Config\Mail`, overridable in `.env` with the prefix `mail.`. The admin page stores its own values with codeigniter4/settings, which take precedence.

| Key | Default | Meaning |
|---|---|---|
| `provider` | `env` | the provider in use |
| `providers` | `env`, `smtp`, `google_workspace` | the providers offered |
| `host`, `port`, `encryption`, `username`, `heloHostname` | empty, 587, `tls` | connection defaults |
| `password` | empty | encrypted; never put a plain password here, use the `env` provider and `email.SMTPPass` instead |
| `fromEmail`, `fromName`, `replyTo` | empty | sender, see above |
| `timeout` | 10 | seconds to wait for the SMTP server |
