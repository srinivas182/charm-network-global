# Sprint 29b · Approved website messages

Source: William's front-end review (27 Dec 2026): "We can not allow editable text as some members may say things that are
offensive or unauthorized. There has to be multi preformatted messages to select from." Decision (Srini, 28 Dec):
approved messages, plus custom text only after CNG approval.

## Requirement

Every piece of text on a member's website comes from wording CNG approved. Members may still write their own, but it
cannot go live until CNG staff approve it.

## Market leaders

- **Replicated sites** (Exigo, ByDesign, Party Plan Hub) lock the page text and let distributors change only a photo
  and contact details.
- **Social sharing tools** (e.g. Sendoso, Hootsuite Amplify) give employees a library of pre-approved posts to share.

## Their weaknesses

- Fully locked sites all look the same and feel impersonal; members stop sharing them.
- Pre-approved libraries go stale when only engineers can change them.

## Our recommendations (approved 29 Dec)

1. **Message library** (`site_messages`): 2–3 approved choices for each of the 15 places a visitor reads (headline,
   introduction, story, notes, titles, description) in English and Spanish, with `{first_name}`. New websites start
   with the first message of each place, so they publish straight away.
2. **Builder**: each text is a list of approved wording; "Write my own" opens a text box and explains that CNG checks it.
3. **Publish rule**: chosen wording publishes instantly; any own wording sends the site to the A19 review queue, with the
   wording shown to staff. Approving remembers that exact wording for the member's site. The claim checker still blocks
   risky wording first.
4. **A19**: staff add, edit and switch off messages (claim checker, reason, audit log).
5. Websites already live keep their current wording (published under the earlier rules).

## Status

- [x] Library, publish rule, builder, A19 library and review display, Spanish
- [x] Tests (`tests/Feature/Sprint29/ApprovedWebsiteMessagesTest.php`, 4 tests)

## End-of-sprint review

- The starting wording is MCS's draft: CNG should read the library on A19 and adjust it before launch.
