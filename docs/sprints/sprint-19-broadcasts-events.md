# Sprint 19: Leader broadcasts and events

Branch `sprint/19-broadcasts-events`. New member screens **D21 · Messages** and **D22 · Events**,
and staff screen **A22 · Communications**.

## 1. Start of sprint

### 1.1 Requirement
Let leaders keep their team informed and get them together, and let CNG reach every member, with
the same compliance care as the rest of the platform.

### 1.2 Market leaders and where they fall short
- **Exigo, ByDesign, Trinity** offer back-office announcements. Leaders mostly use WhatsApp,
  Facebook groups and Zoom outside the platform, with nobody checking what is said.
- **No compliance check:** leaders post income and lifestyle claims that the company is
  responsible for (FTC guidance on earnings claims).
- **Contact details exposed:** leaders export emails and phone numbers of their whole downline.
- **Spam:** no limits and no way for members to opt out of one leader.
- **Events are separate tools** (Eventbrite, Zoom) with no RSVPs, attendance or replays in the
  back office, and no time zone or language handling.

### 1.3 Recommendations (approved: "continue to wind up sprint 19")
1. Team broadcasts to personal enrollees or the team (5 levels), filtered to active or new
   members; delivered in the back office with an alert (email and phone notification through
   alert preferences); claim checker; flagged messages wait for staff; 2 a week; members can mute
   a leader; staff can remove a message.
2. Staff announcements to everyone or a group, scheduled, in English and Spanish.
3. Events: online or in person, capacity, RSVP, calendar (.ics) file, reminders a day and an hour
   before in the member's language, check-in code, replay link.
4. Staff create events; leaders host for their own team. A leader's first event, and any event with
   flagged wording, is reviewed by staff.
5. Leaders see RSVPs, attendance and how many read each message.
6. Spanish and phone layouts; no contact details shown to leaders.

## 2. What was built
- **`app/Domain/Comms`:**
  - `Audience`: personal enrollees, team (5 levels) or everyone (staff only); any, active or new
    (30 days). Cancelled and forfeited members are excluded.
  - `Broadcasts`: compose (weekly limit, cleaned text, claim checker, review, scheduling), deliver
    in chunks of 500 to members who have not muted the sender, approve, reject, remove, mute,
    mark read. All staff actions are audited.
  - `Events`: create, visibility (CNG events, uplines within 5 levels, own events), RSVP with
    capacity, check-in (15 minutes before to 1 hour after, code compared in constant time),
    replay, cancel, approve and reject (audited), reminders sent once each, `.ics` file.
  - `CommsSettings`: personal enrollees needed (1), messages a week (2), leaders may hold
    in-person events (yes). The first and third are TO BE CONFIRMED; all changes are audited.
- **Delivery:** job `DeliverBroadcast` on the queue; command `cng:comms-tick` every five minutes
  sends scheduled announcements and event reminders.
- **Alerts:** new types `broadcast` and `events`, so members choose back office, email or phone
  for each. Notifications: `BroadcastReceived`, `EventReminder`, `EventUpdate`.
- **Privacy:** the meeting link is encrypted at rest and shown (and put in the calendar file) only
  to people who signed up and the host. Hosts see first and last names only. Leaders never see
  email addresses or phone numbers.
- **Member screens:** Messages (inbox, mute, write with audience size, sent list with read counts)
  and Events (coming up, past with replays, events you host, host form, event page with RSVP,
  calendar, check-in and host panel).
- **Staff A22** (permission `comms.manage`, Compliance and Support roles): review queue with the
  flagged phrases, bilingual announcement composer with scheduling, message list with removal,
  CNG events, settings.
- **Claim checker:** now also catches past-tense income stories ("replaced my income",
  "quit my job", "dejé mi trabajo").

### 2.1 Tests
`tests/Feature/Sprint19/BroadcastsEventsTest.php`: 6 tests and 1 todo. They cover:
- audience, mutes, the weekly limit, read tracking, who may message;
- flagged messages held, rejected, removed (audited), and the staff permission;
- announcements now and scheduled, in each member's language;
- the leader event flow: first-event review, visibility, link hidden until RSVP, calendar file,
  reminders sent once, check-in code and window, host view without contact details, replay;
- capacity, cancellation notices, in-person setting, start time and https link;
- later leader events go live unless the wording is flagged.

## 3. To be confirmed (CNG)
- How many personal enrollees a member needs to message the team and host events (1 for now).
- Whether leaders may hold in-person events (allowed for now; a switch in A22).
- Which meeting tool CNG uses. Any https link works today; a Zoom or Teams connection can come later.

## 4. End-of-sprint review
- Changes during the sprint:
  - the claim checker missed "replaced my income", so it now catches past-tense income stories;
  - the host no longer sees "Sign me up" on their own event;
  - opening the inbox marks the message on screen as read;
  - the host's pending events show only under "Events you host", not "Coming up".
- Email and phone delivery uses the existing alert preferences, so no new provider was needed.
