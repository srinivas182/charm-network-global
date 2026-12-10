# ADR 0011: Privacy deletion anonymises; legal records stay

**Status:** accepted (Sprint 5, 10 Dec 2026)

## Context
Members can ask for their personal data to be deleted under the CCPA or UK GDPR. The platform also holds records it must keep:
- orders and sales tax;
- commissions, payouts and fees;
- W-9 / W-8BEN forms;
- proof of marketing consent;
- the audit log.

A member's position also anchors other people's uplines. The starter kit's "Delete account" erased the user row outright. That would have failed against the ledger, or cascaded through it.

## Decision
- Deletion is a **request**. It is verified by an SMS code (or password, or staff). It is reviewed on A13, has a legal deadline, and can be extended once or denied with a reason.
- Carrying it out **anonymises**:
  - name, email, mobile, street address, saved cards, payout account, devices, sessions, ticket text, retail customer names and ID images are removed or replaced;
  - sign-in is disabled;
  - marketing is turned off on every channel, and the Mailchimp contact is deleted.
- **Kept, under the anonymous member number:**
  - orders, with state and ZIP kept for sales tax;
  - the ledger;
  - tax forms;
  - consent proofs;
  - the audit log;
  - the genealogy position.
  The member is told this in the response.
- A request is blocked while a payout is in flight. A balance still owed, or a downline, is shown as a warning that staff must acknowledge.
- "Delete account" in Settings opens such a request.

## Consequences
- The ledger stays append-only and correct; nobody's upline changes.
- Tax reporting for a deleted member still works for the years the law requires.
- Retention of the kept records (for example, deleting tax forms after the IRS period) is a later, scheduled job. **TO BE CONFIRMED** with CNG's counsel.
