# Sprint 17: Training academy

Branch `sprint/17-training-academy`. New member screen **D18 · Academy**, staff screen **A20 · Academy**,
and a public certificate check at `/certificates/{code}`.

## 1. Start of sprint

### 1.1 Requirement
Short courses that teach members the products, the comp plan, how to share honestly and the
compliance rules, inside the back office, in English and Spanish.

### 1.2 Market leaders and where they fall short
- **Course platforms (Thinkific, Teachable, TalentLMS, LearnDash):** strong lessons and quizzes,
  but a separate app and login. Members drop off, and nothing links training to what they do next.
- **MLM tools (Verb, training areas in Exigo and ByDesign):** video libraries with little tracking
  of completion; leaders cannot see who needs help.
- **Common weakness:** leader-made videos with income claims that nobody reviews.

### 1.3 Recommendations (approved: "yes, proceed with sprint 17 and complete it")
1. Built into the back office: short lessons (text, video, quiz), saved progress, phone-friendly.
2. Paths: "First 7 days" tied to the dashboard checklist; "Sharing honestly" compliance course,
   optionally required before a website can be published (TO BE CONFIRMED by William).
3. Staff course editor with drafts and publishing; wording checked like member websites.
4. Certificates when a course is complete (for Sprint 18 recognition).
5. Team learning view for leaders with a "nudge" through team notes; completion only.
6. Spanish for every lesson, with a clear note when a translation is missing.
7. Video: YouTube (privacy mode) or Vimeo links now; a paid host can be added later (TBC).

## 2. What was built

### 2.1 Members (D18)
- **Learning paths:** First 7 days, Sharing honestly, More to learn. Course cards show progress
  and completion.
- **Lessons:** simple formatted text (headings, bullet lists), optional video, time estimate,
  previous and next. Lessons without questions are marked done; lessons with questions need the
  pass mark (80% by default) and can be retried any number of times. Wrong answers are pointed
  out, but the right answers never leave the server, and the answer order is shuffled for each
  member.
- **Certificate:** an alert, a PDF certificate (landscape), and a public page anyone can use to
  check the code (shows only the name, course and date).
- **My team tab:** personal enrollees with lessons done and paths complete. "Nudge" sends the
  approved Academy note through team notes, with the existing limits and no-income-wording rules.
  Leaders never see scores or answers.
- **Dashboard checklist:** new step "Take the First 7 days course".
- **Spanish:** every starter course is in both languages. A missing translation shows English
  with a note.

### 2.2 Staff (A20)
- Course list with lessons, members started and completed, average quiz score, and whether
  Spanish is missing or wording is flagged.
- Course editor: titles and summaries in both languages, path, "required for websites";
  lessons added, edited, deleted and reordered; text preview in each language; video link;
  quizzes with 2–5 answers, one marked correct, up to 10 questions per lesson.
- The claim checker runs on all text. Publishing a course with flagged wording needs a reason
  that says it was checked, because a compliance course quotes examples of what not to say.
- Settings: pass mark; "members must finish the required courses before publishing their
  website" (off until CNG confirms). Every change is audited.
- Permission `academy.manage` (Compliance role).

### 2.3 Starter content (TO BE CONFIRMED by CNG)
- **Your first 7 days:** welcome; Books Package and auto-ship; how you earn; your website and link.
- **Sharing honestly** (required): no income promises; product claims; respecting people's choices.
- **Clothing and CP ranks:** how clothing is credited.

These are installed by `cng:install` and the seeder, and installing twice changes nothing.

### 2.4 Code
- `app/Domain/Academy`: `Course`, `Lesson`, `LessonContent` (cleaning, bilingual texts, safe video,
  valid quizzes), `Academy` (learner flow, gate, team view), `AcademyEditor`, `AcademySettings`,
  `AcademyStarter`.
- Tables: `courses`, `lessons`, `lesson_progress`, `course_completions`.
- Notification `CourseCompleted` (alert type `academy`); team note template `academy`.
- Pages: `academy.tsx`, `academy-course.tsx`, `academy-lesson.tsx`, `certificate.tsx`,
  `admin/academy.tsx`, `admin/academy-course.tsx`; component `lesson-body.tsx`.

### 2.5 Tests
`tests/Feature/Sprint17/AcademyTest.php`: 8 tests and 1 todo. They cover:
- the starter install;
- taking a course, with answers hidden, retries and the certificate check;
- Spanish lessons and the missing-translation note;
- the checklist step;
- the website requirement;
- the team view and nudges, including permissions;
- the staff editor, including flagged wording, bad input and drafts hidden from members;
- reordering lessons.

## 3. To be confirmed (CNG)
- Starter course wording.
- Whether "Sharing honestly" must be finished before a website is published (setting, off by default).
- Video hosting (YouTube or Vimeo links work today).
- Pass mark (80% by default).

## 4. End-of-sprint review
- Changes during the sprint:
  - quiz answers are shuffled per member, because the starter quizzes had the right answer first;
  - the certificate layout was rebalanced.
- Video completion is marked by the member (cross-site players cannot report how much was watched).
