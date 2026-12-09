# ADR-0004 — Genealogy stored as a closure table

**Status:** Accepted (implemented in Week 1)

## Decision
`members.sponsor_id` plus a `genealogy_closure (ancestor_id, descendant_id, depth)` table, indexed on (descendant_id, depth) and (ancestor_id, depth).

## Why
- Finding the 5 uplines (with compression) is one indexed query, well inside the 200 ms budget at 100,000+ members.
- Downline counts per level are equally cheap.
- Moves rewrite only the moved subtree's rows.

## Alternatives
- Recursive CTE on `sponsor_id`: simpler, but cost grows with depth and is harder to bound under load.
- Nested sets: expensive inserts in a fast-growing tree.
- Materialised path: workable, but harder for "upline at depth n" queries.
