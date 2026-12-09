# CI — how it runs and why

| Stage | When | What |
|---|---|---|
| Detect changes | every PR event | Decides whether backend and/or frontend jobs are needed |
| Quick checks | every PR event, drafts included | Pint, Larastan level 8 · TypeScript, ESLint, Prettier |
| Full tests | PR ready for review, and later pushes to it | Pest (parallel) · Vitest + production build |
| Security | PR ready for review | `composer audit`, `npm audit` (production, high), gitleaks secret scan |
| CI passed | always | Single required status for branch protection |

Minute-saving rules:
- No run on `main` after merge, because the PR already proved the exact code.
- Superseded runs are cancelled.
- Docs-only changes skip CI.
- Each job is capped at 12 minutes; a typical full run takes about 5–7 minutes.
