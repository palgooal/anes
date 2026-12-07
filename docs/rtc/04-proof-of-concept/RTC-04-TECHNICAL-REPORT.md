# ANIS-RTC — RTC-04 Proof of Concept: Consolidated Technical Report

| Field | Value |
|---|---|
| Document | RTC-04 PoC Consolidated Technical Report (no formal document ID assigned) |
| Version | 0.3 (2026-12-07: security remediation, §5.10; results, questions, open items and recommendation updated) |
| Status | **PoC Verification Partial — Specific Limitations Remain.** Pending owner review. Technical experiment result only |
| Date | 2026-12-07 (first issue 2026-12-06) |
| Candidate | LiveKit OSS 1.13.11 (self-hosted, local), livekit-client 2.26.2 |
| Related | [Setup guide](RTC-04-POC-SETUP-GUIDE.md); [Test matrix](RTC-04-TEST-MATRIX.md); [security remediation report](RTC-04-SECURITY-REMEDIATION-REPORT.md); [ANIS-RTC-002](../03-technology/ANIS-RTC-002-Technology-Infrastructure-Cost-Study.md); [ANIS-RTC-003](../02-privacy-security/ANIS-RTC-003-Privacy-Security-Study.md) |

## 1. What this report is and is not
It reports an isolated local experiment with synthetic identities on one workstation over loopback.

It is **not**: a production implementation, a pilot, a selection of the production hosting model, a data-residency decision, a legal or privacy approval, an association approval, a financial approval, or evidence about LiveKit Cloud, mobile devices, or real networks.

Five things must be kept apart:

| Subject | What the PoC shows |
|---|---|
| LiveKit OSS as a product | Behaviour of release 1.13.11 in the tested situations |
| This PoC harness | A throwaway Laravel project; none of its code is proposed for ANIS as is |
| This workstation | One Windows machine, loopback, synthetic media, no TLS, no TURN |
| A future production design | Not built. Requirements for it follow from the findings in §5 |
| LiveKit Cloud | Not tested |

## 2. Governance reading
CR-004 §13 lists «RTC-04 — Proof of concept, only after approval». The RTC-01 register lists AQ-RTC-01 (association decision before any RTC implementation or pilot) and AQ-RTC-10 (before PoC spending). The owner authorized this stage on 2026-12-06 as a zero-cost, local, synthetic-data experiment. It was executed on that reading: no implementation in ANIS, no pilot, no real participant, no spending. **AQ-RTC-01 and AQ-RTC-10 remain open** and continue to block implementation, pilots and spending. If the owner reads CR-004 as requiring association approval before even a local experiment, that should be recorded as a correction to this report.

## 3. Compliance with the authorization
| Condition | Outcome |
|---|---|
| PoC outside the ANIS tree, own dependencies, configuration and credentials | Met: `F:\ANIS-RTC-04-POC` |
| No change to ANIS application code, migrations, auth, dependencies, `.env`, LNK | Met: no file outside `docs/` touched |
| No ANIS database, sessions, accounts, bookings, WhatsApp or production secrets | Met |
| ANIS-DEV-DEC-010 (no Livewire, Alpine, Vue, React, Inertia, Reverb, Pusher, extra signalling) | Met in the harness as well |
| Synthetic identities only; no real personal data | Met |
| No external account, purchase, subscription or server | Met; expenditure 0 |
| Loopback; no tunnel; not exposed publicly | Met for HTTP, WebSocket and UDP. **Exception recorded:** the LiveKit TCP media listener is on all interfaces (§5.4) |
| No global installs, Windows features, firewall or security changes | Met |
| No tokens, secrets, real data or recordings in evidence | Met; evidence scanned |
| No commit for RTC-04, no push, no deployment | Met |

## 4. Results in brief
**After the security remediation (2026-12-07): 103 automated tests — 92 PASS, 9 PARTIAL, 2 FAIL.** The earlier 74, re-run unchanged: 67 PASS, 6 PARTIAL, 1 FAIL. The 29 new tests: 25 PASS, 3 PARTIAL, 1 FAIL. Detail: [security remediation report](RTC-04-SECURITY-REMEDIATION-REPORT.md).

Before the remediation (2026-12-06, history): 74 automated tests: **67 PASS, 5 PARTIAL, 2 FAIL** (first issue: 50 tests, 44 / 4 / 2; those 50 are unchanged after the session-extension work). 4 human checks and 10 environment items NOT RUN. Detail: test matrix; session extension: [addendum](RTC-04-SESSION-EXTENSION-ADDENDUM.md).

What worked, in Chrome and Edge: two-way audio; two-way video; mute and camera toggle; audio continuing with the camera off; clean leave with devices released; clear Arabic messages for permission denial, removal, room end and displacement; RTL layout at four viewport sizes; keyboard operation.

What the media server enforced by itself: the two-participant limit, including simultaneous joins; audio-only rooms, including attempts that bypass the SDK's local check; one connection per identity.

## 5. Findings that shape a production design

### 5.1 Tokens cannot be withdrawn individually (POC-SEC-04 — PARTIAL)
A LiveKit token is a signed statement that the server trusts until it expires. Observed:
- A copied token works from another browser before it expires, and displaces the legitimate participant.
- It still works after the participant is removed, after the application marks it revoked, and after the application issues a new generation, as long as the old room exists.
- The server accepted a token up to about 55 s after its stated expiry and refused it at about 65 s: an effective clock leeway near 60 s.
- A connection already established continues after its token expires.
- The only durable cut-off observed was **deleting the room** (with automatic room creation disabled).

Consequences for design: a token is a bearer credential and must be treated like a password for its lifetime; the lifetime must be as short as the join flow allows and the real window is lifetime + ~60 s; "remove participant" is not "block participant"; blocking a person requires deleting the room and issuing a new room name, or a rule in the application that never issues to that person again plus waiting out the window. This confirms RTC-ST-F01 with measured behaviour.

### 5.2 Automatic room creation must be disabled (POC-SEC-06b — FAIL as shipped by default)
With LiveKit's default setting, an old valid token recreated a deleted room, and the recreated room had no participant limit. With `room.auto_create: false` the same replay was refused (POC-SEC-06, PASS). This setting is mandatory, and a production deployment needs a check that fails loudly if it is ever enabled.

### 5.3 Ending a session on time depends on a process that can fail (POC-SEC-10 — FAIL)
LiveKit has no knowledge of the booking's end time. When the harness and its termination process were stopped, media continued at least 20 s past the end and would have continued until someone left. After restart, the room was terminated within about 1 s and the deletion was verified. An unreachable server API was correctly not recorded as a successful termination.

Consequences: the termination process is a safety-critical component. It needs its own supervision and alerting, a second independent path (for example LiveKit's own room time limits where they exist, set at creation as an upper bound), reconciliation on start-up, and "terminated" recorded only after the server confirms. This confirms RTC-ST-F03.

### 5.4 Network exposure of the media listener (POC-SEC-12 — PARTIAL)
This release cannot bind its TCP media listener to loopback, and Chrome needed that listener on this machine. It advertised 127.0.0.1 only, and the Windows firewall has no allow rule for it, but reachability from another device was not tested. For the PoC this is a recorded limitation. For production it is a normal firewall-design item. The same test showed an extra host contacted from the test browser; it is injected by the workstation's antivirus product, not by the PoC page, and is a property of this machine.

### 5.5 Duplicate identity: newest wins (POC-SEC-03 — PASS, policy open)
A second join with the same identity closes the first connection with a clear message. Combined with §5.1, a stolen token therefore ejects the real participant. Whether "newest wins" is the wanted policy is OQ-RTC-04 and remains an owner decision; the alternative ("first wins") would have to be built in the application before issuing a token.

### 5.6 Hidden and administrative capabilities (POC-SEC-08 — PASS for the harness)
The harness issues no hidden, admin or recording grant, and the API secret never reaches the browser. LiveKit does support such grants, so the protection is entirely custody of the API secret plus the absence of any code path that issues them. This confirms RTC-ST-F05: a production design needs secret custody, rotation, and a server-side check that lists participants and flags any that the application did not issue.

### 5.7 Single node
A restart loses all rooms. Clients reconnected about 15 s after a restart only because automatic room creation was enabled for that run; with it disabled (the required setting) the application must recreate rooms. High availability was not tested.

### 5.8 Controlled session extension (RTC-DEC-07, revision of 2026-12-06)
The owner-approved extension policy was built and verified in the PoC (19 tests, all PASS; [addendum](RTC-04-SESSION-EXTENSION-ADDENDUM.md)). The design that worked: the scheduled end is never changed; a separate effective end is the only value any check reads; one conditional update applies the extension; the termination process and administrative termination claim the room before acting, so an extension and a termination cannot both succeed. Extending needed no change on the media server: the room, the connections and the tokens stay as they are.

What the PoC does **not** show: the provider's authenticated identity, and conflict detection against real bookings and availability. Both were simulated. They are the substance of the future booking-engine integration.

Extension makes §5.3 more important, not less: the effective end is enforced only by the termination process.

### 5.9 Owner manual findings of 2026-12-06
Two interface defects were confirmed and fixed (join button active and countdown frozen after administrative termination). "A removed participant could rejoin" was a temporary removal working as built; an explicit revocation action was added and verified, with the token-replay limit of §5.1 still open. Unplugging the Internet could not interrupt a loopback session; a controlled freeze of the media server was run instead and both clients recovered. Audible audio and a second physical device remain unverified.

### 5.10 Security remediation of 2026-12-07
Sections 5.1 to 5.3 describe the behaviour as first found and are kept as history. The remediation and its verification are in the [security remediation report](RTC-04-SECURITY-REMEDIATION-REPORT.md). In short:

| Finding | State after remediation |
|---|---|
| §5.1 Tokens cannot be withdrawn (POC-SEC-04, KICK-02) | The token no longer carries media permission. The application authorizes each connection after it is made and removes any connection it did not authorize within 5 s. A replayed, revoked, earlier-generation or expired token gives no audio or video. **Still open:** a replay displaces the connected participant for a few seconds, because LiveKit always lets the newest connection of an identity win |
| §5.2 Automatic room creation (POC-SEC-06b) | Off, and the running configuration is probed; an unsafe configuration blocks session creation and token issue and raises an alert |
| §5.3 Termination depends on one process (POC-SEC-10) | Three server-side paths in separate processes enforce the effective end, with heartbeats, alerts, verified deletion and reconciliation. **Still open:** with every application process down, or the media-server API unreachable, a client that ignores the end time keeps its media until recovery |

## 6. Evaluation questions
| # | Question | Answer from the PoC |
|---|---|---|
| 1 | Can two browsers hold an audio session through local LiveKit OSS? | Yes, by automated verification in Chrome and Edge. Human listening pending |
| 2 | And a video session? | Yes, same basis. Human viewing pending |
| 3 | Can Laravel issue scoped short-lived tokens without the secret reaching the browser? | Yes |
| 4 | Is the two-participant limit enforced by the media server? | Yes, including simultaneous joins (six repetitions, single node) |
| 5 | Is audio-only enforced by the media server? | Yes, including with the SDK's local check bypassed |
| 6 | Can the application remove a participant and end a room, and verify it? | Yes: ≈0.4 s locally. Removal does not block rejoin with the same token |
| 7 | Is a replayed token refused? | By the media server: only after room deletion or after expiry + ~60 s. **Since 2026-12-07:** a replayed token gets no media and is removed within about 5 s, but can briefly displace the connected participant |
| 8 | Is the session ended at its authorized end? | **Since 2026-12-07:** yes while at least one of three application enforcement paths runs and can reach the media-server API (100 to 787 ms after the deadline locally). **Not** when all are down |
| 9 | Are webhooks authentic, idempotent and reconcilable? | Yes |
| 10 | Does the interface work in Arabic RTL on phone-sized and desktop viewports with the approved stack? | Yes by emulation. No physical device |
| 11 | Does it stay on the local machine? | Application traffic yes; one listener limitation (§5.4) |
| 12 | What does it say about capacity and quality? | Nothing usable for production: loopback, synthetic media, one machine |

## 7. Technology gates (ANIS-RTC-002 §14)
The PoC gives **local, partial** evidence for the gates on participant limit, media-type enforcement, forced removal and termination, webhook integrity, token scoping, and absence of hidden privileges. It gives **no** evidence for gates on data location, TURN and restrictive networks, TLS, mobile browsers, availability, capacity, cost, or provider contracts. No gate is declared closed by this report; gate status stays as recorded in ANIS-RTC-002 until the owner decides.

## 8. Open items
| Item | Type |
|---|---|
| Owner manual demonstration MAN-01 to MAN-04 | Human verification |
| Duplicate-identity policy (OQ-RTC-04) | Owner decision |
| Replay displacing a connected participant (L-1, remediation report §9) | **Unmet mandatory outcome.** Owner decision: accept, or authorize a study of a signalling gateway or another provider |
| No server-side deadline during a total application outage (L-2, L-3) | **Unmet mandatory outcome.** Owner decision on the production enforcement design |
| Join authorization, explicit revocation, layered termination, `auto_create` guard | Built and verified in the PoC; design requirements for any later stage |
| Deferred integration requirements (remediation report §9) | All open: real identities, booking authorization, conflict detection, availability, database concurrency, production database, calendars and reports, devices and browsers, resilience, association and legal approval |
| Physical phones, Safari, Firefox, WhatsApp in-app browser, real networks, TLS, TURN | Needs separate authorization (LAN or hosted test) |
| LiveKit Cloud comparison | Needs separate authorization (external account) |
| Association, legal and financial approvals (AQ-RTC-01, AQ-RTC-10 and others) | Pending; unchanged |

## 9. Recommendation
**Current recommendation (2026-12-07): PoC Verification Partial — Specific Limitations Remain.** Three of the four security findings are remediated as far as the selected media server allows. Two mandatory outcomes remain unmet (replay displacement; no server-side deadline in a total application outage). Final PoC acceptance is not recommended until the owner either accepts each residual risk or authorizes one of the options in the remediation report §9. Production integration has not been started.

The first-issue recommendation below is kept as history.

**Proceed conditionally.** LiveKit OSS met the functional and media-enforcement needs of a two-person audio or video session with the approved ANIS frontend stack, and nothing observed disqualifies it. Three behaviours must be designed around, not assumed away: tokens cannot be withdrawn (§5.1), automatic room creation must be off (§5.2), and timely termination is the application's responsibility (§5.3).

Before any later stage relies on this result:
1. The owner performs the manual demonstration.
2. The owner decides the duplicate-identity policy.
3. A separately authorized test covers what loopback cannot: physical phones, real networks, TLS and TURN.

This recommendation is technical. It does not select a hosting model, and it does not replace the pending association, legal and financial decisions. RTC-05 has not been started.

## 10. Revision history
| Version | Date | Change |
|---|---|---|
| 0.1 | 2026-12-06 | First issue after the isolated PoC run |
| 0.2 | 2026-12-06 | Session extension (§5.8), owner manual findings (§5.9), totals after regression (§4). Recommendation unchanged |
| 0.3 | 2026-12-07 | Security remediation (§5.10); results (§4), questions 7 and 8, open items and recommendation updated; earlier text kept as history |
