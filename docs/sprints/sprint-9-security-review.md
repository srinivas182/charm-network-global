# Sprint 9: Internal security review before the penetration test

**Goal:** a modern, easy-to-use, interactive platform that helps CNG grow and members work more productively. Sprint 9 closes the gaps an outside tester would find first, so the paid penetration test spends its time on deeper issues.

## 1. Start of sprint
- **Requirement:** the fifth recommendation after Sprint 5, a penetration test before the first payout batch. An internal review comes first.
- **Market leaders:** MLM platforms usually go to a penetration test cold. The report then fills with basic findings (missing headers, weak passwords, rate limits), which leaves less time for business-logic tests.
- **Recommendations (approved: "continue with your recommendations"):** review against OWASP ASVS level 2 and the Top 10; fix what is found; write the tester's scope.

## 2. What was built
Six fixes; details in `docs/security/security-review.md`:
1. A per-response script nonce in the security policy, so other inline scripts are refused.
2. Secure session cookies by default in production, enforced by the go-live check.
3. Passwords of at least 10 characters with letters and numbers; known breached passwords refused in production.
4. A per-account login limit across all addresses, plus constant-time checks for unknown emails.
5. Rate limits on forgot-password and reset-password.
6. Outbound address checks in Connections against SSRF.

Plus the penetration-test scope for the outside testers (section 4 of the review).

### 2.1 Tests (7 new)
- Script nonce: present, different per response, no `unsafe-inline` for scripts, and every inline script on the page carries it. A browser check caught the route-list script and it was fixed.
- Cookie settings and the go-live requirement.
- Password strength.
- Account lock-out across addresses.
- Reset rate limit.
- Refused private, plain-http, credentialed and off-domain addresses.

## 3. Recommendations
1. Book the penetration test on staging with the scope in `docs/security/security-review.md` section 4, after the QA-24 load test.
2. After launch, add an authenticator app or passkeys as the second factor for the Owner and Finance roles.
