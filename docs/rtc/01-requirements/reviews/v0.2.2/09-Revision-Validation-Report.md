# ANIS-RTC — RTC-01 Revision 0.2.2 Validation Report

| Field | Value |
|---|---|
| Date | 2026-12-07 |
| Nature | Self-check by the drafting author. **Not an independent review, not owner acceptance of 0.2.2 and not implementation acceptance** |
| Method | Regeneration from `data/` in a temporary copy outside the repository; scripted comparison of the 0.2.2 source with the 0.2.1 source taken from `HEAD` |

## 1. Results (actual)
| # | Check | Result |
|---|---|---|
| 1 | No identifier removed | PASS: 0 removed of 146 |
| 2 | New identifiers unique and stable | PASS: RTC-EXT-01 to RTC-EXT-14 and RTC-AC-21; all identifiers unique; no retired identifier reused (11 retired, unchanged) |
| 3 | Only the intended rows changed | PASS: RTC-FR-09, FR-10, FR-19, NFR-13, BR-01, BR-03 (description, dependencies, added acceptance link). These six are exactly the rows flagged `R` in the 0.2.2 column. No other row differs in any field |
| 4 | Nothing weakened | PASS: 0 priorities changed; 0 acceptance links lost; no release changed |
| 5 | Acceptance criteria | PASS: RTC-AC-03 and RTC-AC-06 reworded; RTC-AC-21 added; 0 unreferenced; 0 unknown references |
| 6 | Decisions | PASS: only the RTC-DEC-07 status text changed, matching the Decision Matrix; 0 unknown decision or finding references |
| 7 | Cross-references resolve | PASS: 0 unresolved requirement or acceptance identifiers in descriptions, dependencies or sources |
| 8 | Totals reconcile | PASS: 149 active = 78 owner-adopted + 14 owner-approved extension rules + 57 draft (assertion in `gen.py`); by group FR 19, NFR 9, BR 10, SEC 12, PRV 7, EXT 14, DEV 12, ENC 12, ADM 14, CMP 14, OUT 12, OPS 14; by release R1 102, R1A 1, R1V 1, R1 (+FUT events) 2, COND 1, FUT 18, STUDY 18, GOV 6; by priority M 119, S 10, COND 20 |
| 9 | Generated documents match the source | PASS: ANIS-RTC-001, ANIS-RTC-004, Owner Requirements Baseline v1.1 and register 06 were written by the generators and copied unchanged |
| 10 | History preserved | PASS: `git diff` empty for the Owner Requirements Baseline v1.0, `reviews/v0.2.0/`, `reviews/v0.2.1/06`, `08`, `09` and `archive/v0.1/`. 0.2.1 of ANIS-RTC-001 and ANIS-RTC-004 is in commit `cc1508a` |
| 11 | R1 rows without an acceptance criterion | Unchanged from 0.2.1: RTC-BR-08, RTC-PRV-08, RTC-CMP-10 (verified by review only) |
| 12 | No application code, schema, environment or dependency change | PASS: only files under `docs/` changed. Nothing committed |

## 2. Limits of this validation
- Environment: Windows 11, Python 3.14, `python -I -B`. Network isolation was not enforced.
- RTC-EXT verification cells name tests of the isolated RTC-04 proof of concept. Those are experiment results with synthetic data. The traceability matrix keeps every row at «Not verified».
- RTC-EXT-07 (no conflict with a subsequent booking or availability) has no verification against the ANIS booking engine.
