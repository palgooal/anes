# ANIS-RTC — RTC-05 Owner Decision Register (D-01 to D-14, N-01 to N-07, C-01)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/RTC-05-OWNER-DECISION-REGISTER.md` |
| Version | 0.4.0 |
| Date | 2026-12-11 |
| Source | Owner messages «ANIS — RTC-05 Architecture & Design Authorization» (D-01 to D-14) and «ANIS — RTC-05 Final Architecture Revision Authorization» (N-01 to N-07 and the geographic scope clarification) and «ANIS — RTC-05 Targeted Final Revision — C-01 Authorization» (C-01), all 2026-12-10, after [RTC-INTEGRATION-READINESS-REVIEW.md](RTC-INTEGRATION-READINESS-REVIEW.md) |
| Status | **22 owner decisions approved (D-01 to D-14, N-01 to N-07, C-01; 2026-12-10). RTC-05 — Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered as DR-29, §4A). Accepted content: 0.2.1. **RTC-06 — Completed — Accepted with Documented Limitations** (2026-12-11, §4B). Association and legal approvals pending |
| Central register | Pointer entries in [DECISION-LOG §10.17](../../00-governance/DECISION-LOG.md); RTC-DEC-01 revision in [RTC Decision Matrix §9](../01-requirements/RTC-DECISION-MATRIX.md) |

## 1. Approval levels (DOC-POL-10)

Every decision below is an **owner decision** (category A2). None of them:
- is association approval of ANIS-CR-004 or of any requirement;
- is a legal or privacy clearance;
- activates RTC (`RTC_ENABLED` stays `false`);
- authorizes RTC-06 or RTC-07, a purchase, a DNS change, a deployment, a push or a merge;
- closes any of LB-01 to LB-10 or any open finding (L-1 to L-4, REPLAY-02, SPK-17, SPK-15).

State after these decisions: **Owner Decisions Approved — Ready to Start RTC-05.**

## 2. Decisions

Each row gives the option chosen, then the approved conditions verbatim in substance. Condition identifiers are the owner's. "Trace" names the requirements, decisions and findings the decision acts on.

### D-01 — Architecture authorization (Option A)
- Prepare the RTC-05 architecture documents; code, documentation and current infrastructure may be analysed.
- No code change, no database migration, no dependency installation, no purchase.
- Stop at the RTC-05 acceptance gate.
- **Trace:** RTC-DEC-21; RTC-DEC-25; CR-004 work package RTC-05.

### D-02 — Infrastructure ownership (Option D)
- A dedicated server **in the association's name, inside Saudi Arabia**. The association provides and funds it.
- PalGoals specifies, prepares and secures it.
- The shared PalGoals server is not used for RTC. Oracle Cloud or any other provider is **not** adopted automatically.
- Local development continues in parallel. Specifications are studied before any purchase.
- **Trace:** RTC-DEC-09 (storage in Saudi Arabia); RTC-DEC-11; RTC-DEC-21; LB-01 to LB-07; Readiness Review §10 (options A to E; option D was not among them and is recorded as a new option).
- **Pending:** association provision and funding; specification document ([ANIS-RTC-005-INFRASTRUCTURE.md](ANIS-RTC-005-INFRASTRUCTURE.md)).

### D-03 — Association and legal clearance (Option A)
- The owner allows **planning** a limited demo with synthetic data. An external demo is conditional on association approval and legal verification.
- Beneficiary data and the database stay hosted in Saudi Arabia.
- Cross-border processing of media, metadata and connections is studied.
- No recording; no real beneficiary data.
- Owner approval is not a substitute for association or legal approval.
- **Trace:** RTC-DEC-09; LQ-RTC-01 to 07; AQ-RTC-13; RTC-PRV-02.

### D-04 — DNS and TLS (Option A)
- Association sub-domains for the RTC and TURN services, **DNS only**, with public trusted TLS certificates.
- Administration interfaces and the LiveKit API are never exposed directly to the Internet.
- Final names need separate approval. No DNS change, certificate issuance or external configuration now.
- **Trace:** LB-01; LB-03; RTC-SEC-01; Readiness Review G-03.

### D-05 — Dependencies (Option A)
- Candidate versions: `livekit-client` 2.26.2; LiveKit Server 1.13.11; Caddy 2.11.9; Node.js LTS (chosen after study); the TURN server built into LiveKit, subject to architectural verification.
- **Conditions:**
  - review vulnerabilities in direct and transitive dependencies, and review licences;
  - pin the approved versions exactly in lock files at implementation;
  - no final approval of versions before the review;
  - no external PHP SDK; the RtcProvider adapter uses Laravel's existing capabilities;
  - no upgrade of unrelated dependencies; nothing installed before the matching implementation stage is approved.
- **ANIS-DEV-DEC-010 kept:**
  - the stack stays Laravel, Blade, Tailwind CSS v4, Vite, Vanilla JavaScript and Fetch API;
  - no Livewire, Volt, Flux, Alpine, Vue or React, and no other unapproved dependency.
- **Trace:** RTC-DEC-11; RTC-DEC-17; dependency review in [ANIS-RTC-005 §13](ANIS-RTC-005.md).

### D-06 — Database architecture (Option A)

Three new tables: `booking_rtc_sessions`, `rtc_join_grants`, `rtc_session_events`. The `bookings` structure is not changed, and no migration runs before RTC-06 is approved.

> **Amended by C-01 (2026-12-10, §2C):** a fourth, single-purpose table `rtc_settings` is allowed, for the central meeting-channel setting only. The text above is kept as approved. The conditions D-06-C01 to C10 apply to the four tables.

| Condition | Text |
|---|---|
| D-06-C01 | One active meeting generation per booking, including under concurrent requests |
| D-06-C02 | Join credentials cannot be reused, and a legitimate participant cannot be displaced without authorization |
| D-06-C03 | Beneficiary and provider identity are checked against the current identity model |
| D-06-C04 | `effective_ends_at` is initialised to the booking's original end at activation |
| D-06-C05 | No join credential, API key or cookie is stored in the database or the logs |
| D-06-C06 | Event metadata is limited to an allow-list of fields |
| D-06-C07 | Webhook signatures are verified and replays are not processed twice |
| D-06-C08 | Constraints, transactions and concurrency are tested on MariaDB and SQLite, as each engine allows |
| D-06-C09 | Booking state, meeting state and session result stay independent |
| D-06-C10 | The new migrations have a safe rollback |

- **Trace:** [ANIS-RTC-005-DATABASE.md](ANIS-RTC-005-DATABASE.md); RTC-BR-04; RTC-DEC-15; SR-2.

### D-07 — Automatic RTC provisioning (Modified Option B; revises RTC-DEC-01)
- **Reason recorded by the owner:** the association's administration does not want to add meeting links manually for each session.
- **What is required:**
  - automatic provisioning for every eligible booking;
  - a central setting for the default channel; RTC is the default when enabled centrally;
  - automatic binding to a booking that is confirmed, remote and assigned to an eligible provider;
  - room creation only when needed, secured and authorized;
  - automatic credentials by eligibility and timing;
  - a join button for the beneficiary and the provider, with no link to copy or send.
- **LNK as fallback:**
  - LNK stays the fallback for failures;
  - never both channels for participants at once;
  - switching to LNK is manual, after the RTC connection is verified ended.
- **Lifecycle:**
  - invalidation on cancellation, rescheduling, provider change or closure;
  - automatic re-provisioning when the booking is eligible again;
  - audit of relevant actions.
- **Limits:**
  - in-person bookings are not affected;
  - meeting state never changes the booking status or the session result;
  - existing bookings are not converted without a separate decision;
  - `RTC_ENABLED=false` until activation is approved.
- **Instructions:** update RTC-DEC-01 and its related documents, keeping the earlier decision and recording why it changed. Study where the central setting is stored, using the existing structure, without a new table or an unapproved change.
- **Done in RTC-05:**
  - [Decision Matrix §9](../01-requirements/RTC-DECISION-MATRIX.md);
  - ANIS-RTC-001 Addendum B (revised RTC-FR-21);
  - DECISION-LOG §10.16 and §10.17;
  - storage study in [ANIS-RTC-005 §6.2](ANIS-RTC-005.md), which needed owner decision **N-01** (approved 2026-12-10, §2A; storage was conflict C-01, decided in §2C).
- **Trace:** RTC-FR-21 (revised); RTC-BR-04; RTC-FR-13; RTC-DEC-08; AQ-RTC-02.

### D-08 — Participant identity and privacy (Modified Option A)
- The technical identity inside LiveKit is separate from the identity shown in ANIS. LiveKit receives only random, non-identifying identifiers and roles.
- **Never sent to LiveKit:**
  - names, telephone numbers, e-mail addresses or health data as identifying data;
  - personal data in room names;
  - personal data in participant metadata.
- **Inside ANIS:**
  - names are shown under the existing permissions;
  - no join credential in logs;
  - no hidden administrator join;
  - no recording.
- The system is **not** described as fully anonymous: audio and video can carry personal information.
- **Trace:** RTC-PRV-01; new RTC-PRV-09 (Addendum B); RTC-DEC-13; threat T-16.

### D-09 — Extension and capacity protection (Option B)

RTC-DEC-07 and the extension policy are kept:
- provider only;
- during the final five minutes;
- 5, 10 or 15 minutes;
- once, with a 15-minute maximum;
- the beneficiary is notified immediately, and their approval is not required;
- no automatic charge;
- the same room continues;
- the original booking end is kept.

| Condition | Text |
|---|---|
| D-09-C01 | The provider's actual availability is checked before an extension is accepted |
| D-09-C02 | The provider's capacity is reserved for the whole accepted extension |
| D-09-C03 | Conflicting manual and exceptional bookings are prevented |
| D-09-C04 | Concurrent booking and extension requests are handled with appropriate transactions and locks |
| D-09-C05 | The original booking end time is kept |
| D-09-C06 | `effective_ends_at` decides the actual end of the meeting |
| D-09-C07 | The extra capacity is released on a verified meeting end or at the end of the extension, and the system stays safe when the end cannot be verified |
| D-09-C08 | Accepted and refused extensions are recorded |
| D-09-C09 | Conflicts and concurrency are tested on MariaDB |
| D-09-C10 | Administrative exceptional booking cannot bypass the protection |

- The booking engine gets the smallest necessary change. The `bookings` structure is not changed and the engine is not restructured.
- Race conditions, concurrency and partial failure between the database, the media server and the deadline agent are to be studied.
- **Trace:**
  - RTC-EXT-01 to 15;
  - new RTC-EXT-16 (Addendum B);
  - RTC-DEC-20 / R-13;
  - BKE lock order;
  - [ANIS-RTC-005-DATABASE §6](ANIS-RTC-005-DATABASE.md);
  - [ANIS-RTC-005 §7](ANIS-RTC-005.md).

### D-10 — Infrastructure topology (Option A)

ANIS and LiveKit run on **one dedicated association server** during the pilot. The services can be separated later.

| Condition | Text |
|---|---|
| D-10-C01 | Each service runs independently with limited privileges |
| D-10-C02 | MariaDB is never reachable from the Internet |
| D-10-C03 | Laravel, LiveKit and agent keys and secrets are separate |
| D-10-C04 | Administration and signalling interfaces are protected |
| D-10-C05 | Each service has resource limits |
| D-10-C06 | Separate sub-domains per D-04 |
| D-10-C07 | LiveKit can move to its own server without a fundamental change to ANIS |
| D-10-C08 | CPU, memory and network use are monitored |
| D-10-C09 | Authorization and webhook signature checks stay in place even with the services on the same host |
| D-10-C10 | Production specifications are approved only after load, capacity and security tests |

- **Initial study specification:** 4 vCPU, 8 GB RAM, 80 GB NVMe, Ubuntu 24.04 LTS, fixed public IPv4, TCP and UDP, Linux administration and SSH access.
- **Not** a purchase specification and not a production capacity guarantee.
- **Trace:** [ANIS-RTC-005-INFRASTRUCTURE.md](ANIS-RTC-005-INFRASTRUCTURE.md); LB-01, LB-02, LB-05, LB-07.

### D-11 — Integrated Demo scope (Modified Option A)
- **Mandatory in the first integrated demo:**
  - automatic provisioning;
  - booking and assigned-provider binding;
  - joining inside ANIS;
  - audio and video;
  - camera and microphone on and off;
  - audio and camera device selection;
  - pre-session device check;
  - remaining-time countdown;
  - extension with capacity protection;
  - automatic termination;
  - credential revocation;
  - reconnection after network loss;
  - safe fallback to LNK;
  - a real Internet test between Palestine and Saudi Arabia before the association demo.
- **Deferred to the RTC MVP, not removed:**
  - provider-only screen sharing (RTC-FR-22);
  - RTC-OUT-10 administrative connection summary;
  - advanced operational monitoring;
  - the full device and browser compatibility matrix.
- Security controls, basic operational tests and legal and administrative approvals are **not** deferred.
- Recording, group meetings and remote control are not in the approved scope.
- **Geographic correction (§2B, 2026-12-10):** the D-11 text names a test "between Palestine and Saudi Arabia". The wording is kept as approved. After the owner's clarification, the mandatory pre-demo test is **Saudi Arabia ↔ Saudi Arabia over independent Saudi networks**. Palestine ↔ Saudi Arabia is a separate development, support and authorized-demo track.
- **Trace:** RTC-DEC-22 (final); RTC-FR-22; RTC-DEC-10; [ANIS-RTC-005-SCOPE-TRACEABILITY.md](ANIS-RTC-005-SCOPE-TRACEABILITY.md).

### D-12 — Sequential implementation gates (Option A)

RTC-06 (backend) and RTC-07 (frontend) are approved and executed separately.

| Condition | Text |
|---|---|
| D-12-C01 | RTC-06 does not start before RTC-05 is accepted |
| D-12-C02 | RTC-07 implementation does not start before RTC-06 is verified and accepted |
| D-12-C03 | Backend–frontend contracts are defined in advance ([ANIS-RTC-005-CONTRACTS.md](ANIS-RTC-005-CONTRACTS.md)) |
| D-12-C04 | An implementation and test report for each stage |
| D-12-C05 | No failing test is skipped and no partial result is hidden |
| D-12-C06 | No scope expansion without owner approval |
| D-12-C07 | `RTC_ENABLED=false` until activation is approved |
| D-12-C08 | Interface study and design may run in parallel, without implementation |
| D-12-C09 | Previously accepted tests are re-run only after a material change or when independent verification is needed |
| D-12-C10 | Backend and frontend acceptance is not operational or production acceptance |

### D-13 — Git and isolation (Option A)

| Condition | Text | RTC-05 status |
|---|---|---|
| D-13-C01 | Create branch `feature/rtc-integration` | **Done, 2026-12-10**: created locally from `b90c927e5b7ba66e53f4bb46a968df2d5ba3197f` |
| D-13-C02 | Check the starting point and Git state before creating it | Done: HEAD = documented checkpoint; one untracked file (the Readiness Review); no stash, no other change |
| D-13-C03 | Keep all earlier local commits | Kept: the branch contains the four local commits ahead of `origin/main` |
| D-13-C04 | Clear, scoped commits per stage | Pending: no commit before RTC-05 review |
| D-13-C05 | No merge into `main` without owner approval | Respected |
| D-13-C06 | No push without owner approval | Respected |
| D-13-C07 | No secrets, private certificates, environment files or sensitive logs in Git | Respected; to be checked again at commit |
| D-13-C08 | `RTC_ENABLED=false` by default | Design: [ANIS-RTC-005 §6.2, §6.3](ANIS-RTC-005.md) |
| D-13-C09 | LNK changed only within the approved integration limits | Design: [ANIS-RTC-005 §11](ANIS-RTC-005.md) |
| D-13-C10 | No deployment without separate approval | Respected |
| D-13-C11 | No destructive Git command or history rewrite without explicit approval | Respected |
| D-13-C12 | ANIS-DEMO and the RTC-04 PoC unchanged without approval | Respected: read only |

### D-14 — Parallel workstreams (Option A)

| Condition | Text |
|---|---|
| D-14-C01 | Local development is not suspended while waiting for the server |
| D-14-C02 | The RTC-05, RTC-06 and RTC-07 acceptance gates apply |
| D-14-C03 | No service or server purchase without separate approval |
| D-14-C04 | The shared PalGoals server is not used for RTC |
| D-14-C05 | Current demo and test environments are kept |
| D-14-C06 | A technical specification is prepared for the association ([ANIS-RTC-005-INFRASTRUCTURE.md](ANIS-RTC-005-INFRASTRUCTURE.md)) |
| D-14-C07 | No real beneficiary data in the demo |
| D-14-C08 | Legal and administrative approvals are not bypassed |
| D-14-C09 | Effort and schedule re-estimated against the fourteen decisions ([RTC-05-IMPLEMENTATION-PLAN.md](RTC-05-IMPLEMENTATION-PLAN.md)) |
| D-14-C10 | Local test success is not evidence of Internet readiness |
| D-14-C11 | No deployment or DNS change without separate approval |
| D-14-C12 | No scope expansion or reopening of approved decisions without reason and owner approval |

## 2A. Additional decisions N-01 to N-07 (2026-12-10)

Source: «ANIS — RTC-05 Final Architecture Revision Authorization». They answer the open points of [ANIS-RTC-005 v0.1.0 §15](ANIS-RTC-005.md). They do not reopen D-01 to D-14.

### N-01 — Hybrid meeting-method configuration (Option C)

A technical kill switch and a central setting in the administration panel.

| Condition | Text | Design |
|---|---|---|
| N-01-C01 | `RTC_ENABLED` stays an independent technical switch | ANIS-RTC-005 §6.2 |
| N-01-C02 | Central setting in the administration panel, for the authorized user only | §6.2; Contracts R12; Frontend §2.7 |
| N-01-C03 | Use the existing settings system after checking that it fits | **Checked: it does not fit.** Conflict **C-01** raised and **decided** (§2C): single-purpose `rtc_settings` |
| N-01-C04 | No fourth table; no change to `bookings` | **Amended by C-01-C03** for `rtc_settings` only. The "no change to `bookings`" part stands (C-01-C02) |
| N-01-C05 | Setting changes are audited | `audit_logs`, in the same transaction as the change (C-01-C06, C08) |
| N-01-C06 | A change applies to new eligible bookings only; existing bookings are not converted | Pinning at confirmation (N-02) |
| N-01-C07 | The administration cannot override the technical switch | §6.2 precedence |
| N-01-C08 | No LiveKit keys or connection secrets in the panel | Frontend §2.7; Threat T-21 |

### N-02 — Existing booking protection (Option B modified)

Confirmation time and an existing external link decide which bookings are never converted.

| Condition | Text | Design |
|---|---|---|
| N-02-C01 | Confirmation time, not creation time | `bookings.confirmed_at` checked as the source (§6.3); pinning happens inside the confirmation transaction |
| N-02-C02 | Bookings confirmed before activation are not converted | No generation row → `link` |
| N-02-C03 | Bookings with an earlier external link are not converted | Resolution row 3 |
| N-02-C04 | Activation time and setting changes are documented | `audit_logs` (setting) + deployment record (`RTC_ENABLED`) |
| N-02-C05 | RTC applies automatically to new eligible bookings | Generation created at confirmation |
| N-02-C06 | A setting change never changes an existing meeting's channel | Channel read from the pin, never from the current setting |
| N-02-C07 | External links are kept; activation deletes none | No link deletion except the existing LNK-5 hooks |
| N-02-C08 | Concurrency between confirmation and a setting change | The `rtc_settings` row: shared lock in the confirmation, exclusive in the change (Database §5; C-01-C09) |
| N-02-C09 | `bookings` and the three approved tables are kept | No new column. Kept; `rtc_settings` is added beside them by C-01, and the pin still uses no new table |
| N-02-C10 | All scenarios tested, including disable, re-enable and reschedule | Verification VER-BE-18 to 21, VER-DB-09 |

### N-03 — Booking buffer policy (Option C)

The engine's existing buffer policy applies after the extended meeting end.

| Condition | Text | Design |
|---|---|---|
| N-03-C01 | Buffer counted after the extended end | Database §6.1 |
| N-03-C02 | The booking engine is the source of truth for the buffer | The booking's own `buffer_minutes` and `config('anis_booking.buffer_minutes')`, as today |
| N-03-C03 | No separate value inside RTC | No RTC buffer setting |
| N-03-C04 | Original booking end kept | `bookings.ends_at` never written |
| N-03-C05 | Capacity by `effective_ends_at` plus the approved buffer | `busy_until` rule |
| N-03-C06 | Extension refused on conflict | `conflict` error |
| N-03-C07 | Administrative and exceptional bookings cannot bypass it | All paths use `occupancy()` (Database §6.3) |
| N-03-C08 | Availability and capacity checked atomically | Provider-row lock (Database §5) |
| N-03-C09 | The current buffer policy is not changed without separate approval | Respected |
| N-03-C10 | Durations, concurrency and boundaries tested | VER-BE-22, VER-DB-03, 04 |

**Owner instruction:** check that `occupancy()` does not count the buffer twice, and that a change to `occupancy()` alone is not taken as sufficient. Answered in Database §6.2 and §6.6.

### N-04 — Permanent LNK fallback (Option A modified)

| Condition | Text | Design |
|---|---|---|
| N-04-C01 | The switch is an authorized administrative decision, never automatic | R10, `manage-bookings` |
| N-04-C02 | RTC disconnection verified before LNK is available | Architecture §11 |
| N-04-C03 | All RTC grants revoked; no new grant for a switched booking | Channel `link` refuses R3 |
| N-04-C04 | Never both channels at once | LNK guard + resolution |
| N-04-C05 | No return to RTC for the same booking | Sticky `switched_to_link` |
| N-04-C06 | LNK implementation and its controls unchanged | Only the guard, the end-time window and the fallback gate |
| N-04-C07 | Switch, reason and actor audited | `audit_logs` |
| N-04-C08 | Booking status and session result unchanged | D-06-C09 |
| N-04-C09 | Accepted extension, capacity protection and buffer kept | Reservation kept until `effective_ends_at` (Database §6.5) |
| N-04-C10 | Original booking end kept | Respected |
| N-04-C11 | Partial failure, concurrency, reschedule and cancel tested | VER-BE-23 to 25, VER-FI-06 |
| N-04-C12 | No change to `bookings`; no new table | Respected: the fallback uses no new table. `rtc_settings` (C-01) is unrelated to the fallback and does not affect it |

### N-05 — LiveKit credentials strategy (Option A modified)

One LiveKit key pair per environment, with Laravel, LiveKit and agent secrets separated by purpose.

| Condition | Text | Design |
|---|---|---|
| N-05-C01 | One LiveKit key pair per environment | Threat T-06 |
| N-05-C02 | Different keys for development, test and production | Threat T-06 |
| N-05-C03 | `APP_KEY` independent of LiveKit keys | Threat T-06 |
| N-05-C04 | Separate deadline-signing key | `DeadlineRecord` |
| N-05-C05 | LiveKit keys only for the services that need them | LiveKit, ANIS, agent |
| N-05-C06 | LiveKit admin interfaces never exposed to the Internet | LB-01 |
| N-05-C07 | No raw secret in Git, the database or logs | D-06-C05 |
| N-05-C08 | No admin key sent to the browser | Contracts §3.2: connect-only participant token |
| N-05-C09 | Secret files protected by OS permissions | Infrastructure §7 |
| N-05-C10 | Rotation and leak-response plan | Threat §6 |
| N-05-C11 | Participant tokens, permissions and lifetimes verified | VER-UN-04, VER-BE-26 |
| N-05-C12 | Earlier security risks not closed without independent verification | Respected |
| N-05-C13 | Relation between D-10-C03 and RTC-DEC-17 clarified | §2B below |
| N-05-C14 | No security broker or new dependency without separate approval | Respected |

### N-06 — Infrastructure and TURN/TLS strategy (Option A modified v2)

| Condition | Text |
|---|---|
| N-06-C01 | Dedicated association server in Saudi Arabia |
| N-06-C02 | Start with one fixed public IPv4 |
| N-06-C03 | The provider must be able to add a second IP |
| N-06-C04 | HTTPS/WSS on 443 |
| N-06-C05 | TURN/TLS on 5349 initially |
| N-06-C06 | Sub-domains and trusted TLS certificates per D-04 |
| N-06-C07 | DNS only for RTC and TURN |
| N-06-C08 | No administration interface or database exposed |
| N-06-C09 | Real connection test between beneficiary and provider **inside Saudi Arabia** over independent networks |
| N-06-C10 | TURN test with UDP blocked, verifying relay use, focusing on Saudi networks |
| N-06-C11 | Reconnection test on network loss |
| N-06-C12 | No extra IP or server without results that justify it and owner approval |
| N-06-C13 | No purchase, DNS or firewall change during RTC-05 |
| N-06-C14 | Network and security launch blockers kept until operational verification |
| N-06-C15 | Ports, connection requirements and a migration plan to TURN/TLS on 443 documented |
| N-06-C16 | Access by the development team from Palestine tested separately (development, maintenance, demo) |
| N-06-C17 | Technical access from outside Saudi Arabia restricted by permissions, privacy and security requirements |
| N-06-C18 | All documents and test plans updated to drop the assumption that beneficiaries are in Palestine |

**Instruction:** TURN/TLS on 443 with one IP is not to be treated as impossible. Answered in [ANIS-RTC-005 §9](ANIS-RTC-005.md).

**Design:** [Infrastructure](ANIS-RTC-005-INFRASTRUCTURE.md) §5 and §6; [Verification](ANIS-RTC-005-VERIFICATION.md) §3.7.

### N-07 — Central documentation registration (Option A)

| Condition | Text | RTC-05 status |
|---|---|---|
| N-07-C01 | Formal registration only after the owner accepts the stage | **Prepared, not applied:** proposed entries in the [completion report](RTC-05-COMPLETION-REPORT.md) appendix. **Applied 2026-12-10** after the final acceptance: DR-29 (§4A) |
| N-07-C02 | D-01 to D-14 and N-01 to N-07 included | Proposal includes them |
| N-07-C03 | Earlier decision history kept | Respected |
| N-07-C04 | DOC-POL-08 respected | Generated documents changed only through the generator |
| N-07-C05 | Versions, statuses and references updated | At registration. **Done 2026-12-10** (§4A) |
| N-07-C06 | Links, indexes and traceability checked | Done for this revision (report §5) |
| N-07-C07 | Architecture approval does not close any launch blocker | Respected |
| N-07-C08 | FAIL, PARTIAL and open risks kept | Respected |
| N-07-C09 | No commit, push or merge without separate approval | Respected |
| N-07-C10 | RTC-06 does not start before RTC-05 acceptance and an implementation authorization | Respected |

## 2B. Clarifications recorded with N-01 to N-07

### Geographic scope (owner clarification, 2026-12-10)
- The association, the platform administration, all beneficiaries, all providers and all services are **inside Saudi Arabia**.
- Hosting, the database, RTC and TURN are inside Saudi Arabia.
- The PalGoals development team works **from Palestine**.

**Consequences:**
1. The primary operating scenario is **Saudi Arabia ↔ Saudi Arabia**.
2. Palestine ↔ Saudi Arabia covers development, technical support and authorized demos only.
3. Connection-quality tests focus on the target Saudi networks.
4. Developer tests from Palestine are a separate track and never replace tests with users inside Saudi Arabia.
5. Developers are not assumed to be authorized to access real beneficiary data.
6. Legal requirements on technical access from outside Saudi Arabia, data transfer and processing are kept.
7. D-03 and the pending legal and administrative approvals are kept.
8. No real data in development or the current demo.
9. Parties and servers being in Saudi Arabia does **not** prove that every network and data path stays inside it. Carrier routing, CDN, DNS, certificate authorities, operating-system updates and remote support can cross borders.

**What was corrected:**
- Earlier statements that assumed beneficiaries or session participants in Palestine were corrected in each document. The Readiness Review carries a correction note; its original text is kept as history.
- Owner decision texts (e.g. D-11) are kept verbatim, with a correction note.

### D-10-C03 and RTC-DEC-17 (N-05-C13)
- **RTC-DEC-17** concerns the **LiveKit API key pair**: one pair (per environment, N-05-C01).
- **D-10-C03** concerns **secrets by purpose**:
  - Laravel `APP_KEY`;
  - the LiveKit pair;
  - the agent's deadline-signing key;
  - database credentials.
- These are different secrets held in different files with different owners.
- The LiveKit pair is readable only by LiveKit, ANIS and the agent, which all need the API.
- The two decisions are therefore consistent.
- **Residual risk:** whoever holds the pair has full LiveKit API control. Recorded in Threat T-06.

## 2C. C-01 — Central setting storage (Option B modified; 2026-12-10)

Source: «ANIS — RTC-05 Targeted Final Revision — C-01 Authorization». It answers conflict C-01 of [ANIS-RTC-005 v0.2.0 §15](ANIS-RTC-005.md).

**Decision:**
- A fourth, independent and limited table for the RTC setting.
- `audit_logs` is not used as the source of operational state.
- The earlier table-count constraints are amended **for this exception only**.
- `bookings` is not changed, and no implementation starts.

**Approved decisions now: 22** (D-01 to D-14, N-01 to N-07, C-01).

| Condition | Text | Design |
|---|---|---|
| C-01-C01 | A fourth independent table for RTC settings only | `rtc_settings`, one row, one setting (Database §3.4) |
| C-01-C02 | No change to the `bookings` structure | Respected; the pin stays a generation row |
| C-01-C03 | Amend N-01-C04 and related table-count constraints for this exception only | D-06 note (§2); N-01-C04, N-02-C09 and N-04-C12 rows (§2A). Historical texts kept |
| C-01-C04 | `RTC_ENABLED` stays an independent technical switch | Not stored in the table; while it is false the table is not read (ANIS-RTC-005 §6.3) |
| C-01-C05 | Only authorized administration changes the setting | R12, active administrator, proposed gate `manage-meeting-channel` |
| C-01-C06 | Every change recorded in `audit_logs` | Action `meeting_channel_changed`, `{from, to}`, reason, actor |
| C-01-C07 | `audit_logs` is not the source of operational state | The value is read only from `rtc_settings`; history is for display (Contracts §3.7; VER-BE-30) |
| C-01-C08 | Setting change and audit row in one suitable atomic transaction | One transaction under the row's exclusive lock (Database §3.4) |
| C-01-C09 | Concurrency between a setting change and booking confirmations handled | Shared versus exclusive lock on the setting row, lock step 6a (Database §5) |
| C-01-C10 | Existing bookings not converted automatically | Resolution reads the pin, never the setting (ANIS-RTC-005 §6.3) |
| C-01-C11 | LNK is the safe default before activation; no new provisioning when the setting cannot be read, without converting pinned bookings | Initial row `link`; unreadable → `link` with alert; database error → rollback (Database §3.4) |
| C-01-C12 | No LiveKit keys or secrets in the settings table | One value column only (Database §3.4; Threat T-21) |
| C-01-C13 | No dependency and no general settings system outside the scope | No package; no key-value table |
| C-01-C14 | Concurrency, authorization, audit and rollback tested on SQLite and MariaDB during implementation | VER-BE-28 to 30, VER-DB-07, VER-DB-09 |
| C-01-C15 | No migration or code before RTC-06 is authorized | Respected: documents only |

**Tables approved after C-01:** `booking_rtc_sessions`, `rtc_join_grants`, `rtc_session_events`, `rtc_settings`. The name `rtc_settings` was proposed by the owner and checked against the existing naming (`whatsapp_settings`).

## 2D. CT-01 — Admission across host names (Option B; 2026-12-11; approved limited change)

**Source:** owner message «ANIS — CT-01 Approval & RTC-06 Group 3 Continuation» (2026-12-11). It settles the open contract item CT-01 ([Contracts §7](ANIS-RTC-005-CONTRACTS.md)), raised in RTC-06 group 2.

**Decision:** a secure one-time exchange code that results in an admission cookie for the RTC host only. This is a **limited architectural change** to Contracts §3.2 (R3 no longer sets the cookie) and adds route R13 (§3.2A). It adds no decision on tables, dependencies, DNS or names; the count of approved decisions stays 22 plus this change, recorded as **CT-01** and not renumbered. All earlier texts stay as they were.

| Condition | Text (summary) | Implementation (RTC-06 group 3) |
|---|---|---|
| CT-01-C01 | Cryptographically secure random value, ≥ 256 bits | `random_bytes(32)`, base64url, 43 characters (`RtcGrantSecrets::random`) |
| CT-01-C02 | Valid ≤ 30 s, single use | `exchange_seconds` = 30 from `issued_at`; `410 expired` after |
| CT-01-C03 | Atomic consumption | Conditional `UPDATE … WHERE admission_hash = <expected>` under the grant row lock; one row or refusal. MariaDB race test with three processes |
| CT-01-C04 | Bound to grant, generation, identity and browser session; binding verified at exchange | Keyed hash of code, nonce hash, generation id, identity and session hash; the nonce is checked at R13; the session is re-proven at R4. Limit stated in Contracts §3.2A |
| CT-01-C05 | Eligibility re-checked at exchange | Role re-derived under the lock order; generation and channel re-read |
| CT-01-C06 | Hash stored, not the value | `rtc_join_grants.admission_hash` holds the keyed exchange hash, then sha256 of the cookie |
| CT-01-C07 | POST only; not in URL or logs; no-cache | JSON body only; `Cache-Control: no-store, private`; refusals log the code name only |
| CT-01-C08 | Secure, HttpOnly, SameSite=Strict, no Domain, suitable expiry and Path | `Path=/rtc`, expiry effective end + 15 min, no `Domain` |
| CT-01-C09 | CORS for the exact ANIS origin; Origin checked; no wildcard | Exact string comparison; `Vary: Origin`; other origins get `403` without CORS headers |
| CT-01-C10 | Codes and grants revoked when eligibility or generation changes | Existing revocation in RtcProvisioner; an unconsumed code dies with its grant |
| CT-01-C11 | Four tables; no new dependency | Existing `admission_hash` and `browser_session_hash` columns; no package |
| CT-01-C12 | Tests: expiry, reuse, concurrency, origins, eligibility change | `RtcJoinFlowTest` (SQLite) and `RtcConcurrencyTest` (MariaDB) |
| CT-01-C13 | Configurable ANIS, RTC and TURN host names, same registered domain; no final names; no DNS change | `RTC_HOST_ANIS`, `RTC_HOST_RTC`, `RTC_HOST_TURN`; distinct names under one parent, otherwise `404` |
| CT-01-C14 | REPLAY-02, SPK-17 and SPK-15 stay open | Unchanged; they need the real media server |

**Approval status:** approved by the owner 2026-12-11. It does not close any verification criterion; the media path and Caddy forwarding are unverified until a real LiveKit and Caddy run.

## 3. Decisions changed from the Readiness Review recommendation

| Decision | Readiness Review recommendation | Owner decision | Effect |
|---|---|---|---|
| D-02 | Check Oracle Always Free in Jeddah first | Option D: association-owned server in Saudi Arabia; no provider adopted automatically | Oracle and the shared server are dropped; the server is now an association deliverable on the critical path |
| D-07 | Per-booking enablement by an administrator | Automatic provisioning by central setting | More backend work (eligibility-derived provisioning, cut-off for existing bookings, channel resolution); RTC-DEC-01 revised |
| D-09 | Check at request time and warn the administrator | Reserve capacity; block conflicting bookings, including exceptional ones | Change to the engine's occupancy query and extension locking (ANIS-RTC-005-DATABASE §6) |
| D-11 | Defer RTC-OUT-10 and advanced monitoring | Also defer screen sharing and the full matrix; add device selection, device check and an Internet test before the demo | Smaller frontend for the demo; Internet test is mandatory |

D-01, D-03 to D-06, D-08, D-10, D-12, D-13 and D-14 follow the recommendation, with conditions added by the owner.

| Decision | ANIS-RTC-005 v0.1.0 recommendation | Owner decision | Effect |
|---|---|---|---|
| N-01 | Option A: configuration only, no admin screen | Option C: hybrid (kill switch + admin-panel setting) | Admin screen, audit and a durable store are needed. The existing settings system does not fit (conflict **C-01**, ANIS-RTC-005 §6.2) |
| N-02 | Cut-off by `confirmed_at` against one activation time, plus existing links | Option B modified: confirmation time and existing link, with per-booking pinning and concurrency handling | A single activation time cannot survive repeated toggling, so the channel is **pinned per booking at confirmation** (ANIS-RTC-005 §6.3) |
| N-03 | Full buffer after the extended end | Option C: the engine's existing policy applies after the extended end; no RTC value | Same mechanics; the engine stays the source of truth |
| N-04 | Booking stays on LNK for life | Option A modified: plus extension and capacity kept, verified termination, audit | LNK visibility until the effective end (ANIS-RTC-005 §11) |
| N-05 | One pair, separate deadline key | Option A modified: one pair **per environment**, plus conditions | Rotation plan and residual-risk record |
| N-06 | TURN/TLS 5349 first, decide later | Option A modified v2: one IPv4, 5349, a second IP must be possible, Saudi network tests, Palestine developer track | Test plan refocused on Saudi networks |
| N-07 | Register after acceptance | Option A | Entries prepared, not applied (v0.2.1). **Applied 2026-12-10** (DR-29) |
| C-01 (v0.2.0 §15) | Option A: latest `audit_logs` row as the value | Option B modified: fourth table `rtc_settings`; `audit_logs` records only | One more small migration and model; no audit-log-as-state risk; lock on the setting row instead of an `operation_locks` row |

## 4. Owner approvals versus external approvals

| Item | Owner | Association | Legal or privacy |
|---|---|---|---|
| D-01 to D-14 | Approved 2026-12-10 | — | — |
| ANIS-CR-004 (scope expansion) | Proposed | **Pending** | — |
| AQ-RTC-01 to 13 (including AQ-RTC-02, now automatic provisioning) | — | **Pending** | — |
| Server provision and funding (D-02) | Decided in principle | **Pending** | — |
| External demo with synthetic data (D-03) | Planning allowed | **Pending** | **Pending** (cross-border processing) |
| LQ-RTC-01 to 07 | — | — | **Pending** |
| Final sub-domain names (D-04) | Pending separate approval | Pending (association domains) | — |
| RTC activation (`RTC_ENABLED=true`) | Not approved | Pending | Pending |
| N-01 to N-07 | Approved 2026-12-10 | — | — |
| C-01 | Approved 2026-12-10 | — | — |
| Second public IP (N-06-C12) | Only after test results justify it | Provider capability required (N-06-C03) | — |
| Technical access from outside Saudi Arabia (development team in Palestine; N-06-C17) | Restricted by design | **Pending** | **Pending** (part of the cross-border review) |
| Formal registration in DOCUMENT-REGISTER (N-07) | After RTC-05 acceptance. **Done 2026-12-10** (DR-29) | — | — |
| RTC-05 final acceptance (architecture and design) | **Accepted 2026-12-10** (§4A) | — | — |
| Local commit of RTC-05 documents | Pending separate approval | — | — |
| RTC-06 start | Not authorized at RTC-05 acceptance; authorized later by the owner | — | — |
| RTC-06 final acceptance (backend) | **Accepted 2026-12-11 with documented limitations** (§4B) | — | — |
| Amendment V04-A1 to RTC05-V04 | **Approved 2026-12-11** (§4B) | — | — |
| RTC-07 start | Not authorized: after review of the RTC-06 closure report and approval of the F1 plan | — | — |

## 4A. Final acceptance of RTC-05 (owner, 2026-12-10)
**Source:** owner message «ANIS — RTC-05 Official Documentation Registration Authorization» (2026-12-10).

**Status: RTC-05 — Completed — Owner Accepted (Architecture & Design).**

The acceptance covers:
- the core decisions D-01 to D-14, the additional decisions N-01 to N-07 and the corrective decision C-01 (22 decisions);
- the four approved tables: `booking_rtc_sessions`, `rtc_join_grants`, `rtc_session_events`, `rtc_settings`;
- observations O-04 and O-05 ([completion report](RTC-05-COMPLETION-REPORT.md), Part One);
- verification conditions RTC05-V01 to V04 ([verification plan](ANIS-RTC-005-VERIFICATION.md) §4A), as future requirements for RTC-06 acceptance, not results;
- the estimate of 33–48 person-days, as a non-binding planning reference.

**It does not mean:** security, operational or production readiness; association approval of ANIS-CR-004; legal review; RTC activation; authorization to start RTC-06 or RTC-07; a commit. LB-01 to LB-10, F-01 to F-03, REPLAY-02 (FAIL), SPK-17 (FAIL), SPK-15 (PARTIAL), the incomplete dependency and security reviews, Linux and Internet operational verification, and the independent LNK requirements all stay open.

**Registration (N-07):** applied the same day as DR-29 in [DOCUMENT-REGISTER](../../00-governance/DOCUMENT-REGISTER.md), with the pointer note in [DECISION-LOG §10.17](../../00-governance/DECISION-LOG.md). The acceptance adds no decision ID; the count stays 22.

## 4B. Final acceptance of RTC-06 (owner, 2026-12-11)
**Status: RTC-06 — Completed — Accepted with Documented Limitations** (backend only).

Accepted results ([verification plan](ANIS-RTC-005-VERIFICATION.md) §4F):
- RTC05-V01 and V03 (accepted at group 5); RTC05-V02 **PASS**.
- RTC05-V04 **closed under amendment V04-A1**:
  - C03 **PARTIAL — Accepted Limitation**: the check runs before any drop, and the rollback as a whole is not atomic. Option B approved, Option A (`RENAME TABLE`) rejected. Conditions for a safe rollback, recovery per failure point and the limits of the evidence are recorded in §4F.
  - C07 to C09 **N/A for this release**.
  - C11 **PASS** on SQLite and MariaDB.
  - C12 met under V04-A1.
- RTC06-FA-01 (fixed, with its regression test), VER-DB-01 and VER-DB-11.
- The full MariaDB run on the final tree: 2053 tests, 2041 passed, 12 skipped (documented), 0 failed.
- IT-01 to IT-05 against real local LiveKit on the final tree (5 passed), within the limits of §4E.

**Amendment V04-A1 (approved 2026-12-11).** The original texts of C07 to C09 and C12 are kept unchanged in §4F.
- There is no exceptional rollback in this release, and the guard cannot be bypassed.
- C07 to C09 are not applicable to this release.
- C07 to C09 stay mandatory for any future exceptional rollback path, which needs its own decision and prior approval.
- C12 is evaluated over C01 to C06, C10 and C11, with C03 as an accepted limitation.

**Still open:**
- **Mandatory for RTC-07 F1 acceptance:** CT-01-C04 (binding to the original browser session) and media withheld before R4 from a real client.
- **Unchanged:** every other launch and production requirement: LB-01 to LB-10, VER-LNX, VER-NET, VER-FI, VER-BR and VER-FE, the load test, security acceptance (RTC-10), REPLAY-02 and SPK-17 (FAIL), and SPK-15 (PARTIAL), plus association and legal approvals.

**It does not mean:** operational, security or production acceptance, or RTC activation (`RTC_ENABLED` stays false). It does not authorize starting RTC-07.

## 5. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version: D-01 to D-14 with all conditions; changed decisions; approval separation; D-13 execution record |
| 0.2.0 | 2026-12-10 | N-01 to N-07 with all conditions (§2A); geographic scope clarification and the D-10-C03 / RTC-DEC-17 relation (§2B); D-11 correction note; conflict C-01 referenced; approvals table extended |
| 0.2.1 | 2026-12-10 | C-01 decided, Option B modified, with C-01-C01 to C15 (§2C); amendment notes on D-06, N-01-C03, N-01-C04, N-01-C05, N-02-C08, N-02-C09 and N-04-C12, with the original texts kept; changed-decision and approvals rows. 22 decisions |
| 0.2.2 | 2026-12-10 | Final acceptance recorded (§4A): RTC-05 — Completed — Owner Accepted (Architecture & Design); RTC05-V01 to V04 referenced; N-07-C01, C05 and the N-07 rows marked applied (DR-29); approvals rows for acceptance, commit and RTC-06. No decision text changed |
| 0.3.0 | 2026-12-11 | CT-01 recorded as an owner-approved limited change, option B, with CT-01-C01 to C14 (§2D). No earlier decision text changed |
| 0.4.0 | 2026-12-11 | §4B: RTC-06 final acceptance (Completed — Accepted with Documented Limitations), amendment V04-A1 and the C03 accepted limitation; approvals rows for RTC-06, V04-A1 and RTC-07. No earlier decision text changed |
