# ANIS-RTC — RTC-01 Revision Change Log (0.1 → 0.2.0)

| Field | Value |
|---|---|
| From | Revision 0.1: `ANIS-RTC-01-Review-Pack.zip`, 20,733 bytes, SHA-256 `C6FD0DE828E521912F00731FFD7B5B674B46265CB5A3114F20396AFED0587A03`. **Preserved unchanged.** |
| To | Revision 0.2.0: folder `RTC-01-Revision-02`, archive `ANIS-RTC-01-Review-Pack-v0.2.0.zip` |
| Date | 2026-12-05 |
| Trigger | «ANIS — RTC-01 Consolidated Revision & Owner Decisions» |
| Status | Revised Draft — Pending Independent Review & Owner Acceptance |

## 1. Package contents
| # | File | 0.1 | 0.2.0 |
|---|---|---|---|
| 01 | RTC-00 Corrections Report | 0.1 | Revised: F01–F07 reconciled with the owner decisions; 30 s withdrawn; work-package mapping (F29); conceptual architecture |
| 02 | ANIS-RTC-001 Requirements Draft | 0.1 | Revised: decisions applied; 6 new groups; release, priority, status and owner per row; ID mapping |
| 03 | ANIS-CR-004 Draft | 0.1 | Revised: proposed scope expansion; current vs future split; usage assumptions; dependencies |
| 04 | RTC Decision Matrix | 0.1 (recommendations only) | Revised: owner options and statuses recorded; 0.1 recommendations kept as history |
| 05 | Requirements Traceability Matrix | — | **New** |
| 06 | Engineering Findings Disposition Register | — | **New** (F01–F32) |
| 07 | Pending Association and Legal Approvals Register | — | **New** |
| 08 | Revision Change Log | — | **New** (this file) |
| 09 | Revision Validation Report | — | **New** |

## 2. Requirement counts
| Group | 0.1 | Superseded | Unchanged | Revised | New | 0.2.0 active |
|---|---:|---:|---:|---:|---:|---:|
| FR | 17 | 2 | 2 | 13 | 4 | 19 |
| NFR | 10 | 4 | 0 | 6 | 3 | 9 |
| BR | 9 | 1 | 2 | 6 | 2 | 10 |
| SEC | 12 | 3 | 4 | 5 | 3 | 12 |
| PRV | 8 | 1 | 2 | 5 | 0 | 7 |
| DEV | — | — | — | — | 12 | 12 |
| ENC | — | — | — | — | 12 | 12 |
| ADM | — | — | — | — | 14 | 14 |
| CMP | — | — | — | — | 12 | 12 |
| OUT | — | — | — | — | 12 | 12 |
| OPS | — | — | — | — | 12 | 12 |
| **Requirements** | **56** | **11** | **10** | **35** | **86** | **131** |
| Acceptance criteria (AC) | 11 | 0 | 1 | 10 | 9 | 20 |
| **Total incl. AC** | **67** | | | | | **151** |

- **Unchanged (10):** RTC-FR-04, FR-11, BR-04, BR-05, SEC-01, SEC-03, SEC-04, SEC-06, PRV-07, PRV-08.
- **New outside the groups (12):** RTC-FR-18 to FR-21, NFR-11 to NFR-13, BR-10, BR-11, SEC-13 to SEC-15.
- **Candidate wording:** 74 items in the six new groups. Their approved wording is unavailable (evidence gaps EG-01 to EG-06).
- **By release (131 active):**

| Release | Items |
|---|---:|
| First release (R1) | 86 |
| R1, audio phase (R1A) | 1 |
| R1, video phase (R1V) | 1 |
| R1 with future events | 1 |
| Future (FUT) | 20 |
| Study (STUDY) | 16 |
| Governance (GOV) | 6 |

## 3. Identifier mapping (old → new)
No identifier was renumbered or reused. The eleven superseded IDs are retired.

| 0.1 ID | Replaced by | Reason |
|---|---|---|
| RTC-FR-03 | RTC-CMP-01 to 03 | Participant limit now governed by RTC-DEC-14 |
| RTC-FR-14 | RTC-OUT-09, OUT-10 | Connection summary governed by RTC-DEC-15 |
| RTC-NFR-01 | RTC-DEV-01 to 03 | Browser and platform baseline (RTC-DEC-10) |
| RTC-NFR-02 | RTC-DEV-02, DEV-08 to 10 | Mobile, in-app browser, network switching |
| RTC-NFR-03 | RTC-DEV-11, DEV-12 | RTL and WCAG 2.2 AA |
| RTC-NFR-07 | RTC-OPS-08, OPS-09 | Monitoring and incident response (RTC-DEC-16) |
| RTC-BR-06 | RTC-OUT-02, OUT-03, OUT-08 | No automatic outcome |
| RTC-SEC-08 | RTC-ENC-01, ENC-02 | Transport encryption baseline (RTC-DEC-12) |
| RTC-SEC-09 | RTC-ENC-03 to 05, ENC-10 to 12 | E2EE position |
| RTC-SEC-10 | RTC-ENC-06 to 08 | Key management |
| RTC-PRV-03 | RTC-ADM-01 to 14 | Administrator access (RTC-DEC-13) |

## 4. Substantive changes
- **Recording:** recording was a candidate in 0.1. It is now **future only**, disabled by default. All recording requirements are marked FUT/COND (RTC-DEC-03 to 06).
- **Join policy:** 0.1 had an early window and a grace period. Now: local preflight only from −10 min; media from start to end; 5- and 1-minute warnings; termination at end; **no grace and no rejoin** (RTC-DEC-07).
- **Revocation:** the 0.1 30-second target is **withdrawn**. Time to verified removal will be measured (RTC-F08).
- **Default channel:** 0.1 recommended "C then B". The owner chose **CB**: links default during the pilot, RTC for selected bookings (RTC-DEC-01).
- **Fallback:** manual only, after verified termination; unverified termination keeps the fallback blocked and escalates (RTC-DEC-08).
- **Administrator joining:** disabled in the first release; an unauthorized participant is removed without joining (RTC-DEC-13).
- **Participants:** exactly 2 in the first release (RTC-DEC-14).
- **Encryption:** baseline approved; E2EE deferred (RTC-DEC-12).
- **Residency:** deferred. 0.1 "plan for KSA" is replaced by "no location approved" (RTC-DEC-09).
- **Quality:** proposed measurable targets added (RTC-NFR-11), unapproved.
- **Security:** mandatory rate limiting; webhook replay and ordering; Demo/Live isolation; room generation; server-side audio-only.
- **References:** RTC-02 and RTC-03 references corrected (RTC-F29).
- **Decision Matrix:** the 0.1 matrix had 16 "Open" rows with recommendations. 0.2.0 records the owner decisions and statuses.

## 5. Files not changed
- `<external drafts folder>\RTC-01\` (four 0.1 files) and `ANIS-RTC-01-Review-Pack.zip` are byte-identical to their recorded hashes (see the Validation Report).
- No repository file, official document or register was modified by this revision.
