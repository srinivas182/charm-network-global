# Sprint 20: Help assistant

Branch `sprint/20-help-assistant`. New member screen **D23 · Help center**, a **Help** button on every
member back-office page, and staff screen **A23 · Help center**.

## 1. Start of sprint

### 1.1 Requirement
Members get answers in their back office about their own account (for example "why is this
commission held?" or "when does my cycle reset?") without waiting for support.

### 1.2 Market leaders and where they fall short
- **Exigo, ByDesign and Trinity** rely on help-desk articles plus Zendesk or Intercom chat. Newer
  tools add general AI chatbots.
- **Generic answers:** they cannot see the member's own cycle, wallet or orders.
- **AI bots invent answers:** they make up comp-plan rules and sometimes make income claims.
- **No Spanish.**
- **Handover loses the conversation:** the member has to explain everything again.

### 1.3 Recommendations (approved: "Yes complete sprint 20")
1. Help panel on every back-office page. It answers from approved help articles plus the member's
   own records (cycle, Books orders, held commissions, payout checklist), read-only.
2. It answers only from approved content and the member's records; AI answers run through the claim
   checker; it never predicts earnings, and says so.
3. English and Spanish, with buttons to the right screen.
4. "Talk to a person" opens a support ticket (sent on to Zendesk) with the conversation attached.
5. Staff help-article editor and a report of questions the assistant could not answer.
6. AI provider settings in Integrations; with no provider, the assistant falls back to article search.

## 2. What was built
- **`app/Domain/Help`:**
  - `HelpIntents`: recognises, in English and Spanish, questions about earnings (always declined),
    money on hold and payouts, cycle, dormant status, auto-ship, latest order and clothing rank.
  - `MemberFacts`: read-only snapshot of the member's own account. No other member's data, no email
    or phone.
  - `HelpSearch`: scores published articles on keywords, title and text, in the member's language
    and English.
  - `HelpAssistant`: answers in order: earnings questions are declined with a link to the Income
    Disclosure Statement; account questions are answered from the member's records; other questions
    are worded by AI when CNG has turned it on, otherwise answered from the best article, otherwise
    with an honest "no answer". It also records feedback and hands conversations to support.
  - `AiClient`: Anthropic Messages API on CNG's own key. It is called only from the queued job
    `AnswerHelpWithAi`, and stops after the monthly question limit CNG sets.
    - Each call contains the approved articles and the member's account details, never the
      member's name, email or phone.
    - The model may answer only from that content.
    - Replies with income or health claims, and "NO_ANSWER" replies, are replaced by the article
      answer or the honest fallback.
  - `HelpEditor`: staff create and edit articles in English and Spanish. New articles start hidden;
    publishing and hiding need a reason; all changes are audited; risky wording is shown on save.
  - `HelpStarter`: 14 starter articles in English and Spanish, installed with the platform; never
    overwrites an edited article.
- **Integrations:** new optional provider "AI help assistant (Anthropic)", with an API key, model
  and monthly question limit, a step-by-step guide and a connection test. It also appears in the
  go-live check as optional.
- **Member screens:**
  - A Help button opens the assistant beside any page, with suggested questions, buttons to the
    right screen, helpful / not helpful, "Talk to a person", and an animation while an answer is
    being written.
  - The help center page lists topics, search, an article reader and the assistant.
- **Staff A23** (permission `help.manage`, Support and Compliance roles): question statistics for 30
  days, the article list and editor, and "Questions to improve" (no answer or marked not helpful,
  repeats grouped, no member names).
- **Privacy:** conversations are included in the member's data export. Members only ever see
  their own conversation. 30 questions an hour per member.

### 2.1 Tests
`tests/Feature/Sprint20/HelpAssistantTest.php`: 9 tests and 1 todo. They cover:
- account answers in English and Spanish;
- earnings questions declined (no figures);
- article answers, fallback, feedback, and the staff report without names;
- AI wording from approved content, AI replies with claims dropped, "NO_ANSWER", and account
  questions never sent to AI;
- the monthly AI limit;
- hand-off to a support ticket;
- privacy and the rate limit;
- the staff editor (audited, claim check, hidden until published);
- the help center in Spanish.

## 3. To be confirmed (CNG)
- The wording of the 14 starter articles (editable in A23).
- Whether to turn on AI wording, and the monthly question limit (default 5,000).
- CNG's privacy policy should mention that, when AI wording is on, help questions and account
  details (no contact details) are sent to Anthropic to word the answer.

## 4. End-of-sprint review
- Changes during the sprint:
  - English keywords were counted twice for English questions, which made weak matches look
    confident; fixed;
  - Spanish wording of the commission question ("¿Cuándo se pagarán…?") was not recognised; added;
  - a sentence claiming how much members typically earn was removed from the earnings answer,
    because the platform cannot back it up;
  - the "Open …" buttons now follow the member's current language;
  - repeated unanswered questions are grouped for staff.
