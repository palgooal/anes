# ANIS-RTC — RTC-01 Revision Change Log (0.2.0 → 0.2.1)

| Field | Value |
|---|---|
| From | Revision 0.2.0, committed in the development checkpoint `8d5bc7feb69ca88b27e8dac89b6797419bfcbbaf`. Its review documents stay unchanged in `../v0.2.0/` |
| To | Revision 0.2.1 (this folder and the updated documents listed in §1) |
| Date | 2026-12-06 |
| Trigger | Owner instruction «ANIS — RTC-01 v0.2.1 Final Documentation Revision» (received 2026-12-06), following the consolidated review of the same day |
| Authorization | Documentation revision only. **No RTC implementation, procurement, SDK installation, deployment or production change** |

## 1. Documents
| Document | 0.2.0 | 0.2.1 | How |
|---|---|---|---|
| `data/reqdata.py` | 0.2.0 source | Revised: wording status and 0.2.1 change fields; corrected group wording; 4 new IDs; AC revisions; external-approval maps; decision statuses | Edited (authoritative source) |
| `data/gen.py` | 0.2.0 | Revised: new columns (verification, decision status, wording status, external approvals, 0.2.1); generates the Owner Requirements Baseline; extra consistency checks | Edited |
| `data/gen06.py` | 0.2.0 | Revised: RTC-F05 disposition; EG dependencies removed; F19 text; header | Edited |
| `ANIS-RTC-001.md` | 0.2.0 | 0.2.1 | Regenerated (`gen.py`) |
| `ANIS-RTC-004-TRACEABILITY.md` | 0.2.0 | 0.2.1 | Regenerated (`gen.py`) |
| `ANIS-RTC-Owner-Requirements-Baseline-v1.0.md` | — (missing source, MIG-F02) | **New**, 1.0 | Generated (`gen.py`) from the same source; not a second maintained copy |
| `reviews/v0.2.1/06-…` | `reviews/v0.2.0/06-…` | 0.2.1 | Regenerated (`gen06.py`); 0.2.0 kept |
| `reviews/v0.2.1/07-…`, `08-…`, `09-…` | `reviews/v0.2.0/` | 0.2.1 | Written by hand; 0.2.0 kept |
| `RTC-DECISION-MATRIX.md` | 0.2.0 | 0.2.1 | Edited: requirement columns, preserved direction, owner documentation decisions A and B. **Decision statuses unchanged** |
| `ANIS-CR-004-DRAFT.md` | 0.2.0 | 0.2.1 | Edited: owner-baselined MVP scope vs association approval; Zoom as history; current/future table; dependencies; LNK status; approval table |
| `data/README.md`, `docs/rtc/README.md` | — | Updated | Checksums, regeneration record, inventory, checkpoint and finding statuses |
| Central registers | — | Updated | DOCUMENT-REGISTER (DR-19 to 23, new DR-25), CHANGE-REQUESTS (CR-004 pointer), DECISION-LOG (§10.16 note) |
| `archive/v0.1/`, `reviews/v0.2.0/`, `00-assessment/` | — | **Unchanged** | — |

## 2. Requirement counts
| Group | 0.2.0 active | Revised | Reclassified (incl. revised) | New | 0.2.1 active |
|---|---:|---:|---:|---:|---:|
| FR | 19 | 0 | 0 | 0 | 19 |
| NFR | 9 | 0 | 0 | 0 | 9 |
| BR | 10 | 0 | 0 | 0 | 10 |
| SEC | 12 | 0 | 0 | 0 | 12 |
| PRV | 7 | 1 (PRV-05) | 0 | 0 | 7 |
| DEV | 12 | 6 | 0 | 0 | 12 |
| ENC | 12 | 5 | 1 (ENC-05) | 0 | 12 |
| ADM | 14 | 3 | 0 | 0 | 14 |
| CMP | 12 | 1 | 2 (CMP-05, CMP-10) | 2 | 14 |
| OUT | 12 | 4 | 1 (OUT-05) | 0 | 12 |
| OPS | 12 | 5 | 0 | 2 | 14 |
| **Requirements** | **131** | **25** | **4** | **4** | **135** |
| Acceptance criteria | 20 | 8 | 0 | 0 | 20 |
| Retired IDs | 11 | — | — | — | 11 (none reused) |

"Revised" counts wording changes without reclassification (column "0.2.1" = R in ANIS-RTC-001); "Reclassified" counts rows marked RC (revised and reclassified). No row was removed.

**By release (active):**

| Release | 0.2.0 | 0.2.1 |
|---|---:|---:|
| R1 | 86 | 88 |
| R1A | 1 | 1 |
| R1V | 1 | 1 |
| R1 with future events | 1 | 2 (SEC-11, ADM-11) |
| COND (conditional on a pending decision) | — | 1 (ENC-05) |
| FUT | 20 | 18 |
| STUDY | 16 | 18 |
| GOV | 6 | 6 |

**Wording status:** 78 rows "Owner-adopted wording — v0.2.1 (2026-12-06)" (the 74 former candidate rows and 4 new rows); 57 rows draft (FR, NFR, BR, SEC, PRV), pending owner acceptance. Candidate-wording rows remaining: 0.

## 3. Added, revised and reclassified requirements
**New (stable IDs; no retired ID reused):**
- RTC-CMP-13: no sharing of RTC access tokens or authentication credentials.
- RTC-CMP-14: unauthorized duplicate or simultaneous participation from multiple devices or tabs prevented; the legitimate device-switching policy is decided in the technical study (OQ-RTC-04).
- RTC-OPS-13: SLA evaluation (availability, support, incident response); no SLA value adopted.
- RTC-OPS-14: business continuity and disaster recovery planning, including the manual fallback.

**Reclassified (and revised):**
- RTC-ENC-05: R1 → **COND** (conditional on E2EE adoption; mandatory within the condition; runtime tests via AC-08) — C-02.
- RTC-CMP-05: FUT/COND → **STUDY/M** (extensibility is a current design obligation; nothing implemented in R1).
- RTC-CMP-10: FUT/COND → **R1/M** (physical-presence privacy addressed from R1 by notice and policy).
- RTC-OUT-05: STUDY/S → **R1/M** (shared connection duration is an R1 function; method and accuracy studied).

**Revised wording:**
- DEV-01, 02 (named target browser matrix), DEV-03, DEV-08 to 10 (network, lock, background, reconnection; Arabic messages; no promise beyond OS limits).
- ENC-02 (provider capability verification; no E2EE claim from DTLS-SRTP/HTTPS), ENC-03 (UI verification), ENC-04 (audio and video), ENC-06 (provider key responsibilities; no implementation selected), ENC-12 (pre-launch security review).
- ADM-11 (audit scope), ADM-12 (role-independent; no Super Admin assumed), ADM-13 (no remote mic/camera control).
- CMP-03 ("where supported" removed; RTC-03 selection criterion, RTC-04 verification).
- OUT-03 and OUT-08 (M-01: no outcome-dependent workflows or messages from RTC events), OUT-10 (decision B; metadata list; status POR → owner-approved decision status), OUT-12 (event times; no corruption by duplicates or reordering).
- OPS-01 (X-01 wording), OPS-04 (human and scaling costs), OPS-05, OPS-06 (monitoring, limits, budget-overrun alerts), OPS-10 (assumptions, not forecasts).
- PRV-05 (role-independent wording, consistent with ADM-12; draft wording, not adopted).

## 4. Acceptance criteria updated in place
AC-01 (booked service duration: 30, 45, 60 minutes), AC-02 and AC-13 (exactly two; provider-side enforcement; duplicates; token and credential reuse), AC-06 (interruption, switching, backgrounding, lock; recovery not guaranteed), AC-08 (actual transport encryption; UI claims; metadata review; future E2EE runtime tests), AC-18 (state separation, shared duration, completeness, summaries, event ordering, no automatic outcome or messages), AC-19 (monitoring, incidents, outbox and reconciliation, outages, unverified termination, fallback; expiry is not disconnection), AC-20 (authorization, no media access, no joining or silent monitoring, no remote device control, audit). None renumbered; no SLA value introduced.

## 5. Consolidated-review items
| Item | Resolution |
|---|---|
| C-01 | Every requirement shows decision status, wording status, release, priority, acceptance and verification method, and external approvals (ANIS-RTC-001 legend and columns) |
| C-02 | ENC-05 → COND, mandatory within the condition |
| C-03 / M-01 | OUT-03 and OUT-08 extended (no new redundant ID); AC-18 extended |
| C-04 | OUT-10 in R1 by owner decision B; no POR row remains in an adopted R1/M row |
| C-05 | AC-01 uses the booked service duration (30/45/60) |
| X-01 | OPS-01 uses the owner's wording; MVP launch alone does not authorize spending |
| EG-01 to EG-06 | Resolved by owner adoption of new wording (2026-12-06), not by recovered evidence |
| RTC-F05 | Visual verification completed — Owner accepted |

## 6. Preserved
- The 16 decisions and their statuses; the approved product and architecture direction (Decision Matrix 0.2.1).
- The cross-cutting engineering requirements (outbox and after-commit calls, idempotent retries and reconciliation, independent join policy, booking- and participant-scoped authorization, server time, 10-minute local preflight without media, 5- and 1-minute warnings, no grace, verified disconnection, manual fallback with no automatic return, Demo/Live isolation, room generations, event ordering and deduplication, rate limiting, sensitive-data protection, copied-URL limitation): unchanged rows in ANIS-RTC-001.
- Historical archives: `archive/v0.1/` and `reviews/v0.2.0/` byte-identical (see 09).
