<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

/**
 * What CNG enters for each provider, and a step-by-step guide to getting it.
 *
 * The guides are shown next to the form on A15 so that William (or his staff) can set
 * every connection up without help: where to sign in, which menu to open, what to copy
 * and which value goes in which box. Menu names follow each provider's portal as of
 * December 2026; providers sometimes rename menus, so each step also says what the
 * screen is for.
 */
final class IntegrationCatalog
{
    /** @return list<Field> */
    public static function fields(Provider $provider): array
    {
        return match ($provider) {
            Provider::Nmi => [
                new Field('security_key', 'Private security key (API)', 'NMI portal → Options → Settings → Security Keys → Add a New Private Key, tick "API" only, then copy the key. It is shown in full only once.', secret: true, placeholder: '32 letters and numbers'),
                new Field('tokenization_key', 'Public tokenization key', 'NMI portal → Options → Settings → Security Keys → Add a New Public Key → choose "Tokenization". This key is safe to show in the browser; it only lets the secure card fields work.', placeholder: 'xxxxxx-xxxxxx-xxxxxx-xxxxxx'),
                new Field('webhook_signing_key', 'Webhook signing key', 'NMI portal → Options → Settings → Webhooks → Signing Key (top of the page). Needed so refunds, voids, and chargebacks made in the NMI portal reach the platform.', secret: true, required: false),
            ],
            Provider::Stripe => [
                new Field('publishable_key', 'Publishable key', 'Stripe Dashboard → Developers → API keys → "Publishable key" (starts with pk_test_ in test mode, pk_live_ in live mode). Safe to show in the browser.', placeholder: 'pk_test_…'),
                new Field('secret_key', 'Secret key', 'Same page → "Secret key" → Reveal, then copy (sk_test_… or sk_live_…). Never share it.', secret: true, placeholder: 'sk_test_…'),
                new Field('webhook_secret', 'Webhook signing secret', 'Developers → Webhooks → your CNG endpoint → "Signing secret" (whsec_…). Needed for refunds and disputes made in Stripe.', secret: true, required: false, placeholder: 'whsec_…'),
            ],
            Provider::Paymenture => [
                new Field('api_base_url', 'API address', 'Sandbox: https://sandbox-api.tygapay.com · Live: https://api.tygabank.com (Paymenture runs on TygaPay). Just the address, without /api-… at the end.', default: 'https://sandbox-api.tygapay.com'),
                new Field('api_key', 'API key', 'From Paymenture Support (help@paymenture.com) with your API credentials. Sent with every request.'),
                new Field('api_secret', 'API secret', 'Sent with the API key. Used only on CNG\'s server to sign requests; it is never sent to Paymenture. Copy it straight into this box.', secret: true),
                new Field('sso_enabled', 'Wallet sign-in from CNG', 'Choose Yes once Paymenture has switched on SSO for CNG\'s account: members then open their Paymenture wallet from Wallet & payouts without a password.', default: 'no', options: ['no' => 'No (members sign in to Paymenture themselves)', 'yes' => 'Yes (SSO switched on by Paymenture)']),
                new Field('portal_url', 'Member portal address', 'Where members sign in to Paymenture to see and withdraw their money. Shown as a button in the wallet when wallet sign-in is off.', required: false, placeholder: 'https://…'),
            ],
            Provider::PayQuicker => [
                new Field('api_base_url', 'API address', 'Sandbox: https://api.sandbox.payquicker.io/api/v2 (or the sbx1–sbx9 address PayQuicker gives you). Live: https://api.payquicker.io/api/v2.', default: 'https://api.sandbox.payquicker.io/api/v2'),
                new Field('client_id', 'Client ID', 'From PayQuicker with your API v2 credentials (OAuth client ID).'),
                new Field('client_secret', 'Client secret', 'Shown with the client ID. Copy it straight into this box.', secret: true),
                new Field('funding_account_token', 'Funding account token', 'The CNG account payouts are sent from: starts with acct- (ask your PayQuicker representative, or see Accounts in the PayQuicker portal).', placeholder: 'acct-xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx'),
                new Field('api_version', 'API version', 'The date-based version PayQuicker asks every call to send. Leave as is unless PayQuicker tells you otherwise.', default: '2026.02.01'),
                new Field('portal_url', 'Member portal address', 'Where members sign in to PayQuicker to see and withdraw their money. Shown as a button in the wallet.', required: false, placeholder: 'https://…'),
            ],
            Provider::Email => [
                new Field('service', 'Email provider', 'Choose your provider. The guide on the right shows the server and login to use for each.', default: 'postmark', options: ['postmark' => 'Postmark', 'sendgrid' => 'SendGrid', 'ses' => 'Amazon SES', 'mailgun' => 'Mailgun', 'smtp' => 'Other (SMTP login from your provider)']),
                new Field('host', 'SMTP server', 'Postmark: smtp.postmarkapp.com · SendGrid: smtp.sendgrid.net · Amazon SES: email-smtp.<region>.amazonaws.com · Mailgun: smtp.mailgun.org (EU: smtp.eu.mailgun.org).', placeholder: 'smtp.postmarkapp.com'),
                new Field('port', 'Port', 'Use 587 (with TLS) unless your provider says otherwise.', default: '587'),
                new Field('username', 'SMTP username', 'Postmark: your Server API token · SendGrid: the word apikey · Amazon SES: the SMTP username created in SES · Mailgun: the SMTP login (e.g. postmaster@mg.your-domain).'),
                new Field('password', 'SMTP password', 'Postmark: the same Server API token · SendGrid: your API key · Amazon SES: the SMTP password from SES (not your AWS access key) · Mailgun: the SMTP password.', secret: true),
                new Field('encryption', 'Encryption', 'TLS for port 587, SSL for port 465.', default: 'tls', options: ['tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'None (not recommended)']),
                new Field('from_address', 'Send from (email)', 'An address on a domain you have verified with the provider, e.g. hello@charmnetworkglobal.com. Test emails are sent here too.', placeholder: 'hello@charmnetworkglobal.com'),
                new Field('from_name', 'Send from (name)', 'The name members see, e.g. Charm Network Global.', default: 'Charm Network Global'),
            ],
            Provider::Zendesk => [
                new Field('subdomain', 'Zendesk subdomain', 'The first part of your Zendesk address: for charmnetwork.zendesk.com, enter charmnetwork.', placeholder: 'charmnetwork'),
                new Field('client_id', 'OAuth client identifier', 'Admin Center → Apps and integrations → APIs → OAuth clients → your "Charm Network Global platform" client → "Identifier".', placeholder: 'cng_platform'),
                new Field('client_secret', 'OAuth client secret', 'Shown once when you create the client (kind: Confidential). Copy it straight into this box. Zendesk no longer issues API tokens (since 27 Oct 2026).', secret: true),
            ],
            Provider::Mailchimp => [
                new Field('api_key', 'API key', 'Profile (your avatar) → Extras → API keys → Create A Key. It ends with the data center, e.g. -us21.', secret: true, placeholder: '…-us21'),
                new Field('audience_id', 'Audience ID', 'Audience → All contacts → Settings → Audience name and defaults → "Audience ID" (letters and numbers, e.g. a1b2c3d4e5).', placeholder: 'a1b2c3d4e5'),
                new Field('webhook_secret', 'Webhook secret', 'Any long random phrase you choose. It becomes part of the webhook address below, so only Mailchimp knows it.', secret: true),
            ],
            Provider::Fx => [
                new Field('app_id', 'App ID', 'openexchangerates.org → Account → App IDs. The free plan (hourly USD rates) is enough.', secret: true),
            ],
            Provider::Ai => [
                new Field('api_key', 'API key', 'Claude Console (console.anthropic.com) → Settings → API keys → Create key. Copy it now; it is shown once.', secret: true, placeholder: 'sk-ant-…'),
                new Field('model', 'Model', 'Leave as is unless MCS advises otherwise. A fast, low-cost model is right for short help answers.', default: 'claude-haiku-5-5'),
                new Field('monthly_limit', 'Most questions a month', 'The assistant stops using AI after this many questions in a calendar month and falls back to the help articles, so the bill can never surprise you.', default: '5000'),
            ],
            Provider::Avalara => [
                new Field('account_id', 'Account ID', 'AvaTax portal → Settings → License and API keys. The Account ID is the 10-digit number at the top.', placeholder: '1100012345'),
                new Field('license_key', 'License key', 'Same page → Generate license key. Warning: generating a new key stops the old one working, so copy it straight into this box.', secret: true, placeholder: '16 letters and numbers'),
                new Field('company_code', 'Company code', 'AvaTax portal → Settings → Manage companies → the "Company code" column for Charm Network Global.', placeholder: 'CNG'),
                new Field('origin_line1', 'Ship-from street', 'The address books are shipped from, for tax purposes. Ask your accountant; often CNG\'s business address.', placeholder: '100 Main St'),
                new Field('origin_city', 'Ship-from city', 'City of the ship-from address.'),
                new Field('origin_region', 'Ship-from state', 'Two-letter state code, e.g. FL.', placeholder: 'FL'),
                new Field('origin_postal_code', 'Ship-from ZIP code', 'ZIP code of the ship-from address.'),
                new Field('books_tax_code', 'Tax code for the Books Package', 'Avalara tax code for printed books. Leave empty to use Avalara\'s general code for physical goods; your accountant can confirm the best code.', required: false),
                new Field('shipping_tax_code', 'Tax code for shipping', 'Avalara tax code for shipping charges. FR020100 means "shipping only, by common carrier".', required: false, default: 'FR020100'),
            ],
            Provider::Lulu => [
                new Field('client_key', 'Client key', 'Lulu developer portal → sign in → your name (top right) → API Keys → copy "Client Key".'),
                new Field('client_secret', 'Client secret', 'Same page → copy "Client Secret". Lulu also uses it to sign its status updates to us.', secret: true),
                new Field('contact_email', 'Contact email for print jobs', 'Lulu emails this address about any problem with a print job, e.g. operations@charmnetworkglobal.com.', placeholder: 'operations@…'),
                new Field('shipping_level', 'Shipping speed', 'MAIL (cheapest), PRIORITY_MAIL, GROUND, EXPEDITED, or EXPRESS. Members pay the flat shipping in the comp plan whatever you choose.', default: 'MAIL'),
            ],
            Provider::Shopify => [
                new Field('shop_domain', 'Store address (myshopify.com)', 'Shopify admin → Settings → Domains. Use the address that ends in .myshopify.com, not billyisaac.shop.', placeholder: 'billy-isaac.myshopify.com', pattern: '/^(https?:\/\/)?[a-z0-9][a-z0-9-]*\.myshopify\.com\/?$/i', patternHint: 'Use the store address that ends in .myshopify.com (Shopify admin → Settings → Domains), not billyisaac.shop.'),
                new Field('client_id', 'Client ID', 'dev.shopify.com → Apps → CNG Platform → Settings → copy "Client ID".'),
                new Field('client_secret', 'Client secret', 'Same page → reveal and copy "Client secret". It also proves that order updates really come from Shopify.', secret: true),
            ],
            Provider::Twilio => [
                new Field('account_sid', 'Account SID', 'console.twilio.com → Account Dashboard → Account Info → "Account SID" (starts with AC).', placeholder: 'AC…', pattern: '/^AC[0-9a-f]{32}$/i', patternHint: 'The Account SID starts with AC followed by 32 letters and numbers.'),
                new Field('auth_token', 'Auth token', 'Same box → "Auth Token" → Show, then copy.', secret: true),
                new Field('messaging_service_sid', 'Messaging service SID (alerts)', 'Optional, for account texts (alerts). console.twilio.com → Messaging → Services → your service → "Messaging Service SID" (starts with MG). US numbers need A2P 10DLC registration first.', required: false, placeholder: 'MG…', pattern: '/^MG[0-9a-f]{32}$/i', patternHint: 'A Messaging Service SID starts with MG. A value starting with SK is an API key: put it in the API key box below instead. Leave this box empty if you have no messaging service.'),
                new Field('verify_service_sid', 'Verify service SID', 'console.twilio.com → Verify → Services → your service (e.g. "Charm Network Global") → "Service SID" (starts with VA).', placeholder: 'VA…', pattern: '/^VA[0-9a-f]{32}$/i', patternHint: 'The Verify service SID starts with VA. Open Verify → Services in the Twilio console and copy the Service SID.'),
                new Field('api_key_sid', 'API key SID (optional)', 'Optional and safer: console.twilio.com → Account → API keys & tokens → Create API key (Standard). The SID starts with SK. When set, the platform signs in with this key instead of the Auth Token, so you can revoke it on its own.', required: false, placeholder: 'SK…', pattern: '/^SK[0-9a-f]{32}$/i', patternHint: 'An API key SID starts with SK followed by 32 letters and numbers.'),
                new Field('api_key_secret', 'API key secret (optional)', 'The secret shown once when you create the API key. Needed together with the API key SID.', secret: true, required: false),
            ],
        };
    }

    /**
     * The guide shown beside the form.
     *
     * @return array{intro: string, steps: list<array{title: string, body: list<string>}>, links: list<array{label: string, url: string}>, sandbox: string, live: string}
     */
    public static function guide(Provider $provider): array
    {
        return match ($provider) {
            Provider::Nmi => [
                'intro' => 'NMI is the card gateway behind your 1Merchant account. Members type their card into secure fields hosted by NMI, so card numbers never touch CNG\'s servers. The card is saved in NMI\'s Customer Vault for auto-ship and installments.',
                'steps' => [
                    ['title' => 'Get a test (sandbox) account', 'body' => ['Ask 1Merchant for an NMI test account, or request a free sandbox from NMI\'s developer site.', 'Test accounts never move real money, so you can try the whole join and auto-ship flow safely. The portal shows a red "Test Account" badge.']],
                    ['title' => 'Create the private key', 'body' => ['NMI portal → Options → Settings → Security Keys → Add a New Private Key.', 'Name it "CNG Platform", choose your user, and check API only (uncheck Cart and V4 API). Then Create.', 'Copy the key into "Private security key" here straight away. NMI shows it in full only once.']],
                    ['title' => 'Create the public tokenization key', 'body' => ['Same page → Public Security Keys → Add a New Public Key → Tokenization.', 'Copy it into "Public tokenization key". This one is meant to be public: it powers the secure card fields.']],
                    ['title' => 'Add the webhook (refunds and chargebacks made in NMI)', 'body' => ['Options → Settings → Webhooks → Add. Paste the NMI webhook address shown below (use Copy).', 'Move only these three to Subscribed Events: chargeback.batch.complete, transaction.refund.success, transaction.void.success. Leave recurring, sale, settlement, and the rest out: the platform runs auto-ship itself.', 'Save Changes, then copy the Signing Key shown on the Webhooks page into "Webhook signing key".']],
                    ['title' => 'Check the Customer Vault', 'body' => ['"Customer Vault" should appear in the NMI left menu. Auto-ship and saved cards need it.', 'If it is missing, ask 1Merchant (Support@1Merchant.com · 866 770 8732) to enable it.']],
                    ['title' => 'Save and test', 'body' => ['Select Save, then Test connection. A green tick means NMI accepted the key. At the top of this page set "Card payments use" to NMI.', 'Pay a test order with card 4111 1111 1111 1111, any future expiry date, and any 3-digit code: it shows Paid on Books orders and in NMI → Transaction Reports.', 'Refund that payment in NMI. Within a minute the refund shows on Refunds & clawbacks and the commissions are reversed. This proves the webhook works.']],
                    ['title' => 'Go live', 'body' => ['Repeat steps 2–6 on the Live tab with the keys from your live NMI account.', 'Then select Go live and confirm with the SMS code. Real cards are charged from that moment.']],
                ],
                'links' => [['label' => 'NMI merchant portal', 'url' => 'https://secure.nmi.com/merchants/login.php']],
                'sandbox' => 'Test account keys. No real money moves.',
                'live' => 'Live keys from your 1Merchant / NMI account. Real cards are charged.',
            ],
            Provider::Stripe => [
                'intro' => 'Stripe is offered as an optional card gateway, mainly for testing. Choose which gateway takes new card payments at the top of this page. Cards saved with one gateway always renew with that same gateway.',
                'steps' => [
                    ['title' => 'Open Stripe in test mode', 'body' => ['Sign in at dashboard.stripe.com with CNG\'s Stripe account (or create one).', 'Switch on "Test mode" at the top right. Test mode never moves real money.']],
                    ['title' => 'Copy the API keys', 'body' => ['Developers → API keys.', 'Copy the Publishable key (pk_test_…) and, after selecting Reveal, the Secret key (sk_test_…) into the boxes here.']],
                    ['title' => 'Add the webhook', 'body' => ['Developers → Webhooks → Add endpoint. Paste the webhook address shown below.', 'Choose the events charge.refunded and charge.dispute.created, then save.', 'Copy the endpoint\'s Signing secret (whsec_…) into "Webhook signing secret".']],
                    ['title' => 'Save and test', 'body' => ['Select Save, then Test connection.', 'In test mode, pay with card 4242 4242 4242 4242, any future expiry date, and any 3-digit code.']],
                    ['title' => 'Use Stripe for new card payments', 'body' => ['At the top of this page, under "Card payments use", choose Stripe and confirm with the SMS code.']],
                    ['title' => 'Going live (optional)', 'body' => ['Activate the Stripe account, repeat steps 2–3 with live keys (pk_live_ / sk_live_) on the Live tab, then select Go live.']],
                ],
                'links' => [['label' => 'Stripe API keys', 'url' => 'https://dashboard.stripe.com/test/apikeys'], ['label' => 'Stripe webhooks', 'url' => 'https://dashboard.stripe.com/test/webhooks']],
                'sandbox' => 'Stripe test mode keys (pk_test_ / sk_test_). No real money moves.',
                'live' => 'Stripe live keys (pk_live_ / sk_live_). Real cards are charged.',
            ],
            Provider::Paymenture => [
                'intro' => 'Paymenture pays members their released commissions into their Paymenture e-wallet. Each member is set up in Paymenture the first time they are paid (or when they link their account in the wallet), and each approved payout is paid from CNG\'s Tenant Distribution Wallet at Paymenture. Paymenture tells the platform when each payout completes; the platform checks every update with Paymenture before marking it paid, and checks again every hour.',
                'steps' => [
                    ['title' => 'Ask Paymenture for API credentials', 'body' => ['Email help@paymenture.com for a sandbox API key and API secret for CNG\'s tenant, and later the live ones.', 'Ask them to set payout processing for the API (the platform confirms each payout itself, because Finance already approved the batch in CNG).', 'Optional: ask them to switch on SSO for CNG\'s tenant, so members can open their Paymenture wallet from CNG without a password.']],
                    ['title' => 'Copy the credentials', 'body' => ['API address: https://sandbox-api.tygapay.com for the sandbox, https://api.tygabank.com for live.', 'Enter the API key and API secret.', 'Wallet sign-in from CNG: choose Yes only after Paymenture confirms SSO is on.']],
                    ['title' => 'Webhook address and firewall', 'body' => ['The webhook address below is sent with every payout automatically; nothing to set up at Paymenture.', 'The site sits behind Cloudflare: if a Cloudflare rule blocks bots, allow Paymenture\'s webhook address 34.121.162.156 (sandbox) and ask Paymenture for the production one.']],
                    ['title' => 'Fund the distribution wallet', 'body' => ['Payouts are paid from CNG\'s Tenant Distribution Wallet at Paymenture. It is funded through Paymenture or your account manager, outside the API, and its balance is not shown by the API.', 'Escrow & payouts shows the total of each batch and the 14-day outlook. Fund at least that, then record the funding in Escrow & payouts so automatic payouts can run.']],
                    ['title' => 'Test, then go live', 'body' => ['Select Save, then Test connection: it signs a request and shows CNG\'s tenant name.', 'Pay one small sandbox batch to a test member and check it in the Paymenture dashboard.', 'Repeat on the Live tab with the live address and credentials, then Go live.']],
                ],
                'links' => [['label' => 'Paymenture API documentation', 'url' => 'https://paymenture-docs.web.app/docs/transactions-payouts']],
                'sandbox' => 'Paymenture sandbox (sandbox-api.tygapay.com): no real money moves.',
                'live' => 'Paymenture live (api.tygabank.com): members are paid real money.',
            ],
            Provider::PayQuicker => [
                'intro' => 'PayQuicker pays members their released commissions. Each member is set up as a PayQuicker payee the first time they are paid (or when they link their account in the wallet), and each approved payout is sent from CNG\'s funding account. Payment statuses are checked every hour.',
                'steps' => [
                    ['title' => 'Ask for API v2 sandbox credentials', 'body' => ['Ask your PayQuicker representative for API v2 sandbox credentials (client ID and secret) and the sandbox address.', 'Ask which details their program requires for a new payee (for example date of birth or address), so MCS can confirm the platform sends them.']],
                    ['title' => 'Copy the credentials and funding account', 'body' => ['Enter the API address, client ID, and secret.', 'Enter the funding account token (starts with acct-): the account CNG funds and pays members from.']],
                    ['title' => 'Member portal', 'body' => ['Enter the member portal address: members see a button to it in their wallet.']],
                    ['title' => 'Fund the account before each batch', 'body' => ['Escrow & payouts shows the total of each batch. Transfer that amount to the funding account, then approve the batch with the funding reference and an SMS code.']],
                    ['title' => 'Test, then go live', 'body' => ['Select Save, then Test connection: it signs in and finds the funding account.', 'Send one small sandbox batch to a test member and check it in the PayQuicker portal.', 'Repeat on the Live tab with the live address and credentials, then Go live.']],
                ],
                'links' => [['label' => 'PayQuicker API v2 documentation', 'url' => 'https://docs.payquicker.io']],
                'sandbox' => 'PayQuicker sandbox: no real money moves.',
                'live' => 'PayQuicker live: members are paid real money.',
            ],
            Provider::Email => [
                'intro' => 'Every email the platform sends (sign-in alerts, receipts, auto-ship reminders, payout notices) goes through this provider. Until it is set up here, the server\'s own mail settings are used, so password resets always work.',
                'steps' => [
                    ['title' => 'Postmark', 'body' => ['Servers → your server → API Tokens → copy the Server API token.', 'Use it as both SMTP username and password, with server smtp.postmarkapp.com, port 587, TLS.', 'Sender Signatures → add and verify charmnetworkglobal.com (add the DKIM and Return-Path records it shows to your domain).']],
                    ['title' => 'SendGrid', 'body' => ['Settings → API Keys → Create API Key with "Mail Send" access, and copy it.', 'Username: apikey · password: the API key · server smtp.sendgrid.net · port 587 · TLS.', 'Settings → Sender Authentication → authenticate your domain (add the DNS records shown).']],
                    ['title' => 'Amazon SES', 'body' => ['SES console → SMTP settings → Create SMTP credentials. These are different from your AWS access keys.', 'Server: the SMTP endpoint shown there (email-smtp.<region>.amazonaws.com) · port 587 · TLS.', 'Verify your domain under Identities, and request production access so you can email any member.']],
                    ['title' => 'Mailgun', 'body' => ['Sending → Domain settings → SMTP credentials → create a login and password.', 'Server: smtp.mailgun.org (EU accounts: smtp.eu.mailgun.org) · port 587 · TLS.', 'Add the DNS records Mailgun shows for your domain and wait for it to verify.']],
                    ['title' => 'Save and send a test email', 'body' => ['Choose the provider, fill in the boxes, select Save, then Test connection. A test email is sent to the "Send from" address.', 'Then select Go live on the Live tab when you switch over for launch.']],
                ],
                'links' => [['label' => 'Postmark', 'url' => 'https://account.postmarkapp.com'], ['label' => 'SendGrid', 'url' => 'https://app.sendgrid.com'], ['label' => 'Amazon SES', 'url' => 'https://console.aws.amazon.com/ses/'], ['label' => 'Mailgun', 'url' => 'https://app.mailgun.com']],
                'sandbox' => 'A test sender, e.g. Postmark\'s test server or a SendGrid key used only for testing.',
                'live' => 'The sender used for every member email.',
            ],
            Provider::Zendesk => [
                'intro' => 'Members open support tickets on D14. Each ticket is created in Zendesk with the member\'s name, email, member number, and any order it is about, and its status shows back on D14. Until Zendesk is set up, tickets are kept on the platform and nothing is lost.',
                'steps' => [
                    ['title' => 'Sign in as a Zendesk admin', 'body' => ['Tickets the platform creates are recorded as created by whoever makes the OAuth client. Zendesk suggests a dedicated admin account (for example platform@charmnetworkglobal.com) for this.']],
                    ['title' => 'Create an OAuth client', 'body' => ['Admin Center → Apps and integrations → APIs → OAuth clients → Add OAuth client.', 'Name: "Charm Network Global platform". Identifier: for example cng_platform. Client kind: Confidential. No redirect URL is needed.', 'Save, then copy the Secret. Zendesk shows it only once.']],
                    ['title' => 'Fill in and test', 'body' => ['Enter your subdomain, the client Identifier, and the Secret. Select Save, then Test connection. The platform asks Zendesk for a short-lived access token (about 30 minutes) and renews it by itself.']],
                    ['title' => 'Optional: a view for CNG tickets', 'body' => ['Every ticket carries the tag "cng" plus its category (orders, commissions, payouts, account, or other), so you can build views and triggers on them.']],
                ],
                'links' => [['label' => 'Zendesk: moving from API tokens to OAuth', 'url' => 'https://developer.zendesk.com/documentation/authentication/oauth-migration/']],
                'sandbox' => 'A Zendesk sandbox or trial account.',
                'live' => 'Your real Zendesk account.',
            ],
            Provider::Mailchimp => [
                'intro' => 'Members who opt in to email marketing (D13) are added to your Mailchimp audience, tagged with their status. Members who opt out, or unsubscribe in Mailchimp, are unsubscribed on both sides. Members who never opted in are never sent.',
                'steps' => [
                    ['title' => 'Create an API key', 'body' => ['In Mailchimp, select your profile → Extras → API keys → Create A Key, name it "CNG platform" and copy it.']],
                    ['title' => 'Copy the audience ID', 'body' => ['Audience → All contacts → Settings → Audience name and defaults. Copy the Audience ID.']],
                    ['title' => 'Choose a webhook secret and save', 'body' => ['Type a long random phrase as the webhook secret, then Save and Test connection.']],
                    ['title' => 'Add the webhook in Mailchimp', 'body' => ['Audience → Settings → Webhooks → Create new webhook. Paste the webhook address shown below, tick "Unsubscribes" and "Cleaned address", and save.']],
                ],
                'links' => [['label' => 'Mailchimp API keys', 'url' => 'https://mailchimp.com/help/about-api-keys/'], ['label' => 'Mailchimp webhooks', 'url' => 'https://mailchimp.com/help/set-up-webhooks/']],
                'sandbox' => 'A separate test audience.',
                'live' => 'The audience you send campaigns to.',
            ],
            Provider::Fx => [
                'intro' => 'Optional. Used once a day to show members outside the US an approximate amount in their own currency next to US dollars ("about MX$3,400"). Prices, commissions, and payouts stay in US dollars; nothing is charged or paid from these rates.',
                'steps' => [
                    ['title' => 'Create an account', 'body' => ['Sign up at openexchangerates.org with a CNG email address. The free plan is enough.']],
                    ['title' => 'Copy the App ID', 'body' => ['Account → App IDs → copy the ID.']],
                    ['title' => 'Save and test', 'body' => ['Paste it, then Save and Test connection. Rates refresh every morning.']],
                ],
                'links' => [['label' => 'Open Exchange Rates', 'url' => 'https://openexchangerates.org/account/app-ids']],
                'sandbox' => 'Any App ID works for testing.',
                'live' => 'The App ID used in production.',
            ],
            Provider::Ai => [
                'intro' => 'Optional. Without it, the help assistant still answers questions about the member\'s own account and finds help articles. With it, the assistant can also word answers to other questions, using only your approved help articles and the member\'s own records. It never predicts earnings, and every answer is checked for income and health claims before it is shown.',
                'steps' => [
                    ['title' => 'Create an Anthropic account for CNG', 'body' => ['Sign up at console.anthropic.com with a CNG email address and add a payment method under Billing.', 'Under Settings → Limits you can also set a monthly spend limit.']],
                    ['title' => 'Create an API key', 'body' => ['Settings → API keys → Create key. Name it "CNG help assistant" and copy it.']],
                    ['title' => 'Save and test', 'body' => ['Paste the key, keep the suggested model, choose a monthly question limit, then Save and Test connection.']],
                ],
                'links' => [['label' => 'Anthropic API keys', 'url' => 'https://console.anthropic.com/settings/keys'], ['label' => 'Anthropic privacy and data use', 'url' => 'https://www.anthropic.com/legal/commercial-terms']],
                'sandbox' => 'A key for testing, with a low spend limit.',
                'live' => 'The key used for members.',
            ],
            Provider::Avalara => [
                'intro' => 'Avalara AvaTax works out the sales tax on each Books order from the shipping address, and records the sale for your tax returns. Membership fees are not sent to Avalara.',
                'steps' => [
                    ['title' => 'Get a sandbox account', 'body' => ['Sign up for a free AvaTax sandbox on Avalara\'s developer site. Your live account comes from Avalara\'s sales team.', 'The sandbox calculates real tax rates but nothing is reported.']],
                    ['title' => 'Copy the Account ID and create a license key', 'body' => ['In AvaTax, open Settings → License and API keys.', 'Copy the Account ID.', 'Select Generate license key and copy it straight away. A new key stops the old one working, so only do this once per environment.']],
                    ['title' => 'Find the company code', 'body' => ['Settings → Manage companies. Copy the company code for Charm Network Global.']],
                    ['title' => 'Tell AvaTax where you collect tax', 'body' => ['In AvaTax, set up nexus (the states where CNG must collect sales tax). Your accountant decides this; AvaTax only charges tax where nexus is set.']],
                    ['title' => 'Enter the ship-from address and test', 'body' => ['Fill in the ship-from address and tax codes here, Save, then Test connection.']],
                    ['title' => 'Go live', 'body' => ['Repeat on the Live tab with your production account, then select Go live.']],
                ],
                'links' => [['label' => 'AvaTax sandbox portal', 'url' => 'https://sandbox.admin.avalara.com'], ['label' => 'AvaTax live portal', 'url' => 'https://admin.avalara.com']],
                'sandbox' => 'Calculates tax but reports nothing.',
                'live' => 'Tax is calculated and committed for your returns.',
            ],
            Provider::Lulu => [
                'intro' => 'Lulu prints the book for every paid Books order and posts it to the member. Lulu charges the print and postage cost to the card on your Lulu account; members pay CNG\'s flat shipping.',
                'steps' => [
                    ['title' => 'Create the sandbox account', 'body' => ['Sign up on Lulu\'s sandbox developer site. It is separate from the live site and prints nothing.']],
                    ['title' => 'Copy the API keys', 'body' => ['Sign in, open your name (top right) → API Keys.', 'Copy the Client Key and Client Secret into the boxes here.']],
                    ['title' => 'Add a payment card in Lulu', 'body' => ['Lulu takes payment for each print job from the card on your Lulu account. In the sandbox, use Lulu\'s test card.']],
                    ['title' => 'Upload the book', 'body' => ['Open the Books product card below and upload the interior PDF and the cover PDF.', 'Enter the Lulu product spec code (pod package ID). You can find it with Lulu\'s pricing calculator once you pick the trim size, paper, binding, and color.']],
                    ['title' => 'Save, test, and register updates', 'body' => ['Select Save, then Test connection.', 'Then select Register webhook, so Lulu tells us when each book is printed and shipped and members see the tracking link.']],
                    ['title' => 'Go live', 'body' => ['Repeat on the Live tab with keys from the live developer site, then select Go live.']],
                ],
                'links' => [['label' => 'Lulu sandbox developer site', 'url' => 'https://developers.sandbox.lulu.com'], ['label' => 'Lulu live developer site', 'url' => 'https://developers.lulu.com'], ['label' => 'Lulu pricing calculator', 'url' => 'https://www.lulu.com/pricing']],
                'sandbox' => 'Jobs are created but never printed.',
                'live' => 'Every paid Books order is printed and shipped, at Lulu\'s cost to CNG.',
            ],
            Provider::Shopify => [
                'intro' => 'The platform reads clothing orders from billyisaac.shop to credit members and set clothing ranks, and adds every member to the store as a customer tagged "CNG Member" (Sprint 25h). Since January 2026 Shopify apps are created in the Dev Dashboard, so CNG creates the app itself and MCS never needs a staff login.',
                'steps' => [
                    ['title' => 'Create the app (about 10 minutes)', 'body' => ['Go to dev.shopify.com and sign in with the account that owns billyisaac.shop.', 'Make sure you are in the same organization as the store; otherwise Shopify will refuse the connection.', 'Select Apps → Create app, and name it "CNG Platform".']],
                    ['title' => 'Give it the access it needs', 'body' => ['In the app\'s configuration, set the App URL to https://shopify.dev/apps/default-app-home (the app has no screens of its own).', 'Under Access scopes, choose read_orders, read_fulfillments, read_products, read_customers, write_customers, read_discounts, and write_discounts. read_fulfillments lets members track their clothing packages (Sprint 29g); write_customers adds members to the store as customers tagged "CNG Member"; write_discounts creates each member\'s personal 20% code (CNG-<member ID>). Neither can touch orders or payments.', 'Select Release to save that version. If the app already exists, add the missing scopes, release, and approve the update in the store.']],
                    ['title' => 'Install it on the store', 'body' => ['From the app\'s home page, select Install app, and choose billyisaac.shop. Approve the access.', 'In Shopify admin → Settings → Customer accounts, keep "Customer accounts" on (the new, code-based sign-in). Members sign in to the store with the same email they use in the back office.']],
                    ['title' => 'Copy the keys', 'body' => ['Open the app\'s Settings. Copy the Client ID and Client secret into the boxes here, with the store\'s .myshopify.com address.']],
                    ['title' => 'Save, test, and register order updates', 'body' => ['Select Save, then Test connection. The platform swaps the keys for a short-lived access token and refreshes it by itself.', 'Select Register webhooks so Shopify tells us about new, changed, and canceled orders, and about every package shipped and delivered. A nightly check also catches anything missed. After adding a scope, select Register webhooks again.']],
                    ['title' => 'Add the link script to the theme', 'body' => ['Shopify admin → Online Store → Themes → … → Edit code → layout/theme.liquid.', 'Paste the script below just above </body> and save. It remembers the member\'s ?ref= link (the latest link clicked wins, for 30 days) and adds it to the cart, so retail orders are credited to the right member.']],
                ],
                'links' => [['label' => 'Shopify Dev Dashboard', 'url' => 'https://dev.shopify.com'], ['label' => 'Shopify: client credentials', 'url' => 'https://shopify.dev/docs/apps/build/authentication-authorization/access-tokens/client-credentials-grant']],
                'sandbox' => 'A development store, for testing order sync before launch.',
                'live' => 'billyisaac.shop. Orders credit members and move clothing ranks.',
            ],
            Provider::Twilio => [
                'intro' => 'Twilio Verify sends the sign-in and confirmation codes by SMS. Until it is saved here, the platform uses the Twilio keys in the server settings, so the Owner can always sign in.',
                'steps' => [
                    ['title' => 'Copy the account keys', 'body' => ['Sign in at console.twilio.com. On the Account Dashboard, under Account Info, copy the Account SID and the Auth Token (select Show).']],
                    ['title' => 'Create a Verify service', 'body' => ['Open Verify → Services → Create new. Name it "Charm Network Global" (members see this name in the text).', 'Copy the Service SID, which starts with VA.']],
                    ['title' => 'Optional: account texts (alerts)', 'body' => ['To text members alerts (payments, payouts, their team), create Messaging → Services → "CNG alerts", add a number to it, and complete A2P 10DLC brand and campaign registration (US).', 'Copy the Messaging Service SID (MG…) into the box on the left. Members only get texts if they agreed to account texts and have not replied STOP.']],
                    ['title' => 'Upgrade from trial before launch', 'body' => ['A trial account only texts numbers you have verified in Twilio. Add a payment method to text every member.']],
                    ['title' => 'Save, test, and go live', 'body' => ['Select Save, then Test connection. Then select Go live and confirm with the code that arrives through the new settings.']],
                ],
                'links' => [['label' => 'Twilio console', 'url' => 'https://console.twilio.com']],
                'sandbox' => 'Test credentials or a trial account.',
                'live' => 'Codes are sent to every member\'s phone.',
            ],
        };
    }

    /** @return list<array{label: string, route: string, note: string, params?: array<string, string>}> */
    public static function webhooks(Provider $provider): array
    {
        return match ($provider) {
            Provider::Stripe => [['label' => 'Stripe webhook address', 'route' => 'webhooks.stripe', 'note' => 'Add it in Stripe (step 3) for refunds and disputes.']],
            Provider::Nmi => [['label' => 'NMI webhook address', 'route' => 'webhooks.nmi', 'note' => 'Add it in NMI → Options → Settings → Webhooks with the events chargeback.batch.complete, transaction.refund.success and transaction.void.success.']],
            Provider::Paymenture => [['label' => 'Paymenture webhook address', 'route' => 'webhooks.payouts', 'params' => ['provider' => 'paymenture'], 'note' => 'Sent with every payout automatically. Shown here so you can allow it in Cloudflare if needed.']],
            Provider::Lulu => [['label' => 'Lulu status updates', 'route' => 'webhooks.lulu', 'note' => 'Registered for you by "Register webhook".']],
            Provider::Shopify => [['label' => 'Shopify order updates', 'route' => 'webhooks.shopify', 'note' => 'Registered for you by "Register webhooks".']],
            Provider::Mailchimp => [['label' => 'Mailchimp webhook address', 'route' => 'webhooks.mailchimp', 'note' => 'Shown once the keys are saved. Add it in Mailchimp (step 4). The address contains a code made from your webhook secret, so keep it private.']],
            Provider::Twilio => [['label' => 'Twilio messaging webhook (optional)', 'route' => 'webhooks.twilio-sms', 'note' => 'If CNG texts members from a Twilio number, set this as the number\'s "A message comes in" webhook so STOP replies opt members out at once.']],
            default => [],
        };
    }

    /** The theme script for Shopify attribution (D7 / A5). */
    public static function shopifyScript(): string
    {
        return <<<'HTML'
<script>
/* Charm Network Global: remember the latest member link (?ref=, last click wins, 30 days) and add it to the cart. */
(function () {
  var name = 'cng_ref', days = 30;
  var ref = new URLSearchParams(location.search).get('ref');
  var saved = document.cookie.match(/(?:^|; )cng_ref=([^;]+)/);
  if (ref && /^[a-z0-9-]{1,40}$/i.test(ref) && (!saved || decodeURIComponent(saved[1]) !== ref)) {
    document.cookie = name + '=' + encodeURIComponent(ref) + ';path=/;max-age=' + days * 86400 + ';SameSite=Lax';
    saved = [null, encodeURIComponent(ref)];
  }
  if (!saved || sessionStorage.getItem(name) === saved[1]) return;
  fetch('/cart/update.js', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ attributes: { cng_ref: decodeURIComponent(saved[1]) } })
  }).then(function () { sessionStorage.setItem(name, saved[1]); });
})();
</script>
HTML;
    }
}
