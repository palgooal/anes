# ANIS-RTC — Pending Association and Legal Approvals Register (Draft, Revision 0.2.0)

| Field | Value |
|---|---|
| Status | Revised Draft — Pending Independent Review & Owner Acceptance |
| Date | 2026-12-05 |
| Purpose | Lists every RTC item that still needs a decision, who must take it, and what it blocks (RTC-F28). |
| Note | Owner study decisions are recorded in the Decision Matrix (04). **They do not replace any approval below.** No item here has been answered. |

**Authorities:** ASSOC = association; LEGAL = legal or privacy review (advisory to ASSOC and OWN); OWN = project owner.

## 1. Association approvals (AQ-RTC)
| ID | Item | Related decision / requirements | Authority | Blocks | Status |
|---|---|---|---|---|---|
| AQ-RTC-01 | Approve ANIS-CR-004 as a scope expansion; the documented scope excludes an internal meeting system (Overview 12.1) | CR-004; all RTC requirements | ASSOC | Any RTC implementation or pilot | Pending |
| AQ-RTC-02 | Confirm the pilot model: links default, RTC for selected bookings, later default after acceptance | RTC-DEC-01; RTC-FR-21 | ASSOC | Pilot | Pending |
| AQ-RTC-03 | Confirm audio and video, with beneficiary choice per booking (DEV-PND-04) | RTC-DEC-02; RTC-FR-18 | ASSOC | Video phase | Pending |
| AQ-RTC-04 | Confirm the join timing: preflight −10 min, no grace, no rejoin | RTC-DEC-07; RTC-BR-01 to 03 | ASSOC (confirmation) | R1 join policy | Pending |
| AQ-RTC-05 | **Gender matching:** do any provider–beneficiary gender rules apply to remote (especially video) sessions? MVP collects beneficiary gender only (BR-VAL-07) and has no matching rule; the SRS rule (pp. 13, 18) is historical | RTC-DEC-02; RTC-BR-08; RTC-F17 | ASSOC | Video phase; assignment rules (outside RTC) | Pending |
| AQ-RTC-06 | Fallback policy: manual admin switch, no URLs via WhatsApp, reschedule with consent (SCOPE-PND-08) | RTC-DEC-08; RTC-FR-13 | ASSOC | R1 fallback runbook | Pending |
| AQ-RTC-07 | Administrator access policy, including future exceptional support access (SCOPE-PND-14) | RTC-DEC-13; RTC-ADM-01..14 | ASSOC | Any future support access | Pending |
| AQ-RTC-08 | Companions, interpreters, guardians, observers policy (SCOPE-PND-12, SCOPE-PND-16) | RTC-DEC-14; RTC-CMP-01..12 | ASSOC | Any participant beyond 2 | Pending |
| AQ-RTC-09 | Confirm connection status is advisory only, with no automatic outcome | RTC-DEC-15; RTC-OUT-01..12 | ASSOC (confirmation) | — (owner approved; confirmation pending) | Pending |
| AQ-RTC-10 | Budget and operations owner; no spending until approved | RTC-DEC-16; RTC-OPS-01..12 | ASSOC (budget) | Provider subscription, servers, PoC spending | Pending |
| AQ-RTC-11 | Recording policy, if recording is ever wanted: request, consent, access, beneficiary access (SCOPE-PND-17) | RTC-DEC-03 to 05 | ASSOC + LEGAL | Any recording (future) | Pending |
| AQ-RTC-12 | Retention duration and deletion (SCOPE-PND-18); 30 days is a study scenario only | RTC-DEC-06; RTC-PRV-06 | ASSOC + LEGAL | Any recording (future) | Pending |

## 2. Legal and privacy review (LQ-RTC)
| ID | Question | Related | Authority | Blocks | Status |
|---|---|---|---|---|---|
| LQ-RTC-01 | Data residency for media, TURN, recordings, logs, metadata and keys; a regional server alone does not guarantee residency | RTC-DEC-09 (deferred); RTC-PRV-02 | LEGAL → ASSOC | Provider and deployment selection (RTC-03) | Pending |
| LQ-RTC-02 | Legal basis and consent model for future recording, including earlier segments after withdrawal | RTC-DEC-04; RTC-PRV-04 | LEGAL | Any recording (future) | Pending |
| LQ-RTC-03 | Retention, backup expiry, restoration behaviour | RTC-DEC-06; RTC-F26 | LEGAL | Any recording (future) | Pending |
| LQ-RTC-04 | Privacy notice update before any pilot | RTC-PRV-08 | LEGAL / ASSOC | Pilot | Pending |
| LQ-RTC-05 | Status of pseudonymous identifiers and connection metadata as personal data | RTC-PRV-01; RTC-F16 | LEGAL | R1 data design | Pending |
| LQ-RTC-06 | E2EE position and metadata exposure | RTC-DEC-12 (E2EE deferred); RTC-ENC-04, ENC-12 | LEGAL + OWN | E2EE adoption | Pending |

## 3. Owner open questions (OQ-RTC)
| ID | Question | Related | Authority | When | Status |
|---|---|---|---|---|---|
| OQ-RTC-01 | Approve a time-to-verified-removal target (no 30 s SLA) | RTC-NFR-05; RTC-F08 | OWN | After RTC-04 measurements | Open |
| OQ-RTC-02 | Approve communication-quality targets (proposed in RTC-NFR-11) | RTC-NFR-11; RTC-F22 | OWN | After RTC-04 measurements | Open |
| OQ-RTC-03 | Deployment model and provider (managed, self-hosted, hybrid) | RTC-DEC-11 (partially deferred) | OWN | After RTC-03 | Open |
| OQ-RTC-04 | Multiple devices or tabs: adopt "newest connection replaces the oldest", or another policy | RTC-FR-20; RTC-F19 | OWN | Before R1 design | Open |
| OQ-RTC-05 | Criteria for selecting pilot bookings, and who enables them | RTC-FR-21 | OWN (ASSOC confirmation) | Before pilot | Open |
| OQ-RTC-06 | Verbatim wording of RTC-DEV, ENC, ADM, CMP, OUT, OPS (evidence gaps EG-01 to EG-06): confirm or replace the candidate wording | Groups adopted by DEC-10, 12 to 16 | OWN | Before owner acceptance of ANIS-RTC-001 | Open |
| OQ-RTC-07 | Session extension (deferred by DEC-07) | RTC-DEC-07 | OWN (ASSOC) | Later release | Deferred |

## 4. Verification outstanding (not an approval)
| ID | Item | Status |
|---|---|---|
| RTC-F05 | Visual verification of the original SRS pages 11–18 | **PARTIAL** |
| Independent review | Review of this revision 0.2.0 package | Pending |

## 5. Summary
| Category | Count | Answered |
|---|---:|---:|
| Association approvals (AQ-RTC) | 12 | 0 |
| Legal / privacy (LQ-RTC) | 6 | 0 |
| Owner open questions (OQ-RTC) | 7 | 0 |
