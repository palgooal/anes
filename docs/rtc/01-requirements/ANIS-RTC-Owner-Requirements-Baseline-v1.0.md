# ANIS-RTC — Owner Requirements Baseline v1.0

| Field | Value |
|---|---|
| Document | ANIS-RTC Owner Requirements Baseline v1.0 |
| Version | 1.0 |
| Date | 2026-12-06 (actual owner adoption date; not backdated) |
| Status | **Owner-adopted requirements wording — documentation baseline.** Adopted by the owner on 2026-12-06 in «ANIS — RTC-01 v0.2.1 Final Documentation Revision» (Decision A). **Not approved for implementation.** Not association approval, legal approval, financial authorization or implementation acceptance |
| Study baseline | **Owner Accepted — Study Baseline** (2026-12-06): the owner accepted RTC-01 v0.2.1 as the common baseline for the RTC-02 and RTC-03 studies. Not implementation acceptance, association approval, legal approval or production readiness |
| Scope | The 78 requirements of the groups RTC-DEV, ENC, ADM, CMP, OUT and OPS: the 74 rows adopted by the owner through RTC-DEC-10 and 12 to 16, with the v0.2.1 corrections, and 4 new rows introduced by the same instruction |
| Companion | [ANIS-RTC-001.md](ANIS-RTC-001.md) 0.2.1 (all requirements) and [ANIS-RTC-004-TRACEABILITY.md](ANIS-RTC-004-TRACEABILITY.md) 0.2.1 |
| Generated | From `data/reqdata.py` by `data/gen.py`, the single requirements source. **Not an independently maintained copy; do not edit by hand** (DOC-POL-08) |

## 1. What this baseline is

- The owner adopted the groups RTC-DEV, ENC, ADM, CMP, OUT and OPS by ID range (RTC-DEC-10, 12 to 16). The wording discussed at that time was never available in the project workspace (evidence gaps EG-01 to EG-06).
- On 2026-12-06 the owner adopted the 0.2.0 candidate wording, with the corrections listed in ANIS-RTC-001 0.2.1 (column "0.2.1"), as **new** wording. **This is not recovered historical wording, and it is not labelled as previously approved.**
- Adopting wording does not change any decision status. The statuses of RTC-DEC-01 to 16 are those of the RTC Decision Matrix and are repeated below for traceability.
- Association, legal, technical and financial dependencies stay visible per row and are not resolved by this baseline.

## 2. Resolution of evidence gaps EG-01 to EG-06

| Gap | Group | Decision | Rows | Resolution |
|---|---|---|---:|---|
| EG-01 | RTC-DEV | RTC-DEC-10 | 12 | Resolved by owner adoption of new v0.2.1 wording on 2026-12-06. Historical wording not recovered and not reconstructed |
| EG-02 | RTC-ENC | RTC-DEC-12 | 12 | Resolved by owner adoption of new v0.2.1 wording on 2026-12-06. Historical wording not recovered and not reconstructed |
| EG-03 | RTC-ADM | RTC-DEC-13 | 14 | Resolved by owner adoption of new v0.2.1 wording on 2026-12-06. Historical wording not recovered and not reconstructed |
| EG-04 | RTC-CMP | RTC-DEC-14 | 14 | Resolved by owner adoption of new v0.2.1 wording on 2026-12-06; new rows RTC-CMP-13, RTC-CMP-14. Historical wording not recovered and not reconstructed |
| EG-05 | RTC-OUT | RTC-DEC-15 | 12 | Resolved by owner adoption of new v0.2.1 wording on 2026-12-06. Historical wording not recovered and not reconstructed |
| EG-06 | RTC-OPS | RTC-DEC-16 | 14 | Resolved by owner adoption of new v0.2.1 wording on 2026-12-06; new rows RTC-OPS-13, RTC-OPS-14. Historical wording not recovered and not reconstructed |

## 3. Adopted requirements

### Browser and device requirements (RTC-DEV), RTC-DEC-10

Owner decision: **RTC-DEC-10** — Owner approved.

| ID | Adopted wording | Release | Prio | Acceptance | Verification | External approvals | Dependencies | 0.2.1 |
|---|---|---|---|---|---|---|---|---|
| RTC-DEV-01 | Desktop **target** browser matrix: Windows — Chrome, Edge, Firefox; macOS — Safari, Chrome, Firefox; latest two stable versions available at verification time. A target compatibility matrix, not a claim of verified support | R1 | M | RTC-AC-01 | MT | — | Test matrix | R |
| RTC-DEV-02 | Mobile and tablet **target** browser matrix: Android — Chrome; iOS and iPadOS — Safari; latest two stable versions available at verification time. A target compatibility matrix, not a claim of verified support | R1 | M | RTC-AC-01 | MT | — | Test matrix | R |
| RTC-DEV-03 | Native applications and legacy browsers excluded from the first release; the actual supported-browser matrix is published after testing (RTC-DEV-01 and 02 are targets only) | R1 | M | RTC-AC-01 | MT | — | Test matrix | R |
| RTC-DEV-04 | WebRTC capability detection before preflight, with a clear unsupported-browser message | R1 | M | RTC-AC-12 | MT | — | Test matrix | — |
| RTC-DEV-05 | Microphone/camera permission handling with understandable Arabic errors (denied, missing, in use) | R1 | M | RTC-AC-12 | MT | — | Test matrix | — |
| RTC-DEV-06 | Audio-only participation never requests camera permission | R1 | M | RTC-AC-12 | MT | — | Test matrix | — |
| RTC-DEV-07 | Unsupported in-app browsers detected, with guidance to open the system browser | R1 | M | RTC-AC-01 | MT | — | Test matrix | — |
| RTC-DEV-08 | Wi-Fi/cellular network switching and temporary network loss: behaviour defined and verified per supported platform, with understandable Arabic connection-state and recovery messages; uninterrupted communication is not promised where browser or operating-system restrictions prevent it | R1 | M | RTC-AC-06 | MT | — | Test matrix | R |
| RTC-DEV-09 | Mobile screen locking, backgrounding and foregrounding: behaviour defined and verified per supported platform within browser and operating-system restrictions, with understandable Arabic connection-state and recovery messages; uninterrupted communication is not promised where those restrictions prevent it | R1 | M | RTC-AC-06 | MT | — | Test matrix | R |
| RTC-DEV-10 | Reconnection behaviour defined and verified per supported platform, including browser and operating-system restrictions, with understandable Arabic connection-state and recovery messages (reconnection rules: RTC-FR-09) | R1 | M | RTC-AC-06 | MT | — | Test matrix | R |
| RTC-DEV-11 | Arabic RTL layout for all RTC screens | R1 | M | RTC-AC-09 | MT | — | Test matrix | — |
| RTC-DEV-12 | Accessibility target WCAG 2.2 AA for all RTC screens and controls | R1 | M | RTC-AC-09 | MT | — | Test matrix | — |

### Encryption requirements (RTC-ENC), RTC-DEC-12

Owner decision: **RTC-DEC-12** — Security baseline approved; E2EE deferred.

| ID | Adopted wording | Release | Prio | Acceptance | Verification | External approvals | Dependencies | 0.2.1 |
|---|---|---|---|---|---|---|---|---|
| RTC-ENC-01 | HTTPS for all RTC pages and APIs | R1 | M | RTC-AC-08 | AT; DR | — | — | — |
| RTC-ENC-02 | Encrypted audio and video transport is mandatory (WebRTC DTLS-SRTP; TURN over TLS where TURN is used); the actual provider capabilities, including transport encryption and TURN security, are verified; DTLS-SRTP or HTTPS is never presented as E2EE | R1 | M | RTC-AC-08 | AT; PE | — | RTC-03 provider evaluation | R |
| RTC-ENC-03 | Documentation and UI distinguish transport encryption, encryption at rest and E2EE; users are never shown unsupported or misleading encryption claims (including "end-to-end") | R1 | M | RTC-AC-08 | DR (documentation); MT (UI text review) | — | — | R |
| RTC-ENC-04 | E2EE evaluation prioritized for both audio and video in non-recorded sessions; final adoption pending RTC-03 and applicable legal review | STUDY | S | — | PE; DR; LR | LQ-RTC-06 | RTC-03; legal review | R |
| RTC-ENC-05 | **Conditional on E2EE adoption** (mandatory within that condition): no silent downgrade; any loss of the E2EE state is visible to participants; behaviour follows an approved security policy; runtime verification required. The mandatory transport-encryption baseline (RTC-ENC-01, 02) is never weakened | COND | M | RTC-AC-08 | DR; AT (runtime downgrade and failure tests, if E2EE is adopted) | LQ-RTC-06 | E2EE adoption (RTC-DEC-12; RTC-03; legal review) | RC |
| RTC-ENC-06 | Secure key management studied: rotation, separation of RTC and recording keys from `APP_KEY`, and the key-management responsibilities of the provider; no key-management implementation is selected now | STUDY | S | — | PE; DR | — | RTC-03; legal review | R |
| RTC-ENC-07 | Future stored recordings encrypted at rest | FUT | COND | RTC-AC-11 | AT; DR | — | — | — |
| RTC-ENC-08 | No encryption keys, credentials or tokens in logs, errors, audit or analytics | R1 | M | RTC-AC-08 | AT; DR | — | — | — |
| RTC-ENC-09 | Actual provider encryption capabilities verified (RTC-03) | STUDY | S | — | PE; DR | — | RTC-03; legal review | — |
| RTC-ENC-10 | Browser compatibility and performance of E2EE evaluated | STUDY | S | — | PE; DR | LQ-RTC-06 | RTC-03; legal review | — |
| RTC-ENC-11 | Compatibility of E2EE with future recording evaluated | STUDY | S | — | PE; DR | LQ-RTC-06 | RTC-03; legal review | — |
| RTC-ENC-12 | Metadata exposure documented, including that E2EE does not necessarily conceal metadata; reviewed in a pre-launch security review | R1 | M | RTC-AC-08 | DR; SR (pre-launch) | LQ-RTC-06 | Pre-launch security review | R |

### Administrative session access (RTC-ADM), RTC-DEC-13

Owner decision: **RTC-DEC-13** — Provisionally approved.

| ID | Adopted wording | Release | Prio | Acceptance | Verification | External approvals | Dependencies | 0.2.1 |
|---|---|---|---|---|---|---|---|---|
| RTC-ADM-01 | Administrative session access denied by default | R1 | M | RTC-AC-20 | AT | AQ-RTC-07 | — | — |
| RTC-ADM-02 | No silent monitoring under any role | R1 | M | RTC-AC-20 | AT | AQ-RTC-07 | — | — |
| RTC-ADM-03 | Administrative joining disabled in the first release | R1 | M | RTC-AC-20 | AT | AQ-RTC-07 | — | — |
| RTC-ADM-04 | Future exceptional support access requires a dedicated permission | FUT | COND | — | DR | AQ-RTC-07 | Association policy | — |
| RTC-ADM-05 | Future support access requires a documented reason | FUT | COND | — | DR | AQ-RTC-07 | Association policy | — |
| RTC-ADM-06 | Future support access requires independent consent from both participants | FUT | COND | — | DR | AQ-RTC-07 | Association policy | — |
| RTC-ADM-07 | Support personnel appear with a visible identity | FUT | COND | — | DR | AQ-RTC-07 | Association policy | — |
| RTC-ADM-08 | Support authorization is temporary and session-scoped | FUT | COND | — | DR | AQ-RTC-07 | Association policy | — |
| RTC-ADM-09 | Support personnel cannot initiate recording | FUT | COND | — | DR | AQ-RTC-07 | Association policy | — |
| RTC-ADM-10 | Withdrawal of either consent terminates support access (verified disconnection) | FUT | COND | — | DR | AQ-RTC-07 | Association policy | — |
| RTC-ADM-11 | Audit of unauthorized access attempts, administrative access decisions and relevant operational actions; for future authorized support participation also consent, refusal, withdrawal, join, leave and revocation; audit records never contain session media content or sensitive credentials | R1 (+FUT events) | M | RTC-AC-20 | AT | AQ-RTC-07 | RTC-SEC-11 | R |
| RTC-ADM-12 | No administrative role or elevated privilege automatically grants access to session media or recordings | R1 | M | RTC-AC-20 | AT | AQ-RTC-07 | — | R |
| RTC-ADM-13 | Authorized technical diagnostics available without access to media content; administrators cannot remotely control participant microphones or cameras | R1 | M | RTC-AC-20 | AT | AQ-RTC-07 | — | R |
| RTC-ADM-14 | Support access is enabled only after an association-approved policy | GOV | COND | — | DR | AQ-RTC-07 | Association policy | — |

### Companions and additional participants (RTC-CMP), RTC-DEC-14

Owner decision: **RTC-DEC-14** — Provisionally approved.

| ID | Adopted wording | Release | Prio | Acceptance | Verification | External approvals | Dependencies | 0.2.1 |
|---|---|---|---|---|---|---|---|---|
| RTC-CMP-01 | First release: exactly two authorized participants (beneficiary owner and assigned provider) per session; no support participant exists in the first release (RTC-ADM-03), so the limit has no exception | R1 | M | RTC-AC-02, RTC-AC-13 | AT | AQ-RTC-08 | — | — |
| RTC-CMP-02 | Participant limit enforced server-side by the join policy and token issuance | R1 | M | RTC-AC-02, RTC-AC-13 | AT | AQ-RTC-08 | — | — |
| RTC-CMP-03 | The selected technology enforces the participant restriction provider-side (room maximum participants or grants) or through an equivalent enforceable media-server mechanism; in the first release only the authorized beneficiary and the assigned provider can participate; application-side token issuance alone is not sufficient proof of the limit (technology-selection criterion in RTC-03; verified in RTC-04) | R1 | M | RTC-AC-02, RTC-AC-13 | PE; PoC; AT | AQ-RTC-08 | RTC-03 technology selection; RTC-04 verification | R |
| RTC-CMP-04 | No companion delegation implemented now | R1 | M | RTC-AC-02, RTC-AC-13 | AT | AQ-RTC-08 | — | — |
| RTC-CMP-05 | Architecture designed now to remain extensible for companions, caregivers, interpreters and authorized legal representatives (current study and design requirement); none of these participation types is implemented in the first release | STUDY | M | — | DR; PE | AQ-RTC-08 | RTC-03 | RC |
| RTC-CMP-06 | Future additional participants require independent identities | FUT | COND | — | DR | AQ-RTC-08 | SCOPE-PND-12/16 | — |
| RTC-CMP-07 | Future additional participants require session-specific authorization | FUT | COND | — | DR | AQ-RTC-08 | SCOPE-PND-12/16 | — |
| RTC-CMP-08 | Future additional participants require approved consent procedures | FUT | COND | — | DR | AQ-RTC-08 | SCOPE-PND-12/16 | — |
| RTC-CMP-09 | Additional participants receive no automatic recording-access permissions | FUT | COND | — | DR | AQ-RTC-08 | SCOPE-PND-12/16 | — |
| RTC-CMP-10 | From the first release, privacy risks of persons physically present beside a participant are addressed: remote participation is enforced technically (RTC-CMP-01 to 03), whereas physical presence cannot be reliably enforced by the platform and is handled by notices (RTC-PRV-08) and association-approved policy | R1 | M | — | DR; AR | AQ-RTC-08, LQ-RTC-04 | Association policy; RTC-PRV-08 | RC |
| RTC-CMP-11 | Recording consent and E2EE key management reassessed before supporting additional participants; future support access (RTC-ADM-04 to 10) counts as an additional, visible, consented identity | FUT | COND | — | DR | AQ-RTC-08 | SCOPE-PND-12/16 | — |
| RTC-CMP-12 | Association approval of the delegation policy (SCOPE-PND-12/16) required before any additional participant | GOV | COND | — | DR | AQ-RTC-08 | SCOPE-PND-12/16 | — |
| RTC-CMP-13 | Sharing of RTC access tokens and authentication credentials is prohibited: a token is bound to the authorized participant identity, room and generation, and use by another identity or session is refused and audited | R1 | M | RTC-AC-02, RTC-AC-13 | AT | AQ-RTC-08 | RTC-SEC-02; RTC-SEC-15 | N |
| RTC-CMP-14 | Unauthorized duplicate or simultaneous participation from multiple devices or browser tabs is prevented; the exact legitimate device-switching and reconnection policy is finalized in the technical study (RTC-FR-20, OQ-RTC-04) | R1 | M | RTC-AC-13 | AT; PoC | AQ-RTC-08 | RTC-FR-20; OQ-RTC-04 | N |

### Connection status and session outcome (RTC-OUT), RTC-DEC-15

Owner decision: **RTC-DEC-15** — Owner approved; association confirmation pending.

| ID | Adopted wording | Release | Prio | Acceptance | Verification | External approvals | Dependencies | 0.2.1 |
|---|---|---|---|---|---|---|---|---|
| RTC-OUT-01 | Connection state, booking state and session outcome kept separate | R1 | M | RTC-AC-18 | AT | AQ-RTC-09 | — | — |
| RTC-OUT-02 | Connection information is advisory only | R1 | M | RTC-AC-18 | AT | AQ-RTC-09 | — | — |
| RTC-OUT-03 | RTC connection events, missing telemetry and technical failures never automatically mark a session completed or failed, mark either participant absent, or trigger motivational, reassurance or no-show messages or other outcome-dependent business workflows; only an authorized session outcome recorded under the existing business rules (SR-1 to SR-9) may trigger such workflows; unrelated reminder and booking workflows are unaffected | R1 | M | RTC-AC-18 | AT | AQ-RTC-09 | — | R |
| RTC-OUT-04 | Join, leave, interruption and reconnection events captured | R1 | M | RTC-AC-18 | AT | AQ-RTC-09 | — | — |
| RTC-OUT-05 | Shared connection duration calculated and shown, distinguished from the scheduled appointment duration and from each participant's individual connection duration, and labelled with its telemetry status (verified, incomplete, unknown); uncertain telemetry is never presented as an exact measurement; calculation method, accuracy and provider-event reliability are determined in the technical study | R1 | M | RTC-AC-18 | AT; PE | AQ-RTC-09 | RTC-03 provider events | RC |
| RTC-OUT-06 | Telemetry classified as verified, incomplete or unknown | R1 | M | RTC-AC-18 | AT | AQ-RTC-09 | — | — |
| RTC-OUT-07 | Duplicate, delayed and out-of-order provider events handled (with RTC-SEC-07) | R1 | M | RTC-AC-18 | AT | AQ-RTC-09 | RTC-SEC-07 | — |
| RTC-OUT-08 | Missing or incomplete telemetry never implies attendance, absence or completion and never triggers outcome-dependent workflows (RTC-OUT-03) | R1 | M | RTC-AC-18 | AT | AQ-RTC-09 | — | R |
| RTC-OUT-09 | Authorized connection summaries displayed to the assigned provider | R1 | M | RTC-AC-18 | AT | AQ-RTC-09 | — | — |
| RTC-OUT-10 | Administrator connection summary in the first release, limited to authorized operational metadata: scheduled session time; provider and beneficiary join and leave times; shared connection duration; interruption and reconnection events; technical connection state; telemetry completeness. Explicit server-side authorization, booking scope, least privilege and data minimization. Grants no access to audio, video, session content or recordings, no silent joining and no automatic outcome determination | R1 | M | RTC-AC-18, RTC-AC-20 | AT | AQ-RTC-09 | RTC-SEC-01; association confirmation of the operational policy (AQ-RTC-09) | R |
| RTC-OUT-11 | Existing session-outcome rules (SR-1 to SR-9) preserved unchanged | R1 | M | RTC-AC-18 | AT | AQ-RTC-09 | — | — |
| RTC-OUT-12 | Provider event time and server receipt time recorded and kept distinct; duplicate, delayed and out-of-order events neither corrupt connection summaries nor trigger incorrect business outcomes | R1 | M | RTC-AC-18 | AT | AQ-RTC-09 | RTC-SEC-07 | R |

### Budget and operations (RTC-OPS), RTC-DEC-16

Owner decision: **RTC-DEC-16** — Owner approved; association budget pending.

| ID | Adopted wording | Release | Prio | Acceptance | Verification | External approvals | Dependencies | 0.2.1 |
|---|---|---|---|---|---|---|---|---|
| RTC-OPS-01 | No RTC financial commitment, purchase or subscription is permitted before the existing MVP is launched. After MVP launch, any financial commitment still requires explicit owner authorization and association budget approval | GOV | M | — | DR | AQ-RTC-10 | RTC-OPS-12 | R |
| RTC-OPS-02 | Managed, Self-Hosted and Hybrid models compared in RTC-03 | STUDY | M | — | DR | AQ-RTC-10 | RTC-03 | — |
| RTC-OPS-03 | Total cost of ownership calculated over 12 and 36 months | STUDY | M | — | DR | AQ-RTC-10 | RTC-03 | — |
| RTC-OPS-04 | Cost model includes infrastructure, bandwidth, TURN, maintenance, monitoring, security, incident response and recovery; human operational and maintenance costs (staffing, on-call, provider and vendor management); and scaling costs across the approved usage scenarios (RTC-OPS-10) | STUDY | M | — | DR | AQ-RTC-10 | RTC-03 | R |
| RTC-OPS-05 | Usage monitoring and consumption limits (provider quotas, caps) studied for each candidate model, and configured before any paid usage | STUDY | M | — | DR | AQ-RTC-10 | RTC-03 | R |
| RTC-OPS-06 | Budget-overrun alerts studied, and configured before any paid usage | STUDY | M | — | DR | AQ-RTC-10 | RTC-03 | R |
| RTC-OPS-07 | Operational ownership identified before pilot launch | GOV | M | — | DR | AQ-RTC-10 | — | — |
| RTC-OPS-08 | Monitoring in place from the pilot stage (rooms, connections, errors, outbox backlog, reconciliation, webhook failures) | R1 | M | RTC-AC-19 | MT | AQ-RTC-10 | — | — |
| RTC-OPS-09 | Incident response and runbooks (including manual fallback) in place from the pilot stage | R1 | M | RTC-AC-19 | MT | AQ-RTC-10 | — | — |
| RTC-OPS-10 | Usage scenarios studied: 50/100/250/500/1,000 beneficiaries = 9,000/18,000/45,000/90,000/180,000 participant-minutes per month; study assumptions, not measured demand or forecasts | STUDY | M | RTC-AC-10 | DR | AQ-RTC-10 | RTC-03 | R |
| RTC-OPS-11 | The RTC track does not block the existing MVP launch | GOV | M | — | DR | AQ-RTC-10 | — | — |
| RTC-OPS-12 | Association budget approval required before any spending | GOV | M | — | DR | AQ-RTC-10 | Association budget | — |
| RTC-OPS-13 | Service-level agreement evaluation for each candidate provider or deployment model: availability, support and incident-response commitments; no SLA value is adopted | STUDY | M | — | DR; PE | AQ-RTC-10 | RTC-03 | N |
| RTC-OPS-14 | Business continuity and disaster recovery planning for the RTC service (provider or region outage, recovery of configuration and data), including the manual fallback to the external link | STUDY | M | — | DR | AQ-RTC-10 | RTC-03 | N |

## 4. Acceptance criteria referenced by the adopted requirements

| ID | Criterion | Release | Wording status | Adopted requirements |
|---|---|---|---|---|
| RTC-AC-01 | Audio session (and, in the video phase, video session) completed by owner and provider for the **actual booked service duration**, covering 30-, 45- and 60-minute cases, on every platform of the verified matrix; no fixed 30-minute rule is imposed on services | R1 | Owner-directed revision v0.2.1 (2026-12-06) | RTC-DEV-01, RTC-DEV-02, RTC-DEV-03, RTC-DEV-07 |
| RTC-AC-02 | Exactly two authorized participants: a third ANIS user (other beneficiary, unassigned provider, guest, administrator) cannot join or obtain a token, by UI or direct request; the limit is also enforced provider-side (verified independently of application token issuance); unauthorized duplicate participation is rejected; a token or credential cannot be reused by another identity or session | R1 | Owner-directed revision v0.2.1 (2026-12-06) | RTC-CMP-01, RTC-CMP-02, RTC-CMP-03, RTC-CMP-04, RTC-CMP-13 |
| RTC-AC-06 | Network interruption and reconnection before `ends_at`, Wi-Fi/cellular switching, and mobile backgrounding and screen locking tested per supported platform, with appropriate Arabic recovery and failure messages; a revoked user or stale generation cannot reconnect; recovery is not guaranteed in every network or browser condition | R1 | Owner-directed revision v0.2.1 (2026-12-06) | RTC-DEV-08, RTC-DEV-09, RTC-DEV-10 |
| RTC-AC-08 | Actual transport encryption verified (HTTPS; encrypted audio and video transport; TURN security where TURN is used); no keys, tokens, credentials, URLs, media or content in logs, errors, audit or analytics; encryption-related UI text and documentation contain no unsupported or misleading claims; metadata exposure reviewed in the pre-launch security review; if E2EE is later adopted, runtime downgrade and failure tests are required | R1 | Owner-directed revision v0.2.1 (2026-12-06) | RTC-ENC-01, RTC-ENC-02, RTC-ENC-03, RTC-ENC-05, RTC-ENC-08, RTC-ENC-12 |
| RTC-AC-09 | RTL layout and WCAG 2.2 AA checks pass on all RTC screens | R1 | Draft | RTC-DEV-11, RTC-DEV-12 |
| RTC-AC-10 | Load tests across the usage scenarios, including TURN-relayed clients, multiple devices and reconnection; results reported against RTC-NFR-11; 2× bound is a scenario, not a pass criterion for capacity claims | STUDY | Draft | RTC-OPS-10 |
| RTC-AC-11 | (Future, conditional) Recording only with both consents, visible status, verified termination on withdrawal, audited access, retention deletion incl. backups | FUT | Draft | RTC-ENC-07 |
| RTC-AC-12 | Audio-only booking: camera permission never requested; server refuses video publishing; beneficiary mode selection respected | R1 | Draft | RTC-DEV-04, RTC-DEV-05, RTC-DEV-06 |
| RTC-AC-13 | Second device or tab for the same identity follows the single policy; the identity is never counted twice; unauthorized duplicate or simultaneous participation is refused; a third identity is refused, including by the provider-side or media-server limit; a token or credential presented from another identity or session is refused | R1 | Owner-directed revision v0.2.1 (2026-12-06) | RTC-CMP-01, RTC-CMP-02, RTC-CMP-03, RTC-CMP-04, RTC-CMP-13, RTC-CMP-14 |
| RTC-AC-18 | Connection state, booking state and session outcome stay separate; shared connection duration and telemetry completeness (verified, incomplete, unknown) shown correctly; provider and administrator summaries shown only to authorized users and limited to permitted metadata; duplicate, delayed and out-of-order events handled; no automatic session-outcome change; no automatic outcome-dependent message from RTC events; SR rules unchanged | R1 | Owner-directed revision v0.2.1 (2026-12-06) | RTC-OUT-01, RTC-OUT-02, RTC-OUT-03, RTC-OUT-04, RTC-OUT-05, RTC-OUT-06, RTC-OUT-07, RTC-OUT-08, RTC-OUT-09, RTC-OUT-10, RTC-OUT-11, RTC-OUT-12 |
| RTC-AC-19 | Monitoring and alerts work; incident response exercised; outbox and reconciliation failures, provider outages and failed or unverified termination are detected and escalated; manual fallback activates only after verified termination, an unverified termination keeps it blocked and escalates; no automatic switch back; transitions audited; token expiry or denial of new access is never treated as disconnecting a connected participant | R1 | Owner-directed revision v0.2.1 (2026-12-06) | RTC-OPS-08, RTC-OPS-09 |
| RTC-AC-20 | Administrative authorization enforced; unauthorized media access refused; administrator cannot join (first release) or silently observe a session; no remote control of participant microphones or cameras; removal of an unauthorized participant works without joining; diagnostics expose no media; access decisions and attempts audited | R1 | Owner-directed revision v0.2.1 (2026-12-06) | RTC-ADM-01, RTC-ADM-02, RTC-ADM-03, RTC-ADM-11, RTC-ADM-12, RTC-ADM-13, RTC-OUT-10 |

## 5. Counts

| Item | Count |
|---|---:|
| Adopted rows (74 earlier candidate rows + 4 new) | 78 |
| Adopted unchanged from the 0.2.0 candidate wording | 46 |
| Adopted with revised wording | 24 |
| Reclassified | 0 |
| Revised and reclassified | 4 |
| New in v0.2.1 | 4 |

**Classification of the adopted rows** (every release and priority value present; replaces the earlier single "R1 rows" count, which omitted the other classes):

| Release | M | S | COND | Total |
|---|---:|---:|---:|---:|
| R1 | 43 | 0 | 0 | 43 |
| R1 (+FUT events) | 1 | 0 | 0 | 1 |
| COND | 1 | 0 | 0 | 1 |
| FUT | 0 | 0 | 13 | 13 |
| STUDY | 9 | 5 | 0 | 14 |
| GOV | 4 | 0 | 2 | 6 |
| **Total** | **58** | **5** | **15** | **78** (adopted rows) |

**Classification of all active requirements** (adopted and draft wording):

| Release | M | S | COND | Total |
|---|---:|---:|---:|---:|
| R1 | 85 | 3 | 0 | 88 |
| R1A | 1 | 0 | 0 | 1 |
| R1V | 1 | 0 | 0 | 1 |
| R1 (+FUT events) | 2 | 0 | 0 | 2 |
| COND | 1 | 0 | 0 | 1 |
| FUT | 0 | 0 | 18 | 18 |
| STUDY | 11 | 7 | 0 | 18 |
| GOV | 4 | 0 | 2 | 6 |
| **Total** | **105** | **10** | **20** | **135** (all active requirements) |

Reconciliation: 78 owner-adopted + 57 draft = 135 active requirements; 20 acceptance criteria and 11 retired identifiers are counted separately.

Decision → requirement mapping for all requirements: ANIS-RTC-004 §3.
