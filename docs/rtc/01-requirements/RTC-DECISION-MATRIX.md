# ANIS-RTC — Decision Matrix (Draft, Revision 0.2.0)

| Field | Value |
|---|---|
| Version | 0.2.0 (revises 0.1 in ANIS-RTC-01-Review-Pack.zip, which is preserved unchanged) |
| Status | Revised Draft — Pending Independent Review & Owner Acceptance |
| Date | 2026-12-05 |
| Basis | «ANIS — RTC-01 Consolidated Revision & Owner Decisions» |

**Reading this matrix**
- The "Owner decision" column records the owner's choice as stated in the consolidated revision.
- **Every owner decision is a study decision.** None authorizes implementation or spending.
- None replaces association or legal approval where one is marked pending.
- The 0.1 recommendation column is kept for history only. It was a recommendation, never a decision.

**Status values:** Provisionally approved; Owner approved; Security baseline approved / E2EE deferred; Partially deferred; Deferred.
**Authorities:** OWN = project owner; ASSOC = association; LEGAL = legal or privacy review (advisory).

| ID | Question | Owner decision (option) | Key conditions recorded | 0.1 recommendation (history) | Status | Remaining authority | Requirements (active; superseded IDs in RTM §3) |
|---|---|---|---|---|---|---|---|
| RTC-DEC-01 | Replacement or alternative to links; default | **CB** | External links stay the default during the pilot. RTC is enabled for selected pilot bookings. RTC may become the default after acceptance; links remain a fallback. MVP and LNK unchanged. | C then B | **Provisionally approved** | ASSOC (scope) | FR-21, BR-04 |
| RTC-DEC-02 | Audio, video, choice | **C** | Audio and video. The beneficiary selects the mode per booking; camera optional; audio-only always available. Audio-first sequence on one unified engine. Audio-only enforced server-side. | C | **Provisionally approved** | ASSOC | FR-01, FR-02, FR-06, FR-18, BR-08, SEC-14; AC-12 |
| RTC-DEC-03 | Recording in the first release | **AB** | No recording in the first release. Optional later, disabled by default. Only extensibility now. | A | **Provisionally approved** | ASSOC + LEGAL | FR-15 |
| RTC-DEC-04 | Future recording consent | **AB** | Either participant may request. Independent, explicit, session-specific consent from both. Refusal does not block participation. Status visible. Withdrawal ends recording, with verification. Admins cannot override. Consent events audited. Earlier segments follow legal policy. | A or B | **Provisionally approved (future recording)** | ASSOC + LEGAL | FR-15, SEC-11, PRV-04; AC-11 |
| RTC-DEC-05 | Recording access | **B** | Provider: own sessions. Admin: specific permission and reason. Any Super Admin gets nothing automatically (no such role exists, CNF-DEV-05). Booking staff: none. Beneficiary: no direct access by default. No downloads; private storage; short-lived URLs. Reassessed on changes; audited. | B | **Provisionally approved** | ASSOC + LEGAL | FR-16, SEC-11, PRV-05 |
| RTC-DEC-06 | Retention | **A** | Short uniform retention. **Duration not approved**; 30 days is a study scenario only. Counted from completion; blocked on expiry. Automated deletion with retry and alerts. Backup expiry; no resurrection on restore. No individual extension. SCOPE-PND-18 stays open. | A | **Provisionally approved** | ASSOC + LEGAL | FR-16, PRV-06 |
| RTC-DEC-07 | Join timing | **B+** | Local preflight 10 minutes before start; no media before start. Remaining-time display; 5- and 1-minute warnings. Termination at the scheduled end; no grace; no rejoin after end. Extension deferred. Closure or revocation ends actual access; verified disconnection. Server time. No automatic outcome. LNK unchanged. | B (with grace) | **Provisionally approved** | OWN (ASSOC confirmation) | FR-05, FR-08 to FR-12, FR-19, NFR-13, BR-01 to BR-03; AC-03 |
| RTC-DEC-08 | Failure fallback | **B** | Manual admin fallback after failed reconnection. Revoke and verify disconnection before activation; safe handling of unverified termination. No automatic switch back. Booking preserved; audited. No URLs via WhatsApp. Reschedule with consent if both channels fail. One active mode. Copied URLs may not be revocable. | B | **Provisionally approved** | ASSOC (policy), OWN (runbook) | FR-11 to FR-13, NFR-08, BR-04, BR-07, BR-11, SEC-11; AC-07, AC-19 |
| RTC-DEC-09 | Data residency | **D** | No country, region or provider approved. Saudi-only is one scenario. A regional server alone does not guarantee residency. | Legal first, plan for A | **Deferred** (legal) | LEGAL → ASSOC | PRV-02 |
| RTC-DEC-10 | Browsers and devices | **A** | DEV-01..12 study baseline: latest two stable browser versions; Windows, macOS, Android, iOS, iPadOS; audio-only needs no camera permission; in-app browsers; network switching and screen lock; RTL; WCAG 2.2 AA. Compatibility matrix only after testing. No SDK approved. | A | **Owner approved** | — (study baseline) | DEV-01..12 (EG-01) |
| RTC-DEC-11 | Provider / deployment model | **D** | Model choice deferred to RTC-03. Provider adapter is a study principle only. No claim of cost-free replacement. | No recommendation | **Partially deferred** | OWN after RTC-03 | NFR-04, NFR-10 |
| RTC-DEC-12 | Encryption / E2EE | **D** | Security baseline ENC-01..12 approved; E2EE deferred. | Decide after DEC-03 | **Security baseline approved; E2EE deferred** | OWN + LEGAL (E2EE) | ENC-01..12 (EG-02) |
| RTC-DEC-13 | Administrator access | **B+** | ADM-01..14. Admin joining disabled in the first release. | B | **Provisionally approved** | ASSOC | ADM-01..14 (EG-03), BR-09, SEC-11; AC-20 |
| RTC-DEC-14 | Companions / extra participants | **B** | CMP-01..12. Exactly 2 participants in the first release. | B | **Provisionally approved** | ASSOC | CMP-01..12 (EG-04) |
| RTC-DEC-15 | Connection status and outcome | **B** | OUT-01..12. | B | **Owner approved**; association confirmation pending | ASSOC (confirmation) | OUT-01..12 (EG-05), SEC-07, PRV-07; AC-18 |
| RTC-DEC-16 | Budget and operations | **C** | OPS-01..12. No spending. TCO over 12 and 36 months. | C | **Owner approved**; association budget pending | ASSOC (budget) | OPS-01..12 (EG-06), NFR-06, NFR-12 |

All requirement IDs above carry the `RTC-` prefix. The authoritative mapping is in the Traceability Matrix (05), §3.

## Status summary
| Status | Count | Decisions |
|---|---:|---|
| Owner approved | 3 | DEC-10; DEC-15 (association confirmation pending); DEC-16 (association budget pending) |
| Security baseline approved; E2EE deferred | 1 | DEC-12 |
| Provisionally approved | 10 | DEC-01 to 08, DEC-13, DEC-14 |
| Partially deferred | 1 | DEC-11 |
| Deferred | 1 | DEC-09 |
| **Total** | **16** | |

**Not decided by any row:** a provider, an SDK, a server, a deployment model, a residency location, a retention duration, a budget amount, and E2EE adoption.
