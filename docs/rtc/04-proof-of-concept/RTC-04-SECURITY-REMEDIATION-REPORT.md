# ANIS-RTC — RTC-04 Proof of Concept: Security Remediation and Final Verification Report

| Field | Value |
|---|---|
| Document | RTC-04 PoC Security Remediation and Final Verification Report (no formal document ID assigned) |
| Version | 0.4 |
| Date | 2026-12-07 |
| Status | **PoC Verification Partial — Specific Limitations Remain.** Pending owner review. Technical experiment result only |
| Authorization | Owner instruction «ANIS RTC-04 PoC — Security Remediation and Final Verification». It authorizes remediation inside the isolated PoC. It is not final PoC acceptance, production readiness, association approval, or authorization to integrate RTC into the ANIS booking engine |
| Candidate | LiveKit OSS 1.13.11 (self-hosted, local), livekit-client 2.26.2, unchanged. No LiveKit source change, no new dependency, no new SDK |
| Related | [Technical report](RTC-04-TECHNICAL-REPORT.md); [Test matrix](RTC-04-TEST-MATRIX.md); [Session extension addendum](RTC-04-SESSION-EXTENSION-ADDENDUM.md); [Setup guide](RTC-04-POC-SETUP-GUIDE.md) |
| Evidence | Outside the repository: `F:\ANIS-RTC-04-POC\evidence\` (current), `evidence-archive\2026-12-06-before-remediation\` (state before this work), `evidence-archive\2026-12-07-after-remediation\` (copy of the final run with its logs) |

## 1. Summary
Four findings were open: token replay (POC-SEC-04), explicit revocation (KICK-02), termination when the termination process fails (POC-SEC-10), and room creation by participants (POC-SEC-06b).

| Finding | Before | After | In one sentence |
|---|---|---|---|
| POC-SEC-04 token replay | PARTIAL | **PARTIAL** (narrowed) | A replayed token now gives no audio and no video and is removed within about 5 s; it can still interrupt the legitimate participant for 2 to 7 s, because LiveKit always lets the newest connection of an identity replace the older one |
| KICK-02 explicit revocation | PARTIAL | **Remediated in the PoC** (new tests REVOKE-01 to 09: PASS) | Revocation removes the participant, verifies the removal on the media server, and old credentials yield no media and no lasting presence |
| POC-SEC-10 deadline when the termination process fails | FAIL | **PARTIAL** (one failure scenario still FAIL) | The deadline now holds when the termination process, the sentinel or the website fails individually or in pairs; with **every** application process down, clients that ignore the end time keep their media until the application returns (WD-04: FAIL) |
| POC-SEC-06b room creation by participants | FAIL as shipped by default | **Remediated in the PoC** (ROOM-01, ROOM-02: PASS) | Automatic room creation is off, the running configuration is probed, and an unsafe configuration blocks session creation and token issue and raises an alert |

Two mandatory outcomes of the instruction are **not** met: «replay must not displace a legitimate connected participant» (§4) and «prevent indefinite continuation» in the total-outage case (§6). Both are limits of the selected media server, not defects that more PoC code can remove. Options are in §9.

## 2. Reconciliation of the earlier results (instruction §3)
State before this work, from `evidence-archive\2026-12-06-before-remediation\INDEX.json`: **74 automated tests = 67 PASS, 5 PARTIAL, 2 FAIL.** Session-extension tests EXT-01 to EXT-19: 19 PASS. The first-issue suite of 50: 44 PASS, 4 PARTIAL, 2 FAIL. The 24 tests added with the extension work: 23 PASS, 1 PARTIAL (KICK-02). These figures are unchanged history.

| Test | Class before | Finding | Root cause | Guarantee affected | Remediation status |
|---|---|---|---|---|---|
| POC-SEC-04 | PARTIAL | Token replay | **RC-1:** a LiveKit token is a signed bearer credential. The media server cannot withdraw it, accepts it about 60 s past expiry, and lets a new connection with the same identity replace the existing one | Only the authorized person takes part; a participant is not ejected by someone else | Narrowed (§4). Displacement remains |
| KICK-02 | PARTIAL | Explicit revocation | **RC-1** (same). The application refused new tokens, but the earlier token still worked on the media server | A revoked participant cannot return | Remediated in the PoC (§5) |
| POC-SEC-10 | FAIL | Deadline enforcement | **RC-2:** the media server knows no end time for a room, and a connected participant stays connected after its token expires. The deadline existed only in one application process | The session ends at its authorized end | Layered enforcement added (§6). Total-outage case remains |
| POC-SEC-06b | FAIL | Room creation | **RC-3:** LiveKit's default configuration creates a room when a valid token names one that does not exist | Rooms exist only through the authorized lifecycle; a terminated session stays terminated | Remediated in the PoC (§7) |
| POC-SEC-12 | PARTIAL | Media listener on all interfaces | Release cannot bind the TCP media listener to loopback | Loopback-only PoC | Not in scope of this instruction. Unchanged |
| D-NETWORK | PARTIAL | Network change | Browser emulation only | Reconnection on real networks | Not in scope. Unchanged; needs real devices |
| D-SERVER-RESTART | PARTIAL | Media-server restart | Single node loses its rooms | Availability | Not in scope. Unchanged |

Shared tests and root causes: POC-SEC-04 and KICK-02 share RC-1 and are addressed by one mechanism (§4.1). POC-SEC-06b interacts with both: with automatic room creation enabled, an old token would recreate a terminated room, so the §7 guard is a precondition of §4 and §5. POC-SEC-10 has its own cause (RC-2). The two FAIL results were POC-SEC-06b and POC-SEC-10.

## 3. What was changed
All changes are in `F:\ANIS-RTC-04-POC\` (outside the ANIS repository). No ANIS application file was touched.

| Area | File | Change |
|---|---|---|
| Join gating | `harness/app/Poc/JoinGate.php` (new) | One-time join references, activation, verdicts, sweeps, revocation, access audit |
| | `harness/app/Poc/LiveKit.php` | Page tokens carry no subscribe and no publish permission and a join reference; direct probe of the join endpoint; 2 s connect timeout on API calls |
| | `harness/app/Http/Controllers/Poc/SessionController.php` | Token issue is gated; new `activate` action; deadline check on every token and state request |
| | `harness/app/Http/Controllers/Poc/WebhookController.php` | A verified «participant joined» event triggers an immediate check of that connection |
| | `harness/resources/js/session.js`, `views/poc/session.blade.php` | Activation after connect and after each reconnect; automatic return after being displaced, when still authorized; page fallback at the effective end |
| Revocation | `ControlController.php` (`block`, `remove`), `views/poc/control.blade.php` | Explicit revocation with verified removal, kept distinct from temporary removal |
| Deadline | `harness/app/Poc/Enforcer.php` (new) | Single enforcement routine: claim, delete, verify, record, alert; idempotent |
| | `Console/Commands/PocWatchdog.php` (rewritten), `PocSentinel.php` (new) | Two separate operating-system processes use the routine; each records a heartbeat; the sentinel alerts when the other is silent |
| Room creation | `Enforcer::checkAutoCreate`, `ControlController` (`guardCheck`, `guardOverride`, `validateRoom`) | Probe of the running media server; unsafe result blocks session creation and token issue |
| | `ControlController::createRoom` | A new generation closes its predecessor on the media server; `separate_booking` option for load experiments |
| Data | `database/migrations/2026_12_07_000002_add_security_remediation.php` | Tables for join references, access audit, termination log, alerts, flags |
| Scripts | `start-poc.ps1`, `stop-poc.ps1`, `status-poc.ps1` | Start, stop and show the sentinel |
| Tests (new) | `tests/sec2.mjs`, `tests/wd.mjs`, `tests/load.mjs`; `tests/lib.mjs` (two helpers added) | 29 new tests. `av.mjs`, `sec.mjs`, `ops.mjs`, `ext.mjs` are **unchanged** |

Frontend stack unchanged: Blade, Tailwind 4, Vite, vanilla JavaScript, Fetch. Formatter (Pint) passes on the harness.

## 4. POC-SEC-04 — token replay
### 4.1 Mechanism
Short lifetime and one-time issue were already in place and are, as the instruction says, not sufficient. The added control moves the authorization for **media** out of the token:

1. The token the page receives allows a connection that can neither hear, see nor publish. It carries a one-time join reference.
2. After connecting, the page asks the application to authorize **this connection**. The application checks: the reference is the latest issued for that participant, it belongs to the same application session, the participant is not revoked, the room is active, the server clock is inside the session, and the media server reports a participant with exactly that connection identifier and that reference. Only then does it grant permissions through the media-server API, and it confirms the grant.
3. Any connection that is not authorized within 5 s is removed. Three independent triggers do this: the media server's own «participant joined» event, the termination process and the sentinel.
4. A page that is displaced while its own join is still the authorized one reconnects by itself (at most four times in two minutes).

Nothing here relies on an unsupported LiveKit capability: it uses per-participant permission updates, participant removal and room deletion.

### 4.2 Results, tested directly against the media server
| Situation (instruction §4) | Test | Result |
|---|---|---|
| Application-level join authorization | REPLAY-01, REVOKE-04 | A reference from another application session is refused («wrong session»); a superseded or revoked reference is refused |
| Token replay from another browser while the owner is connected | REPLAY-01 (5 repetitions) | PASS: the replaying connection had no subscribe and no publish permission, received 0 tracks, and its publish attempt was refused by the media server; removed within the 5 s limit |
| Active participant replacement | REPLAY-02 (5 repetitions) | **PARTIAL: the legitimate participant was displaced in 5 of 5.** It returned automatically in 5 of 5 and was re-authorized. Interruption of its session: 2.3 to 3.0 s in the final run (median 2.6 s); 3.8 to 6.9 s in an earlier run (median 4.3 s) |
| Replay after temporary removal | REPLAY-03 | PASS: no media, removed |
| Earlier-generation token against a later generation | REPLAY-04 | PASS: refused, «requested room does not exist». The earlier room no longer exists on the media server and the token names only that room |
| Previously issued token after room termination | REPLAY-04 | PASS: refused; room not recreated; direct probe of the join endpoint returns 404 |
| Expired token | REPLAY-04 | PASS: up to about 50 s after expiry the media server still accepts the connection, **without media**, and it is removed; from about 70 s it is refused («invalid authorization token») |
| Legitimate reconnection | REPLAY-05 | PASS: signalling reconnect 2.3 s; full reconnect with a new connection identifier 2.3 s, re-authorized; rejoin after page reload |
| Duplicate identities | POC-SEC-03, D-DUPTAB (unchanged) | PASS: one connection per identity; newest replaces oldest |
| Access after revocation | REVOKE-02, REVOKE-03 | PASS (§5) |
| Token signed with the API secret but unknown to the application | GATE-01 (5 repetitions) | **PARTIAL:** removed after 53 to 1,297 ms (median 118 ms), but such a token carries its own permissions and exchanged media during that time. It requires the API secret |
| Credentials in logs and evidence | LOG-01 | PASS: 53 files scanned; 0 token-shaped strings, 0 access-token parameters, 0 secret values |

The earlier test POC-SEC-04 was re-run unchanged and stays **PARTIAL**. It counts a replay as «accepted» when the media server accepts the connection; it does not look at permissions or at what happens five seconds later. Its result is kept as it is.

### 4.3 What is achieved and what is not
| Required outcome | Status |
|---|---|
| Unauthorized replay gives no session media | **Achieved** for every token the application issued |
| Replay must not displace a legitimate connected participant | **Not achieved.** Interruption bounded and self-healing, not prevented |
| A previously issued token must not reopen a terminated session | **Achieved** (with §7) |
| An earlier-generation token must not authorize a later generation | **Achieved** |
| Legitimate reconnection supported | **Achieved** |
| Credentials and tokens never in logs or evidence | **Achieved** |

Residual exposure:
- **Displacement.** Whoever obtains a participant's token within its validity (60 s lifetime plus about 60 s server tolerance) can interrupt that participant for a few seconds per attempt, and can repeat it while the token is valid. They get no audio and no video. The page stops reconnecting after four displacements in two minutes and asks the user to join again.
- **Signalling presence.** For up to 5 s an unauthorized connection appears as a participant without media. The other participant's page does not show it as present.
- **API secret.** A holder of the API secret can mint tokens with their own permissions. Detection and removal took up to 1.3 s. Protection is custody of the secret, as before (technical report §5.6).

## 5. KICK-02 — explicit revocation
Temporary removal and explicit revocation remain two different actions. Temporary removal takes the participant out and allows rejoining (KICK-01, unchanged, PASS). Explicit revocation:

| Required outcome | Evidence |
|---|---|
| Invalidates join eligibility; closes open join references | REVOKE-01, REVOKE-04 |
| Refuses new tokens | REVOKE-04: «revoked»; a fresh page shows the join control disabled |
| Removes the participant and **verifies** removal on the media server | REVOKE-01: API call 354 ms including verification; the client was disconnected 295 ms after the request; participant list read back from the media server |
| Prevents return with old credentials | REVOKE-02 (replay of the pre-revocation token while others are connected), REVOKE-03 (revocation while disconnected, then replay): connection without media, removed; activation refused |
| Preserves the remaining participant | REVOKE-08: no interruption event, still connected, permissions and tracks intact, media flowing |
| Disables the join control | REVOKE-01, REVOKE-04 |
| Audits the operation and its verification | REVOKE-09: every revocation has a verification record; no secret or token in the audit |
| Concurrent issue and revocation | REVOKE-05: 12 repetitions with the revocation 0 to 300 ms after a join starts; in none did the revoked participant hold media permission or remain on the media server after 7 s; 0 grants recorded after a revocation |
| Repeated revocation | REVOKE-06: three repetitions, all harmless and verified |
| During an extended session | REVOKE-07: PASS |

The whole room is not terminated to achieve this. KICK-02 itself was re-run unchanged and stays **PARTIAL**, because its criterion is «the media server accepts the old token», which is still true for a few seconds. The honest statement is: **the media server still accepts the old token until it expires; the application makes that acceptance worthless** (no media, removed within 5 s, and no legitimate participant to displace, because the revoked participant is not connected).

Residual window: until the old token expires (up to about two minutes), each replay produces a media-less connection that lives at most 5 s. If all three sweep triggers were down at once, that connection would stay, still without media.

## 6. POC-SEC-10 — deadline enforcement when components fail
### 6.1 Mechanism
The deadline is the effective session end (original or extended). Enforcement paths, all using one routine that claims the room, deletes it on the media server, verifies that it is gone, and records the result:

| Path | Runs in | Depends on |
|---|---|---|
| Termination process | Its own operating-system process | Database, media-server API |
| Sentinel | A second, separate operating-system process; also alerts when the first is silent | Database, media-server API |
| Web requests | The website: every token and state request checks the deadline first | Some request arriving (open pages ask every 3 s) |
| Page fallback | The participant's browser: leaves 3 s after the effective end if still connected | The participant's own page. **Not a control**: a modified client ignores it |

Refusal of new access after the deadline does not depend on any of these: it is a comparison with the server clock in the token and activation requests. A termination that cannot be verified is recorded as unverified, raises an alert, keeps the room in the «ending» state and is retried; it is never reported as done.

The instruction's two warnings were respected: token expiry is not treated as disconnecting anyone, and the second path is not a second timer inside the same process.

### 6.2 Results (media and room state read from the media server every 120 ms)
| Scenario (instruction §6) | Test | Result | Measured |
|---|---|---|---|
| Normal expiry | WD-01, 5 repetitions | PASS | Room removed 100 to 787 ms after the deadline; never before it; one recorded closure each |
| Extended-session expiry | EXT-15 (unchanged), WD-08 | PASS | 414 ms; 608 ms |
| Termination process stopped before expiry | WD-02, 3 repetitions | PASS | 327 to 457 ms; closed by another path; stale heartbeat alerted |
| Termination process stopped during an extended session | WD-08 (five-minute run) | PASS | Not closed at the original end; closed 608 ms after the updated end by the sentinel |
| Termination process and sentinel both stopped; website alive | WD-03 | PASS | 2.4 s, through the web-request path |
| Website down; background processes alive | WD-10 | PASS | 299 ms, by the sentinel |
| **Website, termination process and sentinel all down** | **WD-04** | **FAIL** | Unmodified pages left by themselves 4.4 and 5.0 s after the deadline. Clients changed to ignore the end time **kept exchanging audio** (200 packets in seconds 3 to 7, 151 in seconds 15 to 18). The application was restarted 18.1 s after the deadline; the room was removed 1.0 s later |
| Media-server API unreachable across the deadline | WD-05 | **PARTIAL** | During 14 s: state stayed «ending», never «ended»; 2 unverified attempts recorded; alert raised; new tokens refused; **media continued**. Room removed 276 ms after the path was restored |
| Restart after the deadline; delayed and repeated termination | WD-06 | PASS | 8 simultaneous enforcement passes from separate processes plus 3 administrative requests: one removal, one recorded closure, no error |
| Concurrent extension and termination | WD-07, 20 repetitions | PASS | Requests timed from 900 ms before to 600 ms after the deadline: 10 extended and still open, 10 refused and removed, 0 inconsistent |
| Administrative termination during an extended session | EXT-16 (unchanged), WD-09 | PASS | Removed and verified; 68 ms |
| Temporary Laravel unavailability | WD-10, WD-03, WD-04 | See rows above | — |

The earlier test POC-SEC-10 was re-run unchanged and now reports **PASS**: with the website and the termination process stopped, the session ended on time. That is new evidence for the scenario it describes, because the sentinel is a separate process the test does not stop. It does **not** cover the total-outage case, which is WD-04.

### 6.3 Residual failure window
- **Total application outage** (every application process down, media server up): no server-side component ends the session. Unmodified pages leave within about 5 s. A client that ignores the end time continues for the length of the outage; after recovery the room is removed in about 1 s. Observed: 18 s of continuation in an 18 s outage.
- **Media-server API unreachable:** same effect for existing connections; detected, alerted, never reported as done; new access refused.
- **Normal operation:** up to about 1 s after the deadline (whole-second deadlines, one check per second, plus the API call). No grace period was introduced and the acceptance criterion was not changed.

The criterion «terminate at the effective end» is therefore **met while at least one application enforcement path runs and can reach the media-server API, and not met otherwise.**

## 7. POC-SEC-06b — room creation by participants
The effective running configuration was verified, not the file: the application asks the running media server to validate a join to a room that does not exist.

| Case (direct against the media server) | Response | Room list afterwards |
|---|---|---|
| Valid active room | Join endpoint 200; authorized join works | Room present |
| Nonexistent room | 404 «requested room does not exist» | Not created |
| Terminated room | Refused, same message | Not recreated |
| Expired room | Refused | Not recreated |
| Earlier-generation room | Refused | Not recreated |
| Arbitrary room name | Refused | Not created |

ROOM-01: PASS. Participants' tokens carry no room-creation permission; rooms are created only by the application's lifecycle call.

ROOM-02: PASS. The media server was restarted with automatic creation enabled: the probe reported «unsafe», an alert was recorded, session creation and token issue were refused («media server misconfigured»), and after the correct configuration was restored the guard returned to «safe». The guard runs at start, before each session creation and periodically in the sentinel.

The earlier test POC-SEC-06b needs the unsafe configuration. It was re-run unchanged under a recorded, time-limited override of the guard and still reports **FAIL**: with automatic creation enabled, LiveKit recreates a terminated room without a participant limit. That result is kept; it is the reason the guard exists. The override exists only for this test and is itself recorded as an alert.

## 8. Security invariants and regression (instruction §8, §11)
No invariant was weakened: two participants at most (POC-SEC-02a, 02b); audio-only sessions cannot publish video (A-07, B-05, POC-SEC-07); camera-off participation (B-02 to B-04); no recording; no administrative media access and no hidden participant (POC-SEC-08); no automatic session outcome; server-authoritative timing (POC-SEC-09, EXT-05); extension rules (EXT-01 to 19); no charge function; LNK untouched.

### 8.1 Complete results after remediation
| Suite | Tests | PASS | PARTIAL | FAIL |
|---|---:|---:|---:|---:|
| First-issue suite (50), re-run unchanged | 50 | 44 | 5 | 1 |
| Extension and manual-finding follow-ups (24), re-run unchanged | 24 | 23 | 1 | 0 |
| **Existing 74** | **74** | **67** | **6** | **1** |
| New: REPLAY-01 to 05, GATE-01 | 6 | 4 | 2 | 0 |
| New: REVOKE-01 to 09 | 9 | 9 | 0 | 0 |
| New: ROOM-01, ROOM-02, LOG-01 | 3 | 3 | 0 | 0 |
| New: WD-01 to WD-10 | 10 | 8 | 1 | 1 |
| New: LOAD-01 | 1 | 1 | 0 | 0 |
| **All automated** | **103** | **92** | **9** | **2** |

PARTIAL (9): POC-SEC-04, POC-SEC-12, D-NETWORK, D-SERVER-RESTART, KICK-02, D-CONCURRENCY, REPLAY-02, GATE-01, WD-05. FAIL (2): POC-SEC-06b (unsafe configuration, under override), WD-04.

### 8.2 Classification changes among the existing 74
| Test | Before | After | Why |
|---|---|---|---|
| POC-SEC-10 | FAIL | PASS | New evidence from the unchanged test: the sentinel ends the session when the website and termination process are stopped. The stricter scenario is WD-04 (FAIL) |
| D-CONCURRENCY | PASS | **PARTIAL** | **Regression of the test, caused by the remediation.** The test creates its 5 and 10 rooms one after another through the control action; a new room is now a new generation and closes its predecessor, so only one room stayed open (2 of 10 and 2 of 20 connections). The test is unchanged and its new result is kept. LOAD-01 is the same measurement with each room created as a separate synthetic booking and the same pass criterion: PASS (2/2, 10/10, 20/20 connections; LiveKit 0.11 / 0.56 / 0.70 CPU cores, 114 / 172 / 263 MB; all rooms removed on termination). The original run under the new code shows that the criterion still detects missing rooms |

The other 72 results are unchanged.

### 8.3 Execution counts and test-harness corrections
- Earlier suites (`av`, `sec`, `ops`, `ext`): one complete run after remediation. `av` in Chrome was also run three more times as a smoke test (14 PASS each time).
- `sec2`: groups R1 to R6 two or three times each, R7 to R9 twice. Race tests inside one run: REVOKE-05 12 repetitions, REPLAY-01 and REPLAY-02 5 each, GATE-01 5.
- `wd`: WD-01 to WD-03 twice; WD-04 four times; WD-05 and WD-06 three times; WD-07 to WD-10 once. Inside one run: WD-01 5 repetitions, WD-02 3, WD-07 20, WD-06 8 simultaneous passes.
- **Two invalid runs, disclosed.** In the first runs of WD-04, WD-05 and WD-06 the «application down» condition was not real: stopping the PoC website left a child process of PHP's built-in server answering on the port, and the check for «down» was misled by a local security product that answers on closed loopback ports. WD-04 therefore printed a false PASS. The stop helper and the check were corrected (`stopHarness`, health-route check) and the tests re-run; the figures in §6 are from the corrected runs. The first output is kept in `wd-a.log`. WD-05 also sampled too early for the 2 s + 5 s API timeouts and was moved from 6 s to 14 s.
- One page defect was found and fixed by WD-04: the page fallback waited for a state request that never returns when the application is down, so one of two pages did not leave. It no longer depends on that request.
- One evidence file (`results-av-chrome.json`) was overwritten by a post-change run before the «before» archive was taken; its earlier rows are intact inside the archived `INDEX.json`.
- A first run of REPLAY group R1 stopped with a runner error at the join step and passed on repetition; not reproduced in two later runs. Possible cause: the token route's rate limit. Noted as an observation.

## 9. Remaining limitations and options
| # | Limitation | Options (none chosen; each is an owner decision) |
|---|---|---|
| L-1 | A replayed token interrupts the legitimate participant for a few seconds (RC-1) | (a) Accept as residual risk, with a shorter token lifetime to narrow the window. (b) Put an authenticating gateway in front of the media server's signalling endpoint that consumes a one-time ticket before any connection reaches LiveKit: an infrastructure change. (c) Evaluate whether another provider or LiveKit Cloud offers single-use or revocable join credentials: needs separate authorization |
| L-2 | Total application outage: no server-side deadline (RC-2) | (a) Run the sentinel on separate infrastructure with its own supervision and alerting, so that «all enforcement down» needs two independent failures. (b) A small enforcement agent beside the media server holding each room's deadline. (c) Accept with monitoring and an incident procedure. A native room time limit was not found in this LiveKit release |
| L-3 | Media-server API unreachable: existing media cannot be ended from outside | Same as L-2 (b); network design |
| L-4 | Tokens minted with the API secret get media until removed (up to 1.3 s observed) | Secret custody and rotation; keep the unknown-participant sweep |
| L-5 | All enforcement processes run on one workstation in the PoC | Production design item |

### Deferred integration requirements — all still open (instruction §12)
Real authenticated identities; booking ownership and assignment authorization; actual conflict detection; availability and buffers; database-level concurrency with new bookings; production database verification (the PoC uses SQLite); calendars, reminders, reports and outcomes; independent-device and browser testing; production resilience; association approval; legal and privacy approval. The synthetic fixtures of the PoC are not proof of booking-engine behaviour.

## 10. Owner manual acceptance recorded (instruction §2)
**Session Extension — Core Manual Functional Acceptance: Owner Accepted.** The owner reported, and this report records without re-testing, that in manual use: extension controls appeared only on the provider interface; they were disabled before the final five-minute window and available during it; a ten-minute extension was applied; both countdowns reflected it; both participants were notified; the room identifier and generation were unchanged; both participants remained connected with visible video; the session stayed active beyond the original deadline; it ended automatically at the updated deadline; and rejoining after the updated deadline was rejected.

This manual acceptance does **not** show, and is not claimed to show: uninterrupted media transport, audible audio, real booking-conflict enforcement, production authorization, or compatibility on an independent device. The automated evidence (EXT-01 to EXT-19) is kept unchanged beside it.

Effect of this remediation on the accepted behaviour: the join step now includes an authorization of the connection (normally well under a second), and a page reconnects by itself if displaced. The extension rules, the countdown, the notifications and the end-of-session behaviour were re-verified automatically (EXT-01 to 19, all PASS) and were not changed.

## 11. Targeted manual verification for the owner
Only what the remediation touched. Steps are in the [setup guide](RTC-04-POC-SETUP-GUIDE.md) §7B.

1. **Join still works:** both participants join a video session; each sees and hears the other.
2. **Explicit revocation:** on the control page revoke the beneficiary; the beneficiary is disconnected with a message and the join button is disabled; the provider stays connected.
3. **Temporary removal:** remove a participant; the participant can join again.
4. **Stopped termination process:** stop that process, let a short session run out; the session still ends at its time and an alert is shown.
5. **Extension unchanged:** one ten-minute extension as before.

## 12. Recommendation
**PoC Verification Partial — Specific Limitations Remain.**

Justification: three of the four findings are remediated to the extent the selected media server allows, with direct media-server evidence. Two mandatory outcomes stay unmet: a replayed token can still briefly displace a connected participant (L-1), and with every application process down a non-cooperative client is not disconnected at the deadline (L-2). Final PoC acceptance is not recommended while these are unverified or failed, unless the owner decides, for each, to accept the residual risk or to authorize one of the options in §9. Production integration was not started.

## 13. Owner decisions requested
1. L-1: accept the residual, or authorize the study of option (b) or (c).
2. L-2 / L-3: choose the production enforcement design to be studied (separate infrastructure, agent beside the media server, or acceptance with monitoring).
3. Whether the security behaviour verified here should become explicit requirement rows in the next RTC-01 revision (none were added in 0.2.2).
4. Duplicate-identity policy (OQ-RTC-04), still open: «newest wins» is what makes L-1 possible and is not configurable in this release.
5. Acceptance of the regenerated requirements baseline 0.2.2.
6. Commit of the documentation changes (nothing is committed).

## 14. Subsequent owner direction (2026-12-07): LiveKit Cloud reassessment
Added in version 0.2. Nothing above was changed: the results (103 tests: 92 PASS, 9 PARTIAL, 2 FAIL), every classification, the limitations L-1 to L-5 and the recommendation stand. **No finding is closed.**

- The owner authorized a targeted reassessment of LiveKit Cloud before any work on option (b) of §9, the custom Signalling Gateway. **Gateway development is suspended.** The local LiveKit OSS PoC and its evidence are preserved.
- The reassessment is documentation-based only. No Cloud account exists and nothing was tested on LiveKit Cloud. Record: [ANIS-RTC-002 Addendum A](../03-technology/ANIS-RTC-002-ADDENDUM-A-LiveKit-Cloud-Reassessment.md).

| Finding | Position after the reassessment (documentation only) |
|---|---|
| POC-SEC-04 | Open. Cloud revokes a token on removal or permission change for 10 minutes; partial improvement, to be tested |
| KICK-02 | Open by its original criterion. Cloud adds provider-side revocation on top of the application control already passing here |
| POC-SEC-10 | Unchanged. No provider-side session end time is documented on Cloud |
| POC-SEC-06b | Unchanged. A project setting on Cloud is equivalent to `auto_create: false` |
| L-1 | Open. The same "newest connection remains" rule is documented on Cloud; a possible reduction depends on test CLOUD-02 |
| L-2 | Open. Not improved by Cloud; needs an independent enforcer under every option |
| L-3 | Open. Risk changes shape (provider-operated API, internet path) |
| L-4 | Open. Same signing model |

Owner decision 1 of §13 is therefore rephrased: accept the L-1 residual, or authorize the free Cloud experiment (CLOUD-01 to 16) before deciding on the gateway. Decision 2 (L-2 enforcement design) is independent of the provider choice.

## 15. Owner decision (2026-12-07): resume LiveKit OSS; targeted remediation design
Added in version 0.3. Results, classifications and limitations above are unchanged. **No finding is closed.**

- The owner selected LiveKit OSS (self-hosted) as the primary development technology and suspended the LiveKit Cloud evaluation. The rephrased decision 1 of §14 no longer applies; the Cloud experiment is not run.
- Remaining limitations are addressed by design, in priority order L-1, then L-2 and L-3, then L-4: [RTC-04 Security Remediation Design](RTC-04-SECURITY-REMEDIATION-DESIGN.md). In short: an admission check on a reverse proxy in front of the signalling port, bound to a browser-held cookie (L-1, L-4); a standalone deadline agent beside the media server that reads the deadline from room metadata (L-2, L-3); separated and isolated credentials (L-4).
- The design is **not implemented or tested**. Implementation waits for owner approval, including approval of one new local dependency (a reverse-proxy binary).

## 16. Admission feasibility spike (2026-12-07)
Added in version 0.4. Results, classifications and limitations above are unchanged. **No finding is closed.**

- The owner conditionally approved the design, approved Caddy as the only new dependency, refused any automatic media-server restart, and authorized a feasibility spike only. Design corrections SEC-F01 to F08 are in design v0.2 §13.
- Spike result: **PASS** (13 PASS, 1 PARTIAL, 0 FAIL): [RTC-04 Admission Feasibility Spike Report](RTC-04-ADMISSION-FEASIBILITY-SPIKE-REPORT.md). A copied token was refused before the media server in 40 of 40 attempts with no displacement or interruption. A token copied together with both browser cookies is still admitted.
- L-1 is shown to be preventable, not closed. L-2, L-3 and L-4 are untouched. The 103-test totals of §10 are unchanged; spike tests are reported separately.
- **Update 2026-12-07 (implementation):** the full remediation was implemented and verified in the PoC; results, the changed regression totals (103 = 95 PASS, 6 PARTIAL, 2 FAIL) and the decisions pending are in the [engineering acceptance report](RTC-04-ENGINEERING-ACCEPTANCE-REPORT.md). The totals above are kept as the historical baseline. No finding is closed.
- The PoC key pair was rotated before the spike and the old pair is rejected.
- Regression note: REPLAY-02 on the unprotected direct path recovered in 13 of 15 repetitions after the spike (15 of 15 before); cause not established.
