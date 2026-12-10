# Internal security review and penetration-test scope

**Date:** 10 Dec 2026 (Sprint 9) · **Reviewer:** MCS, an internal review based on OWASP ASVS 4.0 level 2 and the OWASP Top 10. **Next step:** an independent penetration test on staging before the first payout batch.

## 1. Fixed in this review

| # | Finding | Risk | Fix |
|---|---|---|---|
| 1 | The security policy allowed inline scripts (`script-src 'unsafe-inline'`) | An injected script would run | A fresh nonce on every response. The Vite tags and the route list (Ziggy) carry it; every other inline script is refused. Checked in a browser: sign-in, join and member pages run with no policy errors. |
| 2 | Session cookies were not forced to https in production (`.env.example` had `SESSION_SECURE_COOKIE=false`) | The cookie could travel over plain http | Secure by default when `APP_ENV=production`; `.env.example` set to true. The go-live check now requires secure, encrypted, http-only cookies. |
| 3 | Passwords only needed 8 characters | Easier guessing | At least 10 characters with letters and numbers. In production, passwords known from data breaches are refused (Have I Been Pwned range check: only a hash prefix leaves the server). The join form says so. |
| 4 | Login was limited per email **and** address together | Guesses spread over many addresses were never stopped | Also 10 tries per account from anywhere per 15 minutes. A password is checked even for unknown emails, so timing doesn't reveal which accounts exist. |
| 5 | No rate limit on "forgot password" or "reset password" | Email flooding; token guessing | 6 per minute and 10 per minute. |
| 6 | API and portal addresses typed into Connections were not checked | An admin setting could make the server call internal systems (SSRF), such as a cloud metadata address | Only public `https` addresses, with no credentials in the address. Private, local and reserved addresses are refused. PayQuicker's API must be on `payquicker.io`. |

## 2. Already in place (checked)

| Area | Control |
|---|---|
| Authentication | Password plus an SMS code for everyone; trusted devices; recovery codes; new-device alert; disabled accounts refused; staff idle sign-out after 30 minutes; session list and remote sign-out. |
| Sensitive actions | A fresh SMS code for: refunds, payout batch approval and resolution, payout account change, gateway and payout-provider switch, go-live, plan rules, genealogy moves, 1099 full-TIN export, data requests. |
| Authorisation | Every admin route checks its own capability. Member routes that take an id check ownership: retail sales, data downloads, team (downline within 5 levels only). Tested per role. |
| Webhooks | Signature checks: Shopify HMAC, Stripe `v1` with 5-minute tolerance, NMI `t/s`, Twilio `X-Twilio-Signature`; Mailchimp uses a private address code. Each event is processed exactly once. Webhook values are never trimmed. |
| Data protection | Encrypted at rest: provider secrets, tax numbers (last four shown), ID images (opened only by reviewers, never cached, every view audited), data downloads. Card numbers never reach CNG (NMI / Stripe hosted fields). Sentry does not send personal data. |
| Input and output | Validated requests; integer-cent money; parameterised queries; React escaping; CSRF on every form except signed webhooks; uploads limited by type and size. |
| Headers | HSTS (production), `X-Frame-Options: DENY`, `frame-ancestors 'none'`, `nosniff`, a strict referrer policy, permissions policy and COOP. |
| Records | Append-only audit log, commission ledger and consent records; data retention (Sprint 8). |
| Supply chain | `composer audit`, `npm audit` (high and above) and gitleaks on every pull request; Larastan level 8 with no baseline. |

## 3. Known residual risks (accepted or to be decided)

- `style-src 'unsafe-inline'` stays, because UI components set inline styles. Style injection is low risk, and scripts are blocked.
- SMS codes are the second factor. An authenticator app (TOTP) or passkeys for staff would be stronger. **Recommended** for the Owner and Finance roles after launch.
- The NMI and Stripe card forms load their scripts from their own hosts, which the policy allows. Check them once on staging with sandbox keys: this environment could not reach the providers.
- The SMTP server address in Connections is admin-chosen and not limited to public addresses, because an internal mail relay can be legitimate.
- The provider webhook formats for NMI (format), Paymenture (everything) and PayQuicker (signature) are to be confirmed with sandbox events.

## 4. Penetration test scope (for the outside testers)

**Target:** staging only, at the release tag under test, with sandbox providers. **Never production.**

**Accounts provided:** an Owner, one each of the Support, Compliance and Finance roles, two members in the same downline and one member in another line. Test mobiles receive SMS codes, or use the log verifier on staging.

**In scope:**
1. Authentication: login, SMS codes, recovery codes, trusted devices, password reset, session handling and remote sign-out, staff idle time-out.
2. Authorisation: every admin screen A1–A16 by role; member screens D3–D14 across members (direct object references: orders, team, wallet, retail log, data downloads, support tickets).
3. Money flows:
   - checkout with test cards (double submit, amount tampering, replayed checkout keys);
   - refunds and chargebacks;
   - payout batch approval and resolution;
   - payout account changes.
4. Webhooks: forged and replayed Shopify, Stripe, NMI, Twilio and Mailchimp events.
5. Data: KYC uploads (file type tricks, size), ID image access, the 1099 export, privacy downloads, CSV exports (formula injection).
6. Connections: secret handling, and outbound address restrictions (SSRF).
7. Client side: XSS through every text a member can enter (names, retail customers, tickets) as seen by staff screens.

**Out of scope:** denial-of-service volume tests (QA-24 covers load); provider systems themselves (NMI, Stripe, PayQuicker, Lulu, Avalara, Shopify, Twilio, Zendesk, Mailchimp); social engineering.

**Deliverables expected:** findings rated by CVSS with reproduction steps; a retest after fixes.
