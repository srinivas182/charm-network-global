# What we need from CNG (William) to set up the demo and go live

Send what you have; anything missing keeps that feature in test mode.

## 1. Hosting (DigitalOcean)
- Invite `srinivas182`'s DigitalOcean account to CNG's team (Settings → Team), role *Member* with billing view off. All resources stay in CNG's account.
- Preferred region (NYC or SFO), and budget approval: one Droplet (4 GB) or App Platform, Managed MySQL, Managed Redis, Spaces for backups/uploads.
- Domain registrar access or a DNS contact for: `app.` (platform) and the email sending records (SPF, DKIM, DMARC).

## 2. Provider accounts (sandbox first, live later)
| Provider | What we need |
|---|---|
| NMI | Sandbox and live gateway: security key, tokenization key, webhook signing key |
| Stripe (if used) | Test and live keys, webhook secret |
| PayQuicker | Sandbox client ID/secret, funding account token |
| Avalara | Account ID, licence key, company code |
| Lulu | Client key/secret, book POD package ID and print-ready files |
| Shopify (billyisaac.shop) | Staff account or a custom app with orders read + webhooks |
| Twilio | Account SID, auth token, Verify service; Messaging Service + A2P 10DLC for alerts |
| Email | Postmark/SES/SendGrid key and the sending domain |
| Zendesk, Mailchimp | API tokens, if used |

## 3. Documents and content
Distributor agreement, income disclosure statement, cancellation notice, privacy policy, terms (final legal versions); logo and brand colours; book cover image; current member list export (see `member-import-template.csv`).

## 4. Decisions still open
Listed as `TO BE CONFIRMED` in `docs/sprints/*`: retention periods (counsel), share message and texts wording, KYC requirement for payouts, annual fee options.
