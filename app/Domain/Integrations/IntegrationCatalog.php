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
                new Field('security_key', 'Private security key (API)', 'NMI portal → Settings → Security Keys → Add a New Private Key, tick "API", then copy the key. It is shown in full only once.', secret: true, placeholder: '32 letters and numbers'),
                new Field('tokenization_key', 'Public tokenization key', 'NMI portal → Settings → Security Keys → Add a New Public Key → choose "Tokenization". This key is safe to show in the browser; it only lets the secure card fields work.', placeholder: 'xxxxxx-xxxxxx-xxxxxx-xxxxxx'),
                new Field('webhook_signing_key', 'Webhook signing key', 'NMI portal → Settings → Webhooks → copy the Signing Key. Optional now; used from Week 4 for refunds and chargebacks.', secret: true, required: false),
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
                new Field('shipping_level', 'Shipping speed', 'MAIL (cheapest), PRIORITY_MAIL, GROUND, EXPEDITED or EXPRESS. Members pay the flat shipping in the comp plan whatever you choose.', default: 'MAIL'),
            ],
            Provider::Shopify => [
                new Field('shop_domain', 'Store address (myshopify.com)', 'Shopify admin → Settings → Domains. Use the address that ends in .myshopify.com, not billyisaac.shop.', placeholder: 'billy-isaac.myshopify.com'),
                new Field('client_id', 'Client ID', 'dev.shopify.com → Apps → CNG Platform → Settings → copy "Client ID".'),
                new Field('client_secret', 'Client secret', 'Same page → reveal and copy "Client secret". It also proves that order updates really come from Shopify.', secret: true),
            ],
            Provider::Twilio => [
                new Field('account_sid', 'Account SID', 'console.twilio.com → Account Dashboard → Account Info → "Account SID" (starts with AC).', placeholder: 'AC…'),
                new Field('auth_token', 'Auth token', 'Same box → "Auth Token" → Show, then copy.', secret: true),
                new Field('verify_service_sid', 'Verify service SID', 'console.twilio.com → Verify → Services → your service (e.g. "Charm Network Global") → "Service SID" (starts with VA).', placeholder: 'VA…'),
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
                'intro' => 'NMI is the card gateway behind your 1Merchant account. Members type their card into secure fields hosted by NMI, so card numbers never touch CNG\'s servers. The card is saved in NMI\'s Customer Vault for auto-ship and instalments.',
                'steps' => [
                    ['title' => 'Get a test (sandbox) account', 'body' => ['Ask 1Merchant for an NMI test account, or request a free sandbox from NMI\'s developer site.', 'Test accounts never move real money, so you can try the whole join and auto-ship flow safely.']],
                    ['title' => 'Check the Customer Vault is switched on', 'body' => ['In the NMI portal, open Settings and look for "Customer Vault".', 'If you can\'t see it, ask 1Merchant to enable Customer Vault on the account. Auto-ship needs it.']],
                    ['title' => 'Create the private key', 'body' => ['Settings → Security Keys → Add a New Private Key.', 'Name it "CNG Platform", tick the API permission, and save.', 'Copy the key into "Private security key" here. NMI shows it in full only once.']],
                    ['title' => 'Create the public tokenization key', 'body' => ['Settings → Security Keys → Add a New Public Key → Tokenization.', 'Copy it into "Public tokenization key". This one is meant to be public.']],
                    ['title' => 'Save and test', 'body' => ['Select Save, then Test connection. A green tick means NMI accepted the key.', 'In test mode, pay with card 4111 1111 1111 1111, any future expiry date and any 3-digit code.']],
                    ['title' => 'Go live', 'body' => ['Repeat steps 3–5 on the Live tab with the keys from your live NMI account.', 'Then select Go live and confirm with the SMS code. Real cards are charged from that moment.']],
                ],
                'links' => [['label' => 'NMI merchant portal', 'url' => 'https://secure.nmi.com/merchants/login.php']],
                'sandbox' => 'Test account keys. No real money moves.',
                'live' => 'Live keys from your 1Merchant / NMI account. Real cards are charged.',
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
                    ['title' => 'Upload the book', 'body' => ['Open the Books product card below and upload the interior PDF and the cover PDF.', 'Enter the Lulu product spec code (pod package ID). You can find it with Lulu\'s pricing calculator once you pick the trim size, paper, binding and colour.']],
                    ['title' => 'Save, test and register updates', 'body' => ['Select Save, then Test connection.', 'Then select Register webhook, so Lulu tells us when each book is printed and shipped and members see the tracking link.']],
                    ['title' => 'Go live', 'body' => ['Repeat on the Live tab with keys from the live developer site, then select Go live.']],
                ],
                'links' => [['label' => 'Lulu sandbox developer site', 'url' => 'https://developers.sandbox.lulu.com'], ['label' => 'Lulu live developer site', 'url' => 'https://developers.lulu.com'], ['label' => 'Lulu pricing calculator', 'url' => 'https://www.lulu.com/pricing']],
                'sandbox' => 'Jobs are created but never printed.',
                'live' => 'Every paid Books order is printed and shipped, at Lulu\'s cost to CNG.',
            ],
            Provider::Shopify => [
                'intro' => 'The platform reads clothing orders from billyisaac.shop to credit members and set clothing ranks. Since January 2026 Shopify apps are created in the Dev Dashboard, so CNG creates the app itself and MCS never needs a staff login.',
                'steps' => [
                    ['title' => 'Create the app (about 10 minutes)', 'body' => ['Go to dev.shopify.com and sign in with the account that owns billyisaac.shop.', 'Make sure you are in the same organisation as the store; otherwise Shopify will refuse the connection.', 'Select Apps → Create app, and name it "CNG Platform".']],
                    ['title' => 'Give it read-only access', 'body' => ['In the app\'s configuration, set the App URL to https://shopify.dev/apps/default-app-home (the app has no screens of its own).', 'Under Access scopes, choose read_orders, read_customers and read_products only.', 'Select Release to save that version.']],
                    ['title' => 'Install it on the store', 'body' => ['From the app\'s home page, select Install app and choose billyisaac.shop. Approve the read-only access.']],
                    ['title' => 'Copy the keys', 'body' => ['Open the app\'s Settings. Copy the Client ID and Client secret into the boxes here, with the store\'s .myshopify.com address.']],
                    ['title' => 'Save, test and register order updates', 'body' => ['Select Save, then Test connection. The platform swaps the keys for a short-lived access token and refreshes it by itself.', 'Select Register webhooks so Shopify tells us about new, changed and cancelled orders. A nightly check also catches anything missed.']],
                    ['title' => 'Add the link script to the theme', 'body' => ['Shopify admin → Online Store → Themes → … → Edit code → layout/theme.liquid.', 'Paste the script below just above </body> and save. It remembers the member\'s ?ref= link (first click wins, 30 days) and adds it to the cart, so retail orders are credited to the right member.']],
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
                    ['title' => 'Upgrade from trial before launch', 'body' => ['A trial account only texts numbers you have verified in Twilio. Add a payment method to text every member.']],
                    ['title' => 'Save, test and go live', 'body' => ['Select Save, then Test connection. Then select Go live and confirm with the code that arrives through the new settings.']],
                ],
                'links' => [['label' => 'Twilio console', 'url' => 'https://console.twilio.com']],
                'sandbox' => 'Test credentials or a trial account.',
                'live' => 'Codes are sent to every member\'s phone.',
            ],
        };
    }

    /** @return list<array{label: string, route: string, note: string}> */
    public static function webhooks(Provider $provider): array
    {
        return match ($provider) {
            Provider::Lulu => [['label' => 'Lulu status updates', 'route' => 'webhooks.lulu', 'note' => 'Registered for you by "Register webhook".']],
            Provider::Shopify => [['label' => 'Shopify order updates', 'route' => 'webhooks.shopify', 'note' => 'Registered for you by "Register webhooks".']],
            default => [],
        };
    }

    /** The theme script for Shopify attribution (D7 / A5). */
    public static function shopifyScript(): string
    {
        return <<<'HTML'
<script>
/* Charm Network Global: remember the member link (?ref=) and add it to the cart. */
(function () {
  var name = 'cng_ref', days = 30;
  var ref = new URLSearchParams(location.search).get('ref');
  var saved = document.cookie.match(/(?:^|; )cng_ref=([^;]+)/);
  if (ref && /^[a-z0-9-]{1,40}$/i.test(ref) && !saved) {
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
