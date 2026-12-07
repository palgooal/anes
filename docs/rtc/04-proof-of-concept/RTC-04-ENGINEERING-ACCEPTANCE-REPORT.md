# ANIS-RTC — RTC-04 Security Remediation: Consolidated Engineering Acceptance Report

| Field | Value |
|---|---|
| Document | RTC-04 Engineering Acceptance Report (no formal document ID assigned) |
| Version | 0.4 |
| Date | 2026-12-07 |
| Status | **Local PoC Implementation Completed — Linux Operational Verification Pending** (owner, 2026-12-07; Part C, §18 to §23). RTC-04 is not finally closed. Earlier status, kept: owner decisions of 2026-12-07 recorded (Part B, §11 to §17); limited local work done; stopped for owner review. Implementation and verification complete in the isolated PoC. This is an engineering report. It is **not** final security acceptance and **not** production approval. **No finding is closed** |
| Basis | Owner instructions «APPROVED — Proceed with full implementation» and «Resume Security Remediation Verification» (2026-12-07) |
| Scope | Isolated PoC at `F:\ANIS-RTC-04-POC` only, loopback only, synthetic identities. No ANIS application code, no LNK, no production integration, no recording, no real data, no purchase, nothing committed, pushed or deployed |
| Related | [Remediation design v0.3](RTC-04-SECURITY-REMEDIATION-DESIGN.md) (SEC-F01 to F13); [Spike report](RTC-04-ADMISSION-FEASIBILITY-SPIKE-REPORT.md); [Security remediation report](RTC-04-SECURITY-REMEDIATION-REPORT.md); [Test matrix](RTC-04-TEST-MATRIX.md) |
| Evidence | `F:\ANIS-RTC-04-POC\evidence-archive\2026-12-07-remediation-implementation\` (outside the repository; earlier archives untouched). Credentials, tokens, cookies and exploitation steps are excluded from this report |

## 1. Summary for decision

- The design was implemented as approved, with **one deviation that needs an owner decision**: the media server now uses one API key pair instead of two (SEC-F13, §8).
- New remediation tests: **36 run. 30 PASS, 6 PARTIAL, 0 FAIL** (§3). Every PARTIAL is a stated limit, not a hidden defect.
- Existing regression baseline, unmodified tests: **103 run. 95 PASS, 6 PARTIAL, 2 FAIL** (before: 92 / 9 / 2). Four tests changed; **one got worse** (REPLAY-02, §4).
- Deadline enforcement by the independent agent alone: room removed **59 ms to 1.1 s** after the deadline in normal operation (§5).
- Three test runs were invalid and are disclosed and excluded (§3.4).
- Not verified at all: anything outside loopback, a Linux host, TURN, production credential storage (§7).

## 2. Implementation status

| Item | Design ref | Status in the PoC |
|---|---|---|
| Admission check before the media server (Caddy `forward_auth`, bound cookie, nine bindings) | §3; SEC-F01, F02 | Implemented; verified |
| Join reference required in every token | §3 | Implemented; a gap found by unit test (tokens without a reference were admitted) was corrected and verified |
| Signed deadline record in room metadata, with sequence number | §4; SEC-F04 | Implemented; verified |
| Independent deadline agent (500 ms loop, 5 s grace for invalid records, never restarts the media server) | §4; SEC-F05 | Implemented; verified |
| Agent supervisor and heartbeat alert | §4 | Implemented; verified |
| Extension counted only after write and read-back; rollback otherwise | SEC-F03 | Implemented; verified |
| Refusal of extension in the final 2 s | SEC-F09 | Implemented. **Provisional, not an approved business rule** |
| Deadline reconciliation and periodic audit | SEC-F12 | Implemented; verified, with one stated window (R-13) |
| Key rotation and compromise drill | §5; SEC-F06 | Implemented; verified |
| Two media-server key pairs | §5 | **Not kept.** Replaced by one pair (SEC-F13). Needs owner decision |
| `key_file` credential storage | §5 | **Not possible on Windows** (SEC-F10). Inline PoC keys only. Linux verification pending |
| Proxy logging without request URLs | SEC-F08; SPK-16 | Implemented; leak scan clean |
| Process-isolation preflight before and after every suite | SEC-F11 | Implemented; every result below has a clean check before and after |

Unchanged by owner decision: no automatic media-server restart, no custom signalling gateway, no change to LiveKit source, no recording, Caddy as the only added dependency. No dependency was added in this phase.

## 3. Verified test results (new remediation tests)

All runs below: preflight clean before and after. Final configuration = one media-server key pair.

### 3.1 Admission and keys

| ID | What was tested | Result |
|---|---|---|
| SPK-01 to SPK-14 (13 tests) | Admission through the proxy: joining, media quality, copied token, reconnects, revocation, API paths, application outage, extension | **13 PASS** |
| SPK-15 | Token copied **together with** the browser's cookies | **PARTIAL** — still admitted; the legitimate connection is replaced |
| ADM-02 | Token used before its owner's browser was admitted (10 attempts) | PASS — 10 of 10 refused |
| ADM-05 | Second legitimate connection from the same browser | PASS |
| ADM-09 | Invalidating all admissions | PASS |
| KEY-01 | Tokens forged with the API secret, used through the public entry | PASS — all refused; API paths answer 404 |
| KEY-02 | Rotation of the API pair and the deadline-signing key, with overlap | PASS — old values rejected afterwards; a session works after rotation |
| KEY-03 | Compromise drill: replace a stolen pair | PASS — stolen pair useless after about 9 s; requires a media-server restart, which ends active sessions |
| KEY-04 | Whether a second key can be limited in what it may do | **PARTIAL** — LiveKit has no per-key scope. Recorded with two pairs; not applicable with one |
| KEY-05 | Scan of logs, evidence and responses for secrets and tokens | PASS — 285 files, 0 hits |

### 3.2 Deadline agent

| ID | What was tested | Result |
|---|---|---|
| DLA-01 | Agent alone ends the room at the deadline (application enforcers stopped) | PASS |
| DLA-02 | Application running but unable to reach the media server | PASS |
| DLA-03 | Extension confirmed, failed and mismatched | PASS |
| DLA-04 | Agent stopped and restarted; supervisor restart | PASS |
| DLA-05 | Missing, malformed, wrongly signed, wrong-room, wrong-generation and out-of-range records; stale and conflicting updates; rewrite without the signing key | PASS (second run; see §3.4) |
| DLA-06 | Agent cannot reach the media-server API | **PARTIAL** — media continues until the API is reachable; alert raised; no restart |
| DLA-07 | Application and agent both down | **PARTIAL** — media continues until one returns |
| DLA-08 | 20 rooms ending together | PASS |
| DLA-09 | 20 extension requests around the 2 s limit | PASS — only consistent outcomes |
| DLA-10 | Extension racing termination | PASS — no room survived |
| DLA-11 | Agent clock 6 s behind | **PARTIAL** — room ended 6.4 s late; alert raised |
| DLA-12 | Agent's own surface: built-in modules only, no process control, no application data access, separate signing key | PASS |
| DLA-13 | Deadline consistency when confirmation fails (SEC-F12) | PASS |
| DLA-14 | Uncertain extension, restore failed, application then stopped (R-13) | **PARTIAL** — see §6 |

Application unit tests (PoC harness): 28 passed.

### 3.3 Totals

| Group | Run | PASS | PARTIAL | FAIL |
|---|---|---|---|---|
| Admission spike (SPK) | 14 | 13 | 1 | 0 |
| Admission and keys (ADM, KEY) | 8 | 7 | 1 | 0 |
| Deadline agent (DLA) | 14 | 10 | 4 | 0 |
| **New tests** | **36** | **30** | **6** | **0** |

Note on counting: KEY-04 was run only in the two-pair configuration, where it applies. The other 35 results are from the final single-pair configuration (30 PASS, 5 PARTIAL).

### 3.4 Invalid and superseded runs (disclosed, excluded from acceptance)

| Run | Why it is not evidence | Kept as |
|---|---|---|
| First deadline-agent run | Three stray watchdog and sentinel pairs were running, so "application stopped" was untrue | `INVALID-dla-run0-…` |
| First key run | A test helper used credentials that the test itself had already rotated out | `INVALID-key-run1-…` |
| Spike rerun with two key pairs | Valid run, **real failure**: SPK-09 and SPK-13 failed (cause in §8, SEC-F13). Superseded by the single-pair run, kept as evidence of the defect | `spike-run5-two-key-pairs-…` |
| DLA-05, first single-pair run | Reported FAIL: the test read the agent log before the agent had written one line. The agent's log shows the correct action. Test corrected (waits before reading) and rerun: PASS | in `rem-dla-2.log` |

## 4. Regression: historical and current totals

Same 103 tests, unmodified, run after all changes.

| State | Tests | PASS | PARTIAL | FAIL |
|---|---|---|---|---|
| Before first remediation (2026-12-06) | 74 | 67 | 5 | 2 |
| After first remediation (baseline) | 103 | 92 | 9 | 2 |
| **After this implementation** | **103** | **95** | **6** | **2** |

Tests that changed:

| ID | Before | Now | Reading |
|---|---|---|---|
| WD-04 | FAIL | PASS | Uncooperative clients are now ended by the deadline agent when the application is down |
| WD-05 | PARTIAL | PASS | Same reason. The API-unreachable case itself is **not** solved: see DLA-06 |
| KICK-02 | PARTIAL | PASS | The earlier token was not accepted on replay in this run. **Cause not established.** Not claimed as an improvement |
| REPLAY-02 | PARTIAL | **FAIL** | **Worse.** See below |

Unchanged: PARTIAL — POC-SEC-04, POC-SEC-12, D-NETWORK, D-SERVER-RESTART, D-CONCURRENCY, GATE-01. FAIL — POC-SEC-06b.

**REPLAY-02 (former SPK-17).** This test replays a token against the media server's own port, bypassing the proxy. The owner is displaced every time (known, L-1). Automatic recovery of the owner was complete in 5 of 5, 3 of 5 and 4 of 5 repetitions across three clean runs, with interruptions from 2.1 s to 13.8 s. It is therefore **not** an artefact of stray processes. The exact cause was not isolated; the likely one is that two clients with the same identity keep replacing each other. Consequence: recovery on the direct port cannot be relied on. The protection is the proxy path, where a copied token is refused before the media server (SPK-05, SPK-06: 40 of 40, no displacement), **and** the direct port must not be reachable.

One harmless tool message appeared once during the run (a Node.js exit assertion in a helper command, after its result was printed). It affected no test.

## 5. Deadline enforcement measurements

Time from the deadline to the room being verified gone. Target approved by the owner: 3 s.

| Condition | Measured |
|---|---|
| Agent alone, application enforcers stopped (DLA-01, 5 repetitions × 2 runs) | 76 ms to 1,125 ms |
| Application up but cut off from the media server (DLA-02) | 59 ms to 516 ms |
| 20 rooms ending together (DLA-08) | 307 ms to 698 ms |
| After the agent is restarted past a deadline (DLA-04) | about 2.6 s after restart; supervisor restarts the agent in about 0.5 s |
| Room with an invalid or missing deadline record (DLA-05) | about 5.2 to 5.6 s after creation (5 s grace by design) |
| Application enforcers with the agent present (WD-01, WD-10) | 88 ms to 314 ms |
| **Outside the target** | |
| Agent cannot reach the media-server API (DLA-06) | Not ended while unreachable; about 2.6 s after access returns |
| Application and agent both down (DLA-07) | Not ended until one returns; about 2.6 s after |
| Agent clock 6 s behind (DLA-11) | 6.4 s late, with an alert |

## 6. Extension consistency results (SEC-F12)

| Case | Reported to the provider | Application | Media server record | Agent | Verified |
|---|---|---|---|---|---|
| Confirmed | Extended | New end | New end | Ends at new end | Yes (DLA-03, EXT, WD-08) |
| Write failed | Failed | Original | Original | Ends at original | Yes (DLA-03) |
| Written, not confirmed, restore confirmed | Failed, rollback confirmed | Original | Original, higher sequence | Ends at original | Yes (DLA-13) |
| Written or unknown, restore **not** confirmed | Failed, rollback **not** confirmed | Original | Later end until reconciled | Follows the record | Yes: room marked out of step, alert raised, corrected on the next enforcement pass (DLA-13) |
| Same, and every application enforcer then stops | Failed, rollback not confirmed | Original | Later end | **Keeps the room** | **PARTIAL (DLA-14):** room stayed about 6 s past the original end, until the application returned, then ended in 5.8 s. Without the application returning, the overrun is bounded by the requested extension (15 minutes at most) |

- No extension and no rollback is reported as successful without a read-back.
- 20 requests around the 2 s limit and 10 extension-versus-termination races gave no inconsistent state (DLA-09, DLA-10).
- All 19 existing extension tests still pass with the new rule.

## 7. Outstanding findings and remaining limitations

Findings (none closed; classification is the owner's):

| Finding | State after this work |
|---|---|
| L-1 Replay displaces the participant | Prevented **through the proxy**. Unchanged on the direct port, where recovery is unreliable (REPLAY-02 FAIL). Depends on the direct port being unreachable, which is not proven outside loopback |
| L-1, residual | A token copied together with the browser's cookies is admitted (SPK-15) |
| L-2 No deadline when the application is down | Covered by the agent. Not covered when the agent is also down, cannot reach the API, or its clock is wrong (DLA-06, 07, 11) |
| L-3 Media-server API unreachable | **Unchanged.** No restart by owner decision. Alert only |
| L-4 Tokens forged with the API secret | Refused through the proxy (KEY-01). On the direct port unchanged (GATE-01 PARTIAL). The secret is now also held by the agent (SEC-F13) |
| POC-SEC-06b | Unchanged FAIL (automatic room creation; guarded by configuration check) |

Limitations:

| Ref | Limitation |
|---|---|
| R-10 | Loopback only. "Not reachable from outside" is shown at the listener level, not from an outside network |
| R-11 | TURN / TURN-TLS disabled and untested |
| R-12 | The access token travels in the WebSocket address (client behaviour). Proxy request logging is off |
| R-13 | Uncertain extension plus loss of every application enforcer: bounded overrun (§6) |
| R-14 | The agent enforces deadlines only. An administrative early end while the API is unreachable waits for the deadline |
| SEC-F10 | Credential files not verified. Inline keys are a PoC arrangement on Windows, **not** an approved production configuration. Linux `key_file`, service accounts and file permissions: pending |
| SEC-F06 / KEY-04 | LiveKit keys cannot be limited by privilege |
| KEY-03 | Replacing a compromised key needs a media-server restart and ends active sessions |
| Agent state | Sequence memory lives in the running agent; after a restart the record then present is taken as current |
| Scale and platform | Two-party sessions on one Windows workstation with Chrome and Edge. No Safari, Firefox, mobile browsers, real networks or load beyond the PoC |
| Earlier limits | D-NETWORK, D-SERVER-RESTART, D-CONCURRENCY, POC-SEC-12 remain PARTIAL as before |

## 8. Decisions requiring owner approval

| # | Decision | Options | Engineering recommendation |
|---|---|---|---|
| 1 | **SEC-F13 — one media-server key pair.** With two pairs LiveKit sometimes signed its own refreshed client token with the second pair; the admission check then refused a later reconnect and the session did not recover (reproduced; SPK-09 failed). One pair fixes it (12 of 12 reconnects, SPK-09 passes). The deadline-signing key stays separate | (a) keep one pair; (b) two pairs, application accepts both and holds both secrets; (c) two pairs, page asks for a fresh token after a refused reconnect | (a). Nothing of security value is lost, because LiveKit keys carry no privilege limits. Independent rotation of the agent credential is lost |
| 2 | **SEC-F09 — refuse extension in the final 2 s.** Provisional technical rule, not yet a business rule | Accept 2 s; another margin not below the tolerated clock difference; or the earlier behaviour, accepting that a last-instant extension may be reported as failed | Accept 2 s |
| 3 | **Classification of findings** after this work (L-1 to L-4, REPLAY-02 now FAIL on the direct port, SPK-15, R-13) | Owner's judgement | No closure proposed here |
| 4 | **L-3 with no restart** remains: when the API is unreachable a session can run past its end until access returns | Accept as residual risk with alerting; or revisit the restart decision | Owner's call |
| 5 | **Next step** | Linux host verification (credential files, outside-network reachability, TURN); or stop at PoC level | Linux verification before any production consideration. Needs separate approval; none assumed |

## 9. Compliance with restrictions

- Loopback only; no tunnel; no external account; no purchase; no dependency added in this phase.
- No ANIS application file, `.env`, database or LNK file touched. Repository changes are documents under `docs/` only. Nothing committed, pushed or deployed.
- Other projects' servers, the scheduled UAT tasks and system settings were not touched.
- No LiveKit source change, no automatic restart, no recording.
- Earlier evidence archives were not overwritten.

## 10. Change log

| Version | Date | Change |
|---|---|---|
| 0.1 | 2026-12-07 | First issue, for owner review |
| 0.3 | 2026-12-07 | Owner chose option A for DLA-14: recorded as an accepted limitation (§12.3, §14.2, §17). No code or test result changed |
| 0.4 | 2026-12-07 | Part C added (§18 to §23): status approved; final triage (LB-01 to LB-10, accepted and conditionally accepted limitations); limited screen sharing added to the first release for RTC-07; deferred features list; strategy; minimum Linux server. Documentation only |
| 0.2 | 2026-12-07 | Part B added (§11 to §17): six owner decisions and the first-release scope freeze recorded; final-two-seconds rule corrected and applied in the page (UI-03); DLA-14 assessed, no simple fix, options given; triage proposed; minimum Linux verification plan. Part A (§1 to §9) unchanged except that decisions 1 and 2 of §8 are now decided (§11) |

---

# Part B — After the owner decisions of 2026-12-07 (v0.2)

## 11. Owner decisions of 2026-12-07 (recorded)

Source: «ANIS RTC-04 — Owner Decisions & MVP Scope Finalization». Guiding principles adopted by the owner: MVP first; minimum necessary complexity; progressive enhancement; no architectural growth without proven need; no lowering of basic security to launch sooner.

| # | Register ID | Decision | Not implied |
|---|---|---|---|
| 01 | RTC-DEC-17 | SEC-F13 option A: one LiveKit API key pair; deadline-signing key separate; access to keys restricted; rotation and incident procedures kept; secure storage on Linux to be verified later | Does not close L-4 |
| 02 | RTC-DEC-07, revision of 2026-12-07 | Extension requests are refused in the final two seconds, on the server and in the page, by server time. Sessions are not ended early; granted extensions are unaffected | The margin is not a substitute for concurrency handling |
| 03 | RTC-DEC-18 | Findings stay open: L-1 Partially Remediated — External Verification Pending; L-2 Partially Remediated; L-3 Partially Remediated; L-4 Partially Remediated — Linux Verification Pending; REPLAY-02 / SPK-17 FAIL; SPK-15 PARTIAL. Test criteria are not changed. No redesign of the protection | No finding closed |
| 04 | RTC-DEC-19 | Media-server API unavailable, option A+: no automatic restart; retry on restored access; alerts; no new join credential for an ended session; end recorded only after verification; overrun duration and cause recorded; clock synchronization monitored; manual intervention procedure; other sessions unaffected; Linux verification to follow. Minimum within current components | Not unconditional acceptance of a session running past its end |
| 05 | RTC-DEC-20 | DLA-14: limited treatment only; simplest change inside the current architecture; stop and report if no simple fix exists | The limit is not accepted automatically |
| 06 | RTC-DEC-21 | Move to Linux operational verification after the limited local work. Now: a short plan and server requirements only (§15) | No server purchase, deployment or external test without separate approval |
| Scope | RTC-DEC-22 | First-release scope freeze (§16) | Earlier privacy, encryption and data-residency decisions unchanged |

## 12. Work done after the decisions

### 12.1 Decision 02 — final two seconds (implemented in the PoC)

- **Defect found and corrected.** The server compared whole seconds, so a request was in fact accepted until about **one** second before the end, not two. The rule now uses the server clock with sub-second precision.
- The page now closes the extension buttons at the same moment (slightly earlier, by 0.2 s), using server time sent with sub-second precision, and shows «لا يمكن تمديد الجلسة في ثوانيها الأخيرة».
- New test **UI-03: PASS.** Buttons offered until more than 2.6 s before the end, closed in every sample inside the last 1.7 s; a direct request 0.9 s before the end refused (`too_late`); both participants still connected 0.3 s before the end; the session ended on time.

### 12.2 Decision 04 — API unavailable, A+ (no code change needed)

| Required item | State in the PoC | Evidence |
|---|---|---|
| No automatic restart | In place | DLA-06, DLA-12 |
| Retry when access returns | In place (agent and application) | DLA-06, WD-05 |
| Operational alerts | In place | DLA-06, DLA-11, WD-05 |
| No new join credential for an ended session | In place | EXT-18, WD-01 |
| End recorded only after verification | In place | WD-05 (status stays "ending", not "ended") |
| Overrun duration and cause recorded | In place: each termination row holds the delay and each unverified attempt holds the error | WD-05 |
| Clock synchronization monitored | **Partly.** The agent alerts when a record is issued in its future. A clock that is behind is detected only through the late end (DLA-11). Host time synchronization is a Linux item | DLA-11 |
| Manual intervention | Exists as the administrative "end session" control; a written operator procedure belongs to the operations stage | EXT-16, WD-09 |
| Other sessions unaffected | In place: enforcement is per room | DLA-08 |
| Linux verification | Pending (§15) | — |

No monitoring system or service was added.

### 12.3 Decision 05 — DLA-14: no simple fix exists

**Result: not fixed. Work stopped as instructed.** **Owner decision, 2026-12-07: option A.** The behaviour is kept and recorded as an accepted limitation (R-13), with its alert. DLA-14 stays PARTIAL; no code was changed; SEC-F03 is unchanged. This acceptance covers DLA-14 only: the other proposed limitations in §14.2 are still proposals.

Why no simple fix exists:

- The agent is independent by design: it trusts a validly signed record and never asks the application.
- If an extension write may have reached the media server and the application then cannot write again, the application can neither cancel nor confirm it. Any second "confirm" or "cancel" write has the same uncertainty. This is a property of the design, not a coding gap.
- Two-step records, a different write order and immediate retries were examined. Each only moves or narrows the window.

Risk, as measured and as bounded:

- Needs three things together: an extension whose outcome on the media server is unknown, a failed restore, and every application enforcer stopping within about one second (otherwise it is corrected on the next pass).
- Effect: the session continues to the extended end although the provider was told the extension failed. The extra time is at most the extension that the provider asked for and that had passed every rule (15 minutes at most). An alert is raised. No other session is affected.
- Measured (DLA-14, unchanged PARTIAL): room alive about 6 s past the original end until the application returned, then ended.

Options:

| Option | What it means | Cost |
|---|---|---|
| A | Keep the behaviour; record it as a limitation with its alert | None. Needs explicit owner acceptance |
| B | In that one doubly-failed case, keep the extension as the session's valid end and tell the provider "not confirmed yet", confirming when access returns | Small change in the application. Changes approved rule SEC-F03 for that case ("the session ends at the earlier time") |
| C | Let the agent ask the application | Removes the agent's independence. Not recommended |

Engineering recommendation: **A**, or **B** if the owner prefers the record never to disagree with what happened. Neither is assumed.

## 13. Targeted and related tests after the change

All with a clean process check before and after.

| Tests | Result |
|---|---|
| UI-03 (new) | PASS |
| DLA-03, DLA-09, DLA-10, DLA-13 | PASS (4) |
| DLA-14 | PARTIAL (unchanged) |
| EXT-01 to EXT-19, UI-01, UI-02, KICK-01, KICK-02, NET-01 (extension suite, 25) | 25 PASS |
| WD-01 to WD-10 | Every test passed in the final state, but not in one clean run: see below |
| PoC unit tests | 28 passed |

WD suite, reported in full:

| Run | Outcome |
|---|---|
| 1 (whole suite) | WD-01 not run (join timed out); WD-05 FAIL; WD-08 FAIL; the other seven PASS |
| 2 (whole suite) | Nine PASS, including WD-05 and WD-08; WD-06 not run (join timed out) |
| WD-06 alone, twice | PASS; then join timed out |
| WD-01 alone | PASS |

- **Join timeouts (WD-01, WD-06):** these tests use 8-second sessions. Opening two pages and joining was measured at 4.7 to 6.8 s on this workstation, so the setup sometimes does not finish inside the session. This is a test timing margin. It was not seen in the earlier regression run; a link to this change was neither found nor excluded.
- **WD-08 in run 1:** the PoC's SQLite database returned "database is locked" once at that time, so the extension request failed with a server error. SQLite with several enforcement processes is a PoC arrangement. Not reproduced.
- **WD-05 in run 1:** cause not established. Not reproduced.
- These runs are kept as they are. No criterion was changed.

## 14. Comparison with the current baseline and triage

### 14.1 Totals

| State | Tests | PASS | PARTIAL | FAIL |
|---|---|---|---|---|
| Baseline (103 regression + 36 remediation) | 139 | 125 | 12 | 2 |
| After this work (UI-03 added) | 140 | 126 | 12 | 2 |

- Classification of the 139 is unchanged. PARTIAL (12): POC-SEC-04, POC-SEC-12, D-NETWORK, D-SERVER-RESTART, D-CONCURRENCY, GATE-01, SPK-15, KEY-04, DLA-06, DLA-07, DLA-11, DLA-14. FAIL (2): POC-SEC-06b, REPLAY-02.
- Only the suites related to the change were rerun (§13). The other suites keep their results from the full run in §4. WD results carry the instability described in §13.

### 14.2 Proposed triage (for owner approval; nothing below is accepted until the owner says so)

**Decided by the owner on 2026-12-07: see §19.** The proposal is kept below as submitted.

Launch blockers (proposed):

| Item | Why |
|---|---|
| Media-server direct ports reachable only through the proxy, proven from an outside network (L-1, L-4, REPLAY-02, GATE-01) | The whole protection depends on it; shown on loopback only |
| Secure key storage on Linux (SEC-F10, RTC-SEC-16) | Not verified at all; inline keys are a PoC arrangement |
| TURN / TURN-TLS (R-11) | Untested; many real networks need it |
| Real session between two separate devices over the Internet, with reconnection | Never tested outside one workstation |
| Host clock synchronization and its monitoring (DLA-11) | A wrong clock delays the automatic end |
| Automatic room creation off, with the configuration guard, on the production host (POC-SEC-06b) | FAIL when the setting is on |
| Deadline agent and its supervisor running as services on the media host | Proven on Windows processes only |
| Integration with the ANIS booking engine and its authorization (RTC-05/RTC-06) | Not started; the PoC uses synthetic identities |
| Privacy, legal and association approvals already on the pending register | Unchanged by this work |
| Written operator procedure for manual intervention and key compromise | Controls exist; the procedure is not written |

Proposed accepted limitations (each needs explicit owner acceptance):

| Item | Why acceptable is proposed |
|---|---|
| SPK-15: token copied together with the browser's cookies is admitted | Needs control of the user's browser; no server-side control distinguishes it. Short token life limits it |
| DLA-06 / L-3: session continues while the media-server API is unreachable | Owner decision 04 sets the strategy; ends about 2.6 s after access returns; alert raised |
| DLA-07: application and agent both down | Two independent failures; ends when either returns |
| DLA-14 / R-13 | **Accepted by the owner on 2026-12-07 (option A, RTC-DEC-20).** No longer a proposal |
| R-14: early administrative end waits for the deadline while the API is unreachable | Bounded by the session's own end |
| KEY-03: replacing a compromised key restarts the media server and ends active sessions | Emergency action only |
| KEY-04 / SEC-F06: no per-key privilege limits in LiveKit | Product property; mitigated by private API port and admission |
| R-12: token in the WebSocket address | Client behaviour; proxy request logging off; short life; admission binding |
| Agent sequence memory lost on restart | Record then present is taken as current; signed and bounded |
| POC-SEC-04, D-NETWORK, D-SERVER-RESTART, D-CONCURRENCY, POC-SEC-12 as recorded | Unchanged earlier PARTIALs, already described in the technical report |

Future enhancements (after the first release): session recording; screen sharing; third-party participants; advanced analytics; advanced monitoring dashboards; high availability; multi-server load balancing; multiple RTC providers; native mobile applications; advanced operational automation; per-role media-server credentials if LiveKit adds key scopes; end-to-end encryption (already deferred under RTC-DEC-12).

## 15. Linux operational verification — minimum plan and server requirements

Planning only. Nothing is purchased, deployed or tested externally without separate approval. The absence of a Linux environment is not evidence that any pending test would pass.

Minimum server (one host, test use):

| Item | Minimum |
|---|---|
| Host | One Linux server (current LTS release), 2 vCPU, 4 GB RAM, public IPv4, located in Saudi Arabia per RTC-DEC-09 |
| Names and certificate | One DNS name for the entry point and one for TURN, with valid TLS certificates |
| Open to the Internet | 443/TCP (proxy), the media UDP port, the media TCP fallback port, TURN-TLS port |
| Closed to the Internet | Media-server signalling/API port, application control endpoints, SSH limited to the administrator |
| Software | Same versions as the PoC: LiveKit OSS, Caddy, the deadline agent, the PoC application. No new dependency |
| Time | NTP synchronization enabled and checked |
| Accounts | Separate service accounts; key files readable by their owner only |

Minimum checks, mapped to the nine approved areas:

| # | Area | Check | Pass when |
|---|---|---|---|
| 1 | Two devices over the Internet | Two separate devices on different networks join one session | Both connected; media both ways |
| 2 | Audio and video | Audio-only and video sessions, 10 minutes each | No loss of session; quality figures recorded |
| 3 | Reconnection | Network switched or cut on one device | Returns inside the session; never after its end |
| 4 | TURN | A device on a network that blocks UDP | Media flows through TURN-TLS |
| 5 | Port protection | Scan and direct attempts from outside | Signalling/API port unreachable; API paths refused at the proxy; repeat of REPLAY-02 and GATE-01 from outside fails to connect |
| 6 | Key storage | `key_file` with owner-only permissions; service accounts | Server starts; other accounts cannot read; rotation drill repeated |
| 7 | Admission and isolation | Copied token, forged token, other session's token, revoked participant | Refused before the media server |
| 8 | Automatic end and extension | Normal end, extension, final-two-seconds rule, agent alone | Within the 3 s target; extension rules hold |
| 9 | Basic failures | Application stopped; agent stopped; API blocked; clock offset | Behaviour as in DLA-04, 06, 07, 11, with alerts |

Estimated effort: 3 to 5 working days after a host exists. Existing PoC tests are reused; no new test framework.

## 16. First-release scope (frozen by the owner, RTC-DEC-22)

| In scope | Deferred after the first release |
|---|---|
| LiveKit OSS self-hosted; audio and video; one-to-one sessions; camera and microphone controls; secure admission; booking-based authorization; session timer; automatic termination; session extension; reconnection; basic operational monitoring; manual external-link fallback; integration with the ANIS booking engine | Session recording; screen sharing; third-party participants; advanced analytics; advanced monitoring dashboards; high availability; multi-server load balancing; multiple RTC providers; native mobile applications; advanced operational automation |

## 17. Recommended next step

1. Owner: decide the proposed triage (§14.2). DLA-14 is decided (option A, 2026-12-07).
2. Owner: approve a Linux test host (§15). This is the shortest path to closing most launch blockers.
3. RTC-05 (architecture) can be kept short: the PoC design, as corrected, is the architecture. It needs only the mapping to ANIS components and the operator procedures.
4. RTC-06 (integration with the booking engine) should start only after items 1 and 2, and needs separate owner approval.

RTC-04 is **not** closed by this report, and no security finding is closed. RTC-05 and RTC-06 have not been started.

---

# Part C — Final triage and first-release scope approved by the owner (v0.4)

Source: «ANIS RTC — Final MVP Scope & Owner Approval» (2026-12-07). Parts A and B above are unchanged. Documentation only: no code was changed and no test was run for this part.

## 18. Status approved by the owner (RTC-DEC-25)

**Local PoC Implementation Completed — Linux Operational Verification Pending.**

- Test results kept as they are: **140 tests = 126 PASS, 12 PARTIAL, 2 FAIL.**
- RTC-04 is **not** finally closed. No pending security finding is closed.
- Local work ends with this report.

## 19. Final triage (RTC-DEC-23)

The identifiers LB-01 to LB-10 are registered by this decision.

### 19.1 Launch blockers (approved)

| ID | Blocker | Stage where it is handled |
|---|---|---|
| LB-01 | Signalling and administration ports of the media server reachable only through the proxy, proven from an outside network (L-1, L-4, REPLAY-02, GATE-01). **Owner clarification:** this concerns the signalling and administration ports; the media transport ports needed for calls stay open | Linux operational verification (RTC-DEC-21) |
| LB-02 | Secure key storage on Linux (SEC-F10, RTC-SEC-16) | Linux operational verification |
| LB-03 | TURN / TURN-TLS (R-11) | Linux operational verification |
| LB-04 | Real session between two separate devices over the Internet, with reconnection | Linux operational verification |
| LB-05 | Host clock synchronization and its monitoring (DLA-11) | Linux operational verification |
| LB-06 | Automatic room creation off on the production host, with the configuration guard (POC-SEC-06b) | Linux operational verification |
| LB-07 | Deadline agent and its supervisor running as services on the media host | Linux operational verification |
| LB-08 | Integration with the ANIS booking engine and its authorization | Integration stage (RTC-06), separate approval |
| LB-09 | Privacy, legal and association approvals on the pending register | Outside the technical track |
| LB-10 | Written operator procedure for manual intervention and key compromise | Operations stage, before launch |

### 19.2 Accepted limitations

| Item | Owner decision |
|---|---|
| DLA-14 / R-13 | **Accepted** (earlier approval kept: option A, RTC-DEC-20) |
| KEY-03 (replacing a compromised key restarts the media server) | **Accepted** |
| KEY-04 / SEC-F06 (no per-key privilege limits in LiveKit) | **Accepted** |
| SPK-15; DLA-06 / L-3; DLA-07; R-14; R-12; agent sequence memory on restart; POC-SEC-04; D-NETWORK; D-SERVER-RESTART; D-CONCURRENCY; POC-SEC-12 | **Conditionally accepted:** each holds only while its stated controls are in place and the related operational verification on Linux has been done |

- No FAIL or PARTIAL result is changed by this triage.
- Conditional acceptance does not close any security finding. The classifications of RTC-DEC-18 stand.

## 20. First-release scope, as amended (RTC-DEC-22, final revision)

**Added to the first release: limited screen sharing (RTC-FR-22).**

- Provider only.
- Start and stop.
- The beneficiary sees the shared content.
- Audio continues during sharing.
- The permission is enforced on the server and at the media provider.
- No recording, no remote control, no interactive tools.
- Verified on the target browsers and devices.
- To be built in **RTC-07**. Not built and not tested in the PoC. Nothing in the PoC evidence covers it.

Deferred to separate development stages, each studied, priced and approved on its own: session recording and archiving; file sharing; text chat; interactive whiteboard; group sessions; additional participants; mobile applications; advanced analytics and reports; transcription; AI features; high availability and load balancing; multiple RTC providers; advanced operational automation.

History kept: §16 shows the first freeze, in which screen sharing was deferred. Earlier privacy, encryption and legal-approval decisions remain in force.

## 21. Commercial and engineering strategy (RTC-DEC-24)

- MVP first. Minimum necessary complexity. Extensible architecture. Paid progressive development.
- Future features are separate development requests: studied, priced and approved one by one.
- No future feature is built in advance because LiveKit supports it.
- Fixing defects and meeting the basic security and contractual requirements are not paid extras by default.

## 22. Minimum Linux server for the operational verification

Requirement list only. Nothing is purchased without separate approval. Detail: §15.

| Item | Minimum |
|---|---|
| Server | One Linux host, current LTS release, 2 vCPU, 4 GB RAM, 40 GB disk |
| Location | Saudi Arabia (RTC-DEC-09) |
| Network | One public IPv4 address; about 100 Mbit/s is ample for test sessions |
| Names | Two DNS names (entry point and TURN) with valid TLS certificates |
| Open ports | 443/TCP; the media UDP port; the media TCP fallback port; the TURN-TLS port |
| Closed ports | Media-server signalling and administration port; application control endpoints; SSH for the administrator only |
| Time | NTP enabled and checked |
| Accounts | Separate service accounts; key files readable by their owner only |
| Software | The PoC versions of LiveKit OSS and Caddy, the deadline agent, the PoC application. No new dependency |
| Test devices | Two separate devices on different networks, one of them on a network that blocks UDP |

## 23. What has not started

RTC-05, RTC-06 and RTC-07 have not started and need separate owner approval. No server has been bought. Nothing has been committed, pushed or deployed.
