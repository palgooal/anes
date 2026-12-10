# ANIS-RTC — Decision Matrix (Revision 0.2.1)

| Field | Value |
|---|---|
| Version | 0.2.1 (revises 0.2.0, committed in `8d5bc7f`; 0.1 archived in `archive/v0.1/`) |
| Status | Revision 0.2.1, with **RTC-DEC-07 revised on 2026-12-06 (controlled session extension, §3)**. **RTC-DEC-09 revised on 2026-12-07 (data residency: storage in Saudi Arabia owner-confirmed, cross-border processing still deferred, §4); RTC-DEC-11 study status added (§5) and then revised the same day by owner decision: LiveKit OSS self-hosted is the primary development direction (§6). The statuses of the other fourteen decisions are unchanged.** **RTC-DEC-01 revised on 2026-12-10 by owner decision D-07 (automatic provisioning, §9); its earlier wording is kept in the row and in §9.1.** Only the requirement columns and the v0.2.1 owner documentation decisions (§2) were added. Not independently reviewed |
| Date | 2026-12-06 |
| Basis | «ANIS — RTC-01 Consolidated Revision & Owner Decisions»; «ANIS — RTC-01 v0.2.1 Final Documentation Revision» |

**Reading this matrix**
- The "Owner decision" column records the owner's choice as stated in the consolidated revision.
- **Every owner decision is a study decision.** None authorizes implementation or spending.
- None replaces association or legal approval where one is marked pending.
- The 0.1 recommendation column is kept for history only. It was a recommendation, never a decision.

**Status values:** Provisionally approved; Owner approved; Security baseline approved / E2EE deferred; Partially deferred; Partly decided, partly deferred (RTC-DEC-09 since 2026-12-07; "Deferred" before that).
**Authorities:** OWN = project owner; ASSOC = association; LEGAL = legal or privacy review (advisory).

| ID | Question | Owner decision (option) | Key conditions recorded | 0.1 recommendation (history) | Status | Remaining authority | Requirements (active; superseded IDs in RTM §3) |
|---|---|---|---|---|---|---|---|
| RTC-DEC-01 | Replacement or alternative to links; default | **CB** | External links stay the default during the pilot. RTC is enabled for selected pilot bookings. RTC may become the default after acceptance; links remain a fallback. MVP and LNK unchanged. *Revised 2026-12-10 (D-07, §9): automatic provisioning for every eligible booking when RTC is enabled centrally and is the default; links remain the fallback.* | C then B | **Provisionally approved**; revision of 2026-12-10 owner approved (§9) | ASSOC (scope) | FR-21, BR-04 |
| RTC-DEC-02 | Audio, video, choice | **C** | Audio and video. The beneficiary selects the mode per booking; camera optional; audio-only always available. Audio-first sequence on one unified engine. Audio-only enforced server-side. | C | **Provisionally approved** | ASSOC | FR-01, FR-02, FR-06, FR-18, BR-08, SEC-14; AC-12 (camera optional; audio-first; one engine) |
| RTC-DEC-03 | Recording in the first release | **AB** | No recording in the first release. Optional later, disabled by default. Only extensibility now. | A | **Provisionally approved** | ASSOC + LEGAL | FR-15 |
| RTC-DEC-04 | Future recording consent | **AB** | Either participant may request. Independent, explicit, session-specific consent from both. Refusal does not block participation. Status visible. Withdrawal ends recording, with verification. Admins cannot override. Consent events audited. Earlier segments follow legal policy. | A or B | **Provisionally approved (future recording)** | ASSOC + LEGAL | FR-15, SEC-11, PRV-04; AC-11 |
| RTC-DEC-05 | Recording access | **B** | Provider: own sessions. Admin: specific permission and reason. Any Super Admin gets nothing automatically (no such role exists, CNF-DEV-05). Booking staff: none. Beneficiary: no direct access by default. No downloads; private storage; short-lived URLs. Reassessed on changes; audited. | B | **Provisionally approved** | ASSOC + LEGAL | FR-16, SEC-11, PRV-05 |
| RTC-DEC-06 | Retention | **A** | Short uniform retention. **Duration not approved**; 30 days is a study scenario only. Counted from completion; blocked on expiry. Automated deletion with retry and alerts. Backup expiry; no resurrection on restore. No individual extension. SCOPE-PND-18 stays open. | A | **Provisionally approved** | ASSOC + LEGAL | FR-16, PRV-06 |
| RTC-DEC-07 | Join timing and session extension | **B+ with controlled extension** (revised 2026-12-06, see §3) | Local preflight 10 minutes before start; no media before start. Remaining-time display; 5- and 1-minute warnings. Termination at the **effective end**; no automatic grace; no rejoin after the effective end. **Controlled extension in R1:** only the assigned provider, during the final five minutes, by 5, 10 or 15 minutes, once per session, 15 minutes at most, without beneficiary approval but with immediate notification, never into a later booking or outside provider availability, never after expiry, termination or closure, no automatic charge. The scheduled booking end is preserved; a separate effective end is authoritative. Closure or revocation ends actual access; verified disconnection. Server time. No automatic outcome. LNK unchanged. | B (with grace) | **Provisionally approved** (extension policy: owner-approved; association operational approval pending) | OWN (ASSOC confirmation) | FR-05, FR-08 to FR-12, FR-19, NFR-13, BR-01 to BR-03; AC-03; extension rules EXT-R01 to R14 (§3.2) |
| RTC-DEC-08 | Failure fallback | **B** | Manual admin fallback after failed reconnection. Revoke and verify disconnection before activation; safe handling of unverified termination. No automatic switch back. Booking preserved; audited. No URLs via WhatsApp. Reschedule with consent if both channels fail. One active mode. Copied URLs may not be revocable. | B | **Provisionally approved** | ASSOC (policy), OWN (runbook) | FR-11 to FR-13, NFR-08, BR-04, BR-07, BR-11, SEC-11; AC-07, AC-19 |
| RTC-DEC-09 | Data residency | **D, revised 2026-12-07 (see §4)** | *Recorded 2026-12-05:* No country, region or provider approved. Saudi-only is one scenario. A regional server alone does not guarantee residency. *Revised 2026-12-07:* storage of beneficiary data and of the ANIS database inside Saudi Arabia is an owner-confirmed requirement; cross-border processing stays undecided. | Legal first, plan for A | **Partly decided (storage, owner-confirmed); partly deferred (cross-border processing, legal)** | ASSOC (written confirmation) ; LEGAL → ASSOC | PRV-02 |
| RTC-DEC-10 | Browsers and devices | **A** | DEV-01..12 study baseline: latest two stable browser versions; Windows, macOS, Android, iOS, iPadOS; audio-only needs no camera permission; in-app browsers; network switching and screen lock; RTL; WCAG 2.2 AA. Compatibility matrix only after testing. No SDK approved. | A | **Owner approved** | — (study baseline) | DEV-01..12 (wording owner-adopted v0.2.1) |
| RTC-DEC-11 | Provider / deployment model | **D, revised 2026-12-07 (see §6)** | Model choice deferred to RTC-03. Provider adapter is a study principle only. No claim of cost-free replacement. *Study status 2026-12-07 (§5):* targeted reassessment of LiveKit Cloud against LiveKit OSS completed on documentation only; custom Signalling Gateway suspended; no model, provider or plan selected. *Owner decision 2026-12-07 (§6):* **LiveKit OSS, self-hosted, selected as the primary technology for continued development**; LiveKit Cloud evaluation suspended. A development direction, not production acceptance. | No recommendation | **Owner-approved development direction (LiveKit OSS, self-hosted); production selection still deferred** | OWN (production); ASSOC (budget) | NFR-04, NFR-10 |
| RTC-DEC-12 | Encryption / E2EE | **D** | Security baseline ENC-01..12 approved; E2EE deferred. | Decide after DEC-03 | **Security baseline approved; E2EE deferred** | OWN + LEGAL (E2EE) | ENC-01..12 (wording owner-adopted v0.2.1; ENC-05 conditional on E2EE adoption) |
| RTC-DEC-13 | Administrator access | **B+** | ADM-01..14. Admin joining disabled in the first release. | B | **Provisionally approved** | ASSOC | ADM-01..14 (wording owner-adopted v0.2.1), BR-09, SEC-11; AC-20 |
| RTC-DEC-14 | Companions / extra participants | **B** | CMP-01..12. Exactly 2 participants in the first release. | B | **Provisionally approved** | ASSOC | CMP-01..14 (wording owner-adopted v0.2.1; CMP-13, CMP-14 new); AC-02, AC-13 |
| RTC-DEC-15 | Connection status and outcome | **B** | OUT-01..12. | B | **Owner approved**; association confirmation pending | ASSOC (confirmation) | OUT-01..12 (wording owner-adopted v0.2.1; OUT-10 in R1 by owner decision B), SEC-07, PRV-07; AC-18 |
| RTC-DEC-16 | Budget and operations | **C** | OPS-01..12. No spending. TCO over 12 and 36 months. | C | **Owner approved**; association budget pending | ASSOC (budget) | OPS-01..14 (wording owner-adopted v0.2.1; OPS-13, OPS-14 new), NFR-06, NFR-12; AC-10, AC-19 |

All requirement IDs above carry the `RTC-` prefix. The "Key conditions recorded" column keeps the decision text as taken (for example "OPS-01..12"); the requirements column shows the current mapping. The authoritative mapping is in ANIS-RTC-004 §3.

**Approved direction preserved (study only, not implementation authorization):** external links stay the pilot default; RTC for selected bookings first; audio and video in scope, audio-first, one unified engine with audio and video modes; beneficiary selects the mode per booking; camera optional; audio-only enforced server-side; no recording in R1; exactly two remote participants in R1; no administrative joining or silent monitoring in R1; no automatic session outcome from RTC telemetry; Provider Adapter Pattern as a study direction; ANIS-DEV-DEC-010 frontend architecture (no Livewire, Volt, Flux, Alpine, Vue, React or additional SDK introduced). E2EE adoption, deployment model, provider, SDK, data residency and final retention duration remain undecided. No financial commitment before MVP launch and explicit financial authorization.

## 1. Status summary
| Status | Count | Decisions |
|---|---:|---|
| Owner approved | 3 | DEC-10; DEC-15 (association confirmation pending); DEC-16 (association budget pending) |
| Security baseline approved; E2EE deferred | 1 | DEC-12 |
| Provisionally approved | 10 | DEC-01 to 08, DEC-13, DEC-14 |
| Owner-approved development direction; production selection deferred | 1 | DEC-11 (revised 2026-12-07, §6; was Partially deferred) |
| Partly decided; partly deferred | 1 | DEC-09 (revised 2026-12-07, §4; was Deferred) |
| **Total** | **16** | |

**Not decided by any row:** a production provider contract, a server, a hosting location inside Saudi Arabia, a retention duration, a budget amount, and E2EE adoption. LiveKit OSS (self-hosted) is the owner-approved technology for continued development since 2026-12-07 (§6); that is not a production deployment decision. The storage location of beneficiary data and the ANIS database (Saudi Arabia) is recorded by the RTC-DEC-09 revision of 2026-12-07 (§4); the location of live media, signalling and provider telemetry processing is **not** decided.

## 2. Owner documentation decisions for RTC-01 v0.2.1 (2026-12-06)
Source: owner instruction «ANIS — RTC-01 v0.2.1 Final Documentation Revision», received 2026-12-06. These are **documentation decisions**. They do not create new RTC-DEC identifiers, do not change the statuses above, and are not association approval, legal approval, financial authorization or implementation acceptance.

| Ref | Decision | Effect |
|---|---|---|
| Decision A | Adopt the 74 candidate requirements of RTC-DEV, ENC, ADM, CMP, OUT and OPS, as corrected, as newly adopted v0.2.1 wording | Wording status "Owner-adopted wording — v0.2.1 (2026-12-06)" for 78 rows (74 + CMP-13, CMP-14, OPS-13, OPS-14); EG-01 to EG-06 resolved by adoption, not by recovered historical wording; [Owner Requirements Baseline v1.0](ANIS-RTC-Owner-Requirements-Baseline-v1.0.md) generated |
| Decision B | Include RTC-OUT-10 (administrator connection summary, metadata only) in the first release | RTC-OUT-10 R1/M under RTC-DEC-15; association confirmation of the operational policy pending (AQ-RTC-09) |
| Corrections | C-01 to C-05, X-01, M-01 and the engineering corrections of the instruction; acceptance of the RTC-F05 visual verification | Applied in ANIS-RTC-001 0.2.1 and register 06 (v0.2.1) |

## 3. RTC-DEC-07 revision of 2026-12-06: controlled session extension
Source: owner instruction «ANIS RTC PoC — Session Extension», received 2026-12-06. It moves session extension from "deferred" into the R1 scope as an owner-approved policy and asks for validation inside the isolated RTC-04 proof of concept.

### 3.1 Decision history (preserved)
| Revision | Date | Wording of the extension part | Status |
|---|---|---|---|
| 0.1 recommendation | 2026-12-05 | Option B (with grace) | Recommendation only, never a decision |
| 1 — Consolidated Revision & Owner Decisions | 2026-12-05, unchanged in v0.2.1 (2026-12-06) | «Termination at the scheduled end; no grace; no rejoin after end. **Extension deferred.**» | Provisionally approved |
| 2 — Session Extension | 2026-12-06 | Controlled extension in R1, rules EXT-R01 to R14 below. Everything else in revision 1 is unchanged | Provisionally approved; extension policy owner-approved |

The full revision 1 row, verbatim:

> RTC-DEC-07 | Join timing | **B+** | Local preflight 10 minutes before start; no media before start. Remaining-time display; 5- and 1-minute warnings. Termination at the scheduled end; no grace; no rejoin after end. Extension deferred. Closure or revocation ends actual access; verified disconnection. Server time. No automatic outcome. LNK unchanged. | B (with grace) | **Provisionally approved** | OWN (ASSOC confirmation) | FR-05, FR-08 to FR-12, FR-19, NFR-13, BR-01 to BR-03; AC-03

### 3.2 Owner-approved extension rules
These identifiers are rule labels inside this decision. Since ANIS-RTC-001 revision 0.2.2 (2026-12-07) each rule also has a stable requirement identifier, in the same order: EXT-R01 = RTC-EXT-01 … EXT-R14 = RTC-EXT-14, with acceptance criterion RTC-AC-21.

| Rule | Requirement | Text |
|---|---|---|
| EXT-R01 | RTC-EXT-01 | Only the assigned service provider may extend an active session |
| EXT-R02 | RTC-EXT-02 | Extension becomes available during the final five minutes |
| EXT-R03 | RTC-EXT-03 | Durations: 5, 10 or 15 minutes |
| EXT-R04 | RTC-EXT-04 | Maximum cumulative extension: 15 minutes |
| EXT-R05 | RTC-EXT-05 | One successful extension per session |
| EXT-R06 | RTC-EXT-06 | Beneficiary approval is not required; the beneficiary is notified immediately and may leave at any time |
| EXT-R07 | RTC-EXT-07 | No conflict with a subsequent booking or with applicable provider availability restrictions |
| EXT-R08 | RTC-EXT-08 | No automatic grace period |
| EXT-R09 | RTC-EXT-09 | No extension after session expiry, administrative termination or room closure |
| EXT-R10 | RTC-EXT-10 | No automatic additional charge |
| EXT-R11 | RTC-EXT-11 | Administrative termination remains available |
| EXT-R12 | RTC-EXT-12 | The original scheduled booking end is preserved; a separate **effective session end** is authoritative for tokens, reconnection, expiry checks, countdown and termination |
| EXT-R13 | RTC-EXT-13 | Eligibility is validated server-side on the server clock; the extension is applied atomically; duplicate or simultaneous requests cannot both succeed; room, generation and media connections are kept |
| EXT-R14 | RTC-EXT-14 | Accepted and rejected attempts are audited without media, credentials or tokens |
| EXT-R15 | RTC-EXT-15 | **Added by the owner on 2026-12-07:** no extension request is accepted in the final two seconds before the effective end, by server time, on the server and in the interface. A session is never ended early by this rule; a granted extension is unaffected; the margin does not replace concurrency handling (EXT-R08) |

### 3.3 What this revision is and is not
| Layer | State on 2026-12-06 |
|---|---|
| Owner-approved engineering and functional policy | **Approved** by the owner (rules EXT-R01 to R14) |
| Association operational approval | **Pending.** AQ-RTC-04 (join timing) now also covers the extension policy. Questions the association may wish to settle: whether extension is allowed at all for its services, provider guidance on when to extend, and any effect on reporting. No charge rule is created |
| PoC verification | Done in the isolated RTC-04 proof of concept with synthetic identities; see [RTC-04 Session Extension Addendum](../04-proof-of-concept/RTC-04-SESSION-EXTENSION-ADDENDUM.md). Conflict checks were verified against **synthetic fixtures only** |
| Production booking-engine integration | **Not started and not authorized.** Open design points: source of the "next booking" and availability facts (conflict service, buffers, breaks), locking with booking changes, the provider's authenticated identity, effect on booking duration fields, session results and notifications |

### 3.4 Effect on the adopted requirements wording
ANIS-RTC-001 0.2.1 and the Owner Requirements Baseline v1.0 are generated documents accepted as a study baseline on 2026-12-06. **Update 2026-12-07:** the amendments below are incorporated in ANIS-RTC-001 0.2.2, ANIS-RTC-004 0.2.2 and the Owner Requirements Baseline v1.1 (change log: `reviews/v0.2.2/08-Revision-Change-Log.md`). The table is kept as the record of what changed:

| Requirement | Baseline wording | Read as |
|---|---|---|
| RTC-FR-10, RTC-BR-03 | «…no rejoining after `ends_at`; extension deferred» | Termination and no-rejoin apply at the **effective end**; controlled extension per EXT-R01 to R14; no automatic grace |
| RTC-FR-09, RTC-BR-01 | Reconnection and media «until `ends_at`» | Until the **effective end** |
| RTC-FR-19 | Warnings 5 and 1 minute before `ends_at` | Before the **effective end**; after an extension the countdown and warnings follow the new end |
| RTC-NFR-13 | Server time authoritative | Also for the extension window and the effective end |
| RTC-FR-12, RTC-FR-11 | Verified disconnection; revocation | Unchanged; administrative termination overrides an extension |
| ANIS-CR-004 §11 | «Session extension» listed as out of scope | Superseded: controlled extension is in the proposed R1 scope |

The regeneration was done on 2026-12-07 on the owner's instruction («ANIS RTC-04 PoC — Security Remediation and Final Verification» §10). It introduced no new decision. The owner has not separately accepted the regenerated 0.2.2 documents.

## 4. RTC-DEC-09 revision of 2026-12-07: data residency
Source: owner instruction «ANIS RTC — LiveKit OSS vs Cloud: Targeted Architecture Reassessment», received 2026-12-07.

### 4.1 Decision history (preserved)
| Date | Record | Status |
|---|---|---|
| 2026-12-05 | Option **D**: no country, region or provider approved; Saudi-only is one scenario; a regional server alone does not guarantee residency | Deferred (legal) |
| 2026-12-07 | Owner clarification: the association requires beneficiary data storage and the ANIS database to remain within Saudi Arabia | Partly decided (storage); partly deferred (cross-border processing) |

### 4.2 Decided: storage inside Saudi Arabia (owner-confirmed requirement)
| Ref | Must be stored in Saudi Arabia |
|---|---|
| RES-S1 | Beneficiary personal information |
| RES-S2 | The ANIS production database |
| RES-S3 | Booking and beneficiary-related records |
| RES-S4 | Database backups and beneficiary-related audit records |

### 4.3 Not decided: subject to legal, privacy and association confirmation
| Ref | Item |
|---|---|
| RES-P1 | Cross-border processing of live audio and video |
| RES-P2 | RTC signalling and TURN traffic |
| RES-P3 | Technical session metadata |
| RES-P4 | IP addresses and pseudonymous participant identifiers |
| RES-P5 | Provider analytics, telemetry and diagnostic logs |
| RES-P6 | Provider subprocessors and support access |

### 4.4 What this revision is and is not
- It is an **owner confirmation based on the association's position as communicated to the owner.** No written association statement was reviewed.
- It is **not** formal association approval and **not** a legal opinion. LQ-RTC-01 stays pending for the items in §4.3; AQ-RTC-13 and LQ-RTC-07 were added to the approvals register.
- **The storage requirement is not permission for cross-border processing.**
- RES-S and RES-P are labels inside this decision. They are not requirement identifiers; ANIS-RTC-001 (generated, revision 0.2.2) was not changed and still cites RTC-DEC-09 as deferred under RTC-PRV-02. Synchronize at the next requirements revision.
- Open scope question: whether provider-held pseudonymous session records count as "beneficiary-related records" (RES-S3). See [Addendum A](../03-technology/ANIS-RTC-002-ADDENDUM-A-LiveKit-Cloud-Reassessment.md) §2.4.

## 5. RTC-DEC-11 study status (2026-12-07)
The decision and its status (**Partially deferred**) are unchanged. Study position recorded on 2026-12-07:

| Option | Position |
|---|---|
| A — LiveKit OSS on Saudi infrastructure | Baseline and fallback. Tested in RTC-04 |
| B — LiveKit Cloud, ANIS application and database in Saudi Arabia | Conditional candidate. Assessed from official documentation only; **not tested**. Depends on the scope of RES-S3, on legal review of RES-P1 to P6, and on an owner-authorized experiment |
| C — LiveKit OSS with a custom Signalling Gateway | **Suspended** by owner direction |

No provider, plan, hosting location or deployment model is selected. No account, subscription or server exists. Details: [ANIS-RTC-002 Addendum A](../03-technology/ANIS-RTC-002-ADDENDUM-A-LiveKit-Cloud-Reassessment.md).

## 6. RTC-DEC-11 revision of 2026-12-07: LiveKit OSS selected for continued development
Source: owner instruction «ANIS RTC — Resume LiveKit OSS Development», received 2026-12-07, after the reassessment recorded in §5.

### 6.1 Decision history (preserved)
| Date | Record | Status |
|---|---|---|
| 2026-12-05 | Option **D**: model choice deferred to RTC-03; provider adapter a study principle only | Partially deferred |
| 2026-12-07 (§5) | Study status: Option A baseline, Option B conditional candidate, Option C suspended | Partially deferred |
| 2026-12-07 (this section) | **Owner selects LiveKit OSS (self-hosted) as the primary technology for continuing ANIS RTC development.** LiveKit Cloud evaluation suspended | Owner-approved development direction; production selection deferred |

### 6.2 Effect
| Item | Position |
|---|---|
| LiveKit OSS, self-hosted | Primary development technology |
| LiveKit Cloud | Evaluation suspended. [Addendum A](../03-technology/ANIS-RTC-002-ADDENDUM-A-LiveKit-Cloud-Reassessment.md) is kept as a historical reference; tests CLOUD-01 to 16 are not executed; no account exists |
| Custom Signalling Gateway (§5, Option C) | No longer suspended as a topic, but to be considered **only if simpler solutions cannot meet the mandatory requirements** |
| Unified RTC Engine and Provider Adapter | Unchanged |
| RTC-DEC-09 storage requirement (§4) | Unchanged; self-hosting in Saudi Arabia meets it under every reading |
| Accepted functional requirements, including session extension | Not reopened |
| Next work | Targeted security remediation of L-1, L-2/L-3 and L-4: [remediation design v0.2](../04-proof-of-concept/RTC-04-SECURITY-REMEDIATION-DESIGN.md). **Owner, 2026-12-07:** design conditionally approved (corrections SEC-F01 to F08); Caddy approved as the only new dependency; no automatic media-server restart; 3-second verified-termination target approved for defined supported failure conditions; feasibility spike only. **Spike result: PASS** ([report](../04-proof-of-concept/RTC-04-ADMISSION-FEASIBILITY-SPIKE-REPORT.md)). Full implementation not authorized; pending owner review **Implementation verified in the PoC (2026-12-07):** [engineering acceptance report](../04-proof-of-concept/RTC-04-ENGINEERING-ACCEPTANCE-REPORT.md): 36 new tests = 30 PASS, 6 PARTIAL, 0 FAIL; regression 103 = 95 PASS, 6 PARTIAL, 2 FAIL (was 92/9/2; REPLAY-02 now FAIL on the direct port). Owner decisions pending: SEC-F13 (one media-server key pair), SEC-F09 (2 s extension rule, provisional), classification of findings, next step. No finding closed; not security acceptance; not production approval. **Owner decisions of 2026-12-07 (§7):** RTC-DEC-17 to 22 and the RTC-DEC-07 revision recorded. DLA-14 decided (option A, accepted limitation). Open with the owner: the proposed triage. Next: Linux operational verification, planning only (RTC-DEC-21). **Final scope and triage (§8, 2026-12-07):** RTC-DEC-23 to 25 and the final revision of RTC-DEC-22. Local work is complete; next is the Linux operational verification, which needs a separately approved host. |

### 6.3 What this revision is and is not
- It is an **approved development direction**.
- It is **not** final production acceptance, a hosting or server purchase, association or budget approval, or authorization to integrate RTC into the ANIS booking engine.
- AQ-RTC-13 and LQ-RTC-07 (added for the managed-provider option) stay on the register; they no longer block the development direction and are marked accordingly.

## 7. Owner decisions of 2026-12-07 after RTC-04

Source: «ANIS RTC-04 — Owner Decisions & MVP Scope Finalization», on the basis of the [RTC-04 engineering acceptance report](../04-proof-of-concept/RTC-04-ENGINEERING-ACCEPTANCE-REPORT.md) and the remediation design v0.3. Detail, test results and triage: that report, Part B.

| ID | Subject | Decision | Status |
|---|---|---|---|
| RTC-DEC-07 (revision of 2026-12-07) | Extension in the final seconds | EXT-R15 above (§3.2) | Owner approved; applied in the PoC; not verified in ANIS |
| RTC-DEC-17 | Media-server credentials | One LiveKit API key pair; separate deadline-signing key; restricted access; rotation and incident procedures; Linux storage verification later | Owner approved. Does not close L-4 |
| RTC-DEC-18 | Classification of security findings | L-1 Partially Remediated — External Verification Pending; L-2 Partially Remediated; L-3 Partially Remediated; L-4 Partially Remediated — Linux Verification Pending; REPLAY-02 / SPK-17 FAIL; SPK-15 PARTIAL. Criteria unchanged; no redesign | Owner approved. All findings open |
| RTC-DEC-19 | Media-server API unavailable | Option A+: no automatic restart; retry on restored access; alerts; no new credential for an ended session; end recorded only after verification; overrun recorded; clock monitoring; manual intervention; other sessions unaffected | Owner approved as a failure-handling strategy, not as unconditional acceptance of overrun |
| RTC-DEC-20 | Extension consistency (DLA-14) | Limited treatment only | **Decided, 2026-12-07: option A.** No simple fix exists; the behaviour is kept and recorded as an accepted limitation (R-13) with its alert. DLA-14 stays PARTIAL. Earlier status, kept: open, options A, B, C awaiting the owner |
| RTC-DEC-21 | Linux operational verification | Approved as the next step after the limited local work; nine areas; plan and server requirements only for now | Owner approved for planning. No purchase, deployment or external test without separate approval |
| RTC-DEC-22 | First-release scope freeze | In scope: LiveKit OSS self-hosted, audio and video, one-to-one, camera and microphone controls, secure admission, booking-based authorization, timer, automatic termination, extension, reconnection, basic monitoring, manual external-link fallback, booking-engine integration. Deferred: recording, screen sharing, third-party participants, advanced analytics and dashboards, high availability, multi-server load balancing, multiple providers, native mobile applications, advanced automation | Owner approved. Privacy, encryption and data-residency decisions unchanged |

What this section is not: closure of RTC-04, closure of any security finding, production approval, or authorization to start RTC-05 or RTC-06.

## 8. Final first-release scope and triage (owner, 2026-12-07)

Source: «ANIS RTC — Final MVP Scope & Owner Approval». Detail: [RTC-04 engineering acceptance report](../04-proof-of-concept/RTC-04-ENGINEERING-ACCEPTANCE-REPORT.md), Part C. §7 is kept as the earlier state.

| ID | Subject | Decision | Status |
|---|---|---|---|
| RTC-DEC-22 (final revision) | First-release scope | **Limited screen sharing moved into the first release** (RTC-FR-22): provider only; start and stop; beneficiary views; audio continues; permission enforced on the server and at the media provider; no recording, remote control or interactive tools; target browsers and devices verified. Built in RTC-07, not in the PoC. Deferred to separate stages: recording and archiving, file sharing, text chat, whiteboard, group sessions, additional participants, mobile applications, advanced analytics and reports, transcription, AI features, high availability and load balancing, multiple providers, advanced automation | Owner approved. Earlier wording in §7 kept. Privacy, encryption and legal-approval decisions in force |
| RTC-DEC-23 | Final triage | Launch blockers LB-01 to LB-10 approved and assigned to the verification, integration and operations stages; LB-01 concerns signalling and administration ports, media transport ports stay open. Accepted: DLA-14 / R-13 (kept), KEY-03, KEY-04 / SEC-F06. Conditionally accepted, subject to their controls and the related Linux verification: SPK-15, DLA-06 / L-3, DLA-07, R-14, R-12, agent sequence memory, POC-SEC-04, D-NETWORK, D-SERVER-RESTART, D-CONCURRENCY, POC-SEC-12 | Owner approved. No FAIL or PARTIAL result changed; no security finding closed |
| RTC-DEC-24 | Commercial and engineering strategy | MVP first; minimum necessary complexity; extensible architecture; paid progressive development. Future features are separate, priced, approved requests; nothing is built in advance because LiveKit supports it; defect fixes and basic security and contractual requirements are not paid extras by default | Owner approved |
| RTC-DEC-25 | Local PoC status | **Local PoC Implementation Completed — Linux Operational Verification Pending.** 140 tests = 126 PASS, 12 PARTIAL, 2 FAIL | Owner approved. RTC-04 not finally closed |

Not authorized by this section: buying a server, deployment, Git commit or push, or starting RTC-05, RTC-06 or RTC-07.

## 9. RTC-DEC-01 revision of 2026-12-10: automatic provisioning (owner decision D-07)

Source: «ANIS — RTC-05 Architecture & Design Authorization» (2026-12-10), decision D-07, Modified Option B. Full text of D-01 to D-14 and their conditions: [RTC-05 Owner Decision Register](../05-integration/RTC-05-OWNER-DECISION-REGISTER.md).

### 9.1 Decision history (preserved)
- **2026-12-05 (CB):** external links stay the default during the pilot; an administrator enables RTC for selected pilot bookings; RTC may become the default after acceptance; links remain a fallback.
- **2026-12-10, Readiness Review recommendation (not a decision):** per-booking enablement by an administrator, with manual enablement for demo bookings.
- **2026-12-10, owner decision D-07:** the recommendation was not adopted. **Reason recorded by the owner:** the association's administration does not want to add meeting links manually for each session.

### 9.2 Revised decision
- A central setting selects the default meeting channel. RTC is the default when it is enabled centrally.
- Every eligible booking receives an integrated meeting automatically. Eligible means confirmed, remote, assigned to an eligible provider, and not ended. The room is created only when needed, through an authorized server call.
- Join credentials are issued automatically by eligibility and timing. The beneficiary and the provider see a join button inside ANIS; no link is copied or sent.
- The external link (LNK) remains the fallback for failures. Participants never have both channels at once. Switching to LNK is manual, after the RTC connection is verified ended (RTC-DEC-08 unchanged).
- The meeting is invalidated on cancellation, rescheduling, provider change or closure. It is provisioned again when the booking becomes eligible again. Relevant actions are audited.
- In-person bookings are unaffected. Meeting state never changes a booking's status or session result.
- Existing bookings are not converted automatically without a separate decision. `RTC_ENABLED=false` stays the default until activation is approved.
- Where the central setting is stored is an RTC-05 design question; see [ANIS-RTC-005 §6.2](../05-integration/ANIS-RTC-005.md) and decision N-01 there.
- **Refined the same day by owner decisions N-01 and N-02** ([register §2A](../05-integration/RTC-05-OWNER-DECISION-REGISTER.md)):
  - **Control:**
    - a technical kill switch `RTC_ENABLED` and a central setting in the administration panel (hybrid);
    - the panel cannot override the switch;
    - setting changes are audited.
  - **Protection of existing bookings:**
    - the channel is fixed for each booking at its confirmation;
    - bookings confirmed before activation, and bookings with an earlier external link, are never converted;
    - later setting changes do not change an existing booking's channel.
  - **N-04:** a fallback to the external link is permanent for that booking.

### 9.3 Effect
- Requirement RTC-FR-21 is revised in Addendum B of ANIS-RTC-001, generated from `data/reqdata.py`. The body wording of RTC-FR-21 is kept as history.
- RTC-BR-04 and RTC-FR-13 are unchanged.
- AQ-RTC-02 (association confirmation of the rollout model) stays pending. It now asks the association to confirm automatic provisioning instead of the pilot model.

### 9.4 What this revision is and is not
- It is an **owner decision** for the RTC-05 design and later implementation.
- It is **not**:
  - association approval of ANIS-CR-004;
  - a legal clearance;
  - an activation of RTC;
  - authorization to start RTC-06 or RTC-07.
