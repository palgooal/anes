# ANIS-RTC — Pending Association and Legal Approvals Register (Revision 0.2.1)

| Field | Value |
|---|---|
| Status | Revision 0.2.1. Not independently reviewed |
| Date | 2026-12-06 |
| Revises | 0.2.0 (`../v0.2.0/07-Pending-Association-and-Legal-Approvals-Register.md`, preserved unchanged) |
| Purpose | Lists every RTC item that still needs a decision, who must take it, and what it blocks (RTC-F28). |
| Note | Owner study decisions (RTC Decision Matrix) and the owner's adoption of the requirements wording (Owner Requirements Baseline v1.0, 2026-12-06) **do not replace any approval below.** No association or legal question has been answered. |

**Authorities:** ASSOC = association; LEGAL = legal or privacy review (advisory to ASSOC and OWN); OWN = project owner.

**Effect on the studies:** pending external approvals gate implementation, the pilot, spending, recording and provider selection. They do **not** block the RTC-02 privacy study or the RTC-03 architecture, technology and cost study, which inform these approvals.

## 1. Association approvals (AQ-RTC) — all pending (AQ-RTC-13 added 2026-12-07)
| ID | Item | Related decision / requirements | Authority | Blocks | Status |
|---|---|---|---|---|---|
| AQ-RTC-01 | Approve ANIS-CR-004 as a scope expansion; the documented scope excludes an internal meeting system (Overview 12.1) | CR-004; all RTC requirements | ASSOC | Any RTC implementation or pilot | Pending |
| AQ-RTC-02 | Confirm the pilot model: links default, RTC for selected bookings, later default after acceptance | RTC-DEC-01; RTC-FR-21 | ASSOC | Pilot | Pending |
| AQ-RTC-03 | Confirm audio and video, with beneficiary choice per booking (DEV-PND-04) | RTC-DEC-02; RTC-FR-18 | ASSOC | Video phase | Pending |
| AQ-RTC-04 | Confirm the join timing: preflight −10 min, no grace, no rejoin. **Added 2026-12-06:** confirm the owner-approved controlled session extension (provider only, final five minutes, 5/10/15 minutes, once; decision matrix §3; requirements RTC-EXT-01 to 14 since revision 0.2.2) | RTC-DEC-07; RTC-BR-01 to 03; RTC-EXT-01 to 14 | ASSOC (confirmation) | R1 join policy | Pending |
| AQ-RTC-05 | **Gender matching:** do any provider–beneficiary gender rules apply to remote (especially video) sessions? MVP collects beneficiary gender only (BR-VAL-07) and has no matching rule; the SRS rule (pp. 13, 18, visually verified) is historical and is not activated without association approval | RTC-DEC-02; RTC-BR-08; RTC-F17 | ASSOC | Video phase; assignment rules (outside RTC) | Pending |
| AQ-RTC-06 | Fallback policy: manual admin switch, no URLs via WhatsApp, reschedule with consent (SCOPE-PND-08) | RTC-DEC-08; RTC-FR-13 | ASSOC | R1 fallback runbook | Pending |
| AQ-RTC-07 | Administrator access policy, including future exceptional support access (SCOPE-PND-14) | RTC-DEC-13; RTC-ADM-01..14 | ASSOC | Any future support access | Pending |
| AQ-RTC-08 | Companions, interpreters, guardians, observers policy (SCOPE-PND-12, SCOPE-PND-16); physical-presence notice and policy (RTC-CMP-10) | RTC-DEC-14; RTC-CMP-01..14 | ASSOC | Any participant beyond 2; R1 physical-presence policy | Pending |
| AQ-RTC-09 | Confirm connection status is advisory only, with no automatic outcome; confirm the operational policy of the administrator connection summary (RTC-OUT-10, in R1 by owner decision B) | RTC-DEC-15; RTC-OUT-01..12 | ASSOC (confirmation) | — (owner approved; confirmation pending) | Pending |
| AQ-RTC-10 | Budget and operations owner; no spending until approved | RTC-DEC-16; RTC-OPS-01..14 | ASSOC (budget) | Provider subscription, servers, PoC spending | Pending |
| AQ-RTC-11 | Recording policy, if recording is ever wanted: request, consent, access, beneficiary access (SCOPE-PND-17) | RTC-DEC-03 to 05 | ASSOC + LEGAL | Any recording (future) | Pending |
| AQ-RTC-12 | Retention duration and deletion (SCOPE-PND-18); 30 days is a study scenario only | RTC-DEC-06; RTC-PRV-06 | ASSOC + LEGAL | Any recording (future) | Pending |
| AQ-RTC-13 | **Added 2026-12-07.** Written confirmation of the data-storage requirement communicated to the owner (beneficiary data, the ANIS database, booking and beneficiary-related records, backups and audit records stay in Saudi Arabia), and its scope: do pseudonymous session records held by a managed RTC provider (identifier, IP-derived location, device, join and leave times) count as beneficiary-related records? | RTC-DEC-09 (revised 2026-12-07, decision matrix §4); RTC-PRV-02 | ASSOC | Any managed RTC provider (Option B) (not blocking while LiveKit OSS self-hosted is the development direction, 2026-12-07) | Pending |

## 2. Legal and privacy review (LQ-RTC) — all pending (LQ-RTC-07 added 2026-12-07)
| ID | Question | Related | Authority | Blocks | Status |
|---|---|---|---|---|---|
| LQ-RTC-01 | Data residency for media, TURN, recordings, logs, metadata and keys; a regional server alone does not guarantee residency. **Note 2026-12-07:** the owner confirmed storage in Saudi Arabia for beneficiary data and the ANIS database (RTC-DEC-09 revision, decision matrix §4). This question stays pending for everything else; see LQ-RTC-07 | RTC-DEC-09 (partly decided, partly deferred); RTC-PRV-02 | LEGAL → ASSOC | Provider and deployment selection (RTC-03) | Pending |
| LQ-RTC-02 | Legal basis and consent model for future recording, including earlier segments after withdrawal | RTC-DEC-04; RTC-PRV-04 | LEGAL | Any recording (future) | Pending |
| LQ-RTC-03 | Retention, backup expiry, restoration behaviour | RTC-DEC-06; RTC-F26 | LEGAL | Any recording (future) | Pending |
| LQ-RTC-04 | Privacy notice update before any pilot (including the physical-presence notice, RTC-CMP-10) | RTC-PRV-08; RTC-CMP-10 | LEGAL / ASSOC | Pilot | Pending |
| LQ-RTC-05 | Status of pseudonymous identifiers and connection metadata as personal data | RTC-PRV-01; RTC-PRV-07; RTC-F16 | LEGAL | R1 data design | Pending |
| LQ-RTC-06 | E2EE position and metadata exposure | RTC-DEC-12 (E2EE deferred); RTC-ENC-04, ENC-05, ENC-10 to 12 | LEGAL + OWN | E2EE adoption | Pending |
| LQ-RTC-07 | **Added 2026-12-07.** Cross-border processing by a managed RTC provider: live audio and video, signalling and TURN, technical session metadata, IP addresses and pseudonymous identifiers, provider telemetry and logs (stored in the US or EU for up to 60 days per the provider's DPA), subprocessors and support access; adequacy of a DPA with no Saudi-specific transfer terms; provider acting as controller for telemetry | RTC-DEC-09 §4.3 (RES-P1 to P6); RTC-DEC-11; [ANIS-RTC-002 Addendum A](../../../03-technology/ANIS-RTC-002-ADDENDUM-A-LiveKit-Cloud-Reassessment.md) | LEGAL → ASSOC | Any managed RTC provider (Option B) (not blocking while LiveKit OSS self-hosted is the development direction, 2026-12-07) | Pending |

## 3. Owner open questions (OQ-RTC)
| ID | Question | Related | Authority | When | Status |
|---|---|---|---|---|---|
| OQ-RTC-01 | Approve a time-to-verified-removal target (no 30 s SLA) | RTC-NFR-05; RTC-F08 | OWN | After RTC-04 measurements | Open |
| OQ-RTC-02 | Approve communication-quality targets (proposed in RTC-NFR-11) | RTC-NFR-11; RTC-F22 | OWN | After RTC-04 measurements | Open |
| OQ-RTC-03 | Deployment model and provider (managed, self-hosted, hybrid). **Note 2026-12-07:** LiveKit Cloud reassessed on documentation only ([Addendum A](../../../03-technology/ANIS-RTC-002-ADDENDUM-A-LiveKit-Cloud-Reassessment.md)); no selection; depends on AQ-RTC-13, LQ-RTC-07 and an owner-authorized experiment **Decision 2026-12-07:** the owner selected LiveKit OSS (self-hosted) as the primary technology for continued development (decision matrix §6). Cloud evaluation suspended. Production deployment selection remains open | RTC-DEC-11 (partially deferred) | OWN | After RTC-03 | Open (development direction decided 2026-12-07; production selection open) |
| OQ-RTC-04 | Legitimate device-switching and reconnection policy (proposal: newest connection replaces the oldest). Unauthorized duplicate participation is already prohibited (RTC-CMP-14) | RTC-FR-20; RTC-CMP-14; RTC-F19 | OWN | Technical study (RTC-03), before R1 design | Open |
| OQ-RTC-05 | Criteria for selecting pilot bookings, and who enables them | RTC-FR-21 | OWN (ASSOC confirmation) | Before pilot | Open |
| OQ-RTC-06 | Wording of RTC-DEV, ENC, ADM, CMP, OUT, OPS (evidence gaps EG-01 to EG-06) | Groups adopted by DEC-10, 12 to 16 | OWN | — | **Resolved 2026-12-06** by owner adoption of new v0.2.1 wording (Decision A; [Owner Requirements Baseline v1.0](../../ANIS-RTC-Owner-Requirements-Baseline-v1.0.md)). Not resolved by recovered historical wording |
| OQ-RTC-07 | Session extension (deferred by DEC-07) | RTC-DEC-07 | OWN (ASSOC) | Later release | Deferred |
| OQ-RTC-08 | Include the administrator connection summary RTC-OUT-10 in the first release (consolidated review decision B) | RTC-DEC-15; RTC-OUT-10 | OWN | — | **Approved 2026-12-06** (Decision B): R1, metadata only. Association confirmation of the operational policy stays pending (AQ-RTC-09) |

OQ-RTC-08 is recorded here for traceability. It was raised in the consolidated review of 2026-12-06 and answered in the same day's owner instruction.

## 4. Verification outstanding (not an approval)
| ID | Item | Status |
|---|---|---|
| RTC-F05 | Visual verification of the original SRS pages 11–18 | **Visual verification completed — Owner accepted** (2026-12-06). Closes the verification limitation only; AQ-RTC-05 stays pending |
| Independent review | Review of revision 0.2.1 | Pending (not a blocker for RTC-02 and RTC-03) |
| LNK acceptance | LNK UAT-01 to 10, referenced by RTC-AC-07 | Open: UAT-05 blocked; UAT-08 to 10 partial; UAT-06 and 07 pending owner acceptance (LNK-FV-02 stopped by owner decision, 2026-12-05). Not resumed by this revision |

## 5. Summary
| Category | Count | Answered or resolved |
|---|---:|---:|
| Association approvals (AQ-RTC) | 13 | 0 |
| Legal / privacy (LQ-RTC) | 7 | 0 |
| Owner open questions (OQ-RTC) | 8 | 2 (OQ-RTC-06 resolved, OQ-RTC-08 approved); OQ-RTC-07 deferred; 5 open, assigned to their study stages |

Owner adoption of documentation is **not** association approval, legal approval, financial authorization or implementation acceptance.
