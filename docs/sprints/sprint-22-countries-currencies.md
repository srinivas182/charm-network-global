# Sprint 22: More countries and currencies

Branch `sprint/22-countries-currencies`. New staff screen **A25 · Countries**; country choice and
waiting list at join; country rules for addresses, shipping, tax and payouts; approximate local
amounts.

## 1. Start of sprint

### 1.1 Requirement
Let CNG grow beyond the United States safely, one country at a time.

### 1.2 Market leaders and where they fall short
- **Exigo, ByDesign and Trinity** offer multi-currency and per-country settings.
- **No legal check:** countries are opened without one, though direct-selling law varies and a
  few countries ban multi-level pay.
- **Exchange rates change commissions** after the fact.
- **Comp plan copies per country** drift out of step.
- **No sanctions screening.**
- **Surprise shipping and import tax** at checkout.

### 1.3 Recommendations (approved: "yes")
1. Country list in admin, every country closed by default. Opening needs a checklist and is
   audited. Sanctioned countries can never open.
2. One comp plan worldwide, earned and held in USD. Local amounts are shown as "about", from a
   daily exchange rate.
3. Checkout charges USD and shows an approximate local total. International shipping is priced
   per country instead of a flat $25.
4. Import tax: Avalara where CNG collects it, otherwise a clear "you pay import duties" notice.
5. Payouts in local currency through PayQuicker where it works; the wallet tells members if
   payouts are not available in their country.
6. Per-country address formats, extra legal terms, and language (Spanish exists).
7. Waiting list for closed countries.

## 2. What was built
- **`app/Domain/Markets`**
  - `CountryCatalog`: 51 countries with currency, decimals and address rules. It also holds the
    OFAC comprehensively sanctioned countries (Cuba, Iran, North Korea, Syria), which can never be
    opened or offered, and cautions for China, South Korea, India, the UK and Brazil.
  - `Market`: status, shipping price, tax mode (`sales_tax` or `duties_notice`), payout
    providers, a 5-item checklist (legal review, documents, shipping, tax, payouts), extra terms
    in English and Spanish with a version, and notes.
  - `Markets` covers saving settings, opening, closing and the address rules:
    - opening needs the full checklist and at least one payout provider, plus a reason;
    - opening emails the waiting list once and then deletes it;
    - closing needs a reason and stops new joins, but members already there keep ordering;
    - the US cannot be closed;
    - only open countries can be new addresses, except a member's own country.
  - `ExchangeRates` and `FxClient`: optional Open Exchange Rates provider in Integrations,
    refreshed daily by `cng:fx-refresh`. Rates are parsed from the JSON text into integers, so no
    floating point is used (rule 1). Rates older than 3 days are hidden. They are for display
    only; nothing is charged or paid from them.
- **Checkout**
  - Shipping uses the country's price, or the plan's international rate if none is set.
  - Duties-notice countries pay no tax at checkout and see a clear notice; Avalara is skipped for
    them, and their tax status is "not_applicable".
  - The quote shows an approximate local total.
  - Postal code and state are required only where the country uses them.
- **Join**
  - Step 1 asks the country the person lives in. "My country is not listed" opens the waiting
    list: one email when the country opens, then the details are deleted.
  - Step 3 shows the country's extra terms with their own checkbox, recorded in
    `agreement_acceptances` as `country_terms_XX` with its version.
  - Each member's country is stored; existing members were filled in from their latest address.
- **Upgrade safety:** the US opens automatically. Any country where members already lived at
  upgrade also stays open, flagged on A25 to complete its checklist.
- **Payouts:** a member whose country does not support CNG's chosen provider sees "Payouts are not
  available in your country yet".
- **Member screens:** the wallet shows "about MX$…" for members outside the US. The address form
  lists only open countries.
- **Staff A25** (permission `markets.manage`, Owner by default): every country with status,
  members, people waiting and today's rate; the checklist, shipping, tax, payouts, terms and
  notes; open and close with a reason.
- **Rate limits:** named limiters replace the plain "N per minute" limits for the waiting list,
  the help assistant and the API screen. The plain form shared one counter with the join flow's
  own limit, so someone who had just tried to join could be refused the waiting list.

### 2.1 Tests
`tests/Feature/Sprint22/CountriesTest.php`: 9 tests and 1 todo. They cover:
- only the US open at the start;
- the waiting list, including no duplicates, no sanctioned countries, a single email on opening
  and deletion afterwards;
- joining from Mexico: country terms required and recorded, Mexico shipping, the duties notice,
  no tax, and tax reporting skipped;
- open-country addresses, and members in a closed country not being cut off;
- postal and state rules;
- opening rules (checklist, payout provider, sanctions, permission);
- the payout check;
- exchange rates (parsing without floats, rounding, refresh, the member's rate, hiding stale
  rates);
- US tax unchanged.

Vitest: `local-money.test.ts` checks the same integer conversion and the currency symbols.

## 3. To be confirmed (CNG)
- Which countries to open first, and in what order (Mexico, Canada and Puerto Rico are the usual
  first steps).
- Whether NMI accepts non-US cards (and whether to charge in local currencies). Today everything is
  charged in US dollars.
- A lawyer's review per country, and any extra terms each country needs.
- Lulu's real shipping cost per country, before setting each price.
- Whether CNG registers to collect VAT/GST anywhere (then that country uses "sales_tax").

## 4. End-of-sprint review
- Changes during the sprint:
  - the waiting list could be refused right after a join attempt (shared rate counter); fixed
    with named limiters, also applied to the Sprint 20 and 21 limits;
  - an unknown currency code ran into the number ("XYZ5.00"); fixed;
  - sanctioned countries showed only their code on A25; they now show their names;
  - "1 members" now reads "1 member".
