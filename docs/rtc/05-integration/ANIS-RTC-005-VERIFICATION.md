# ANIS-RTC-005 — Verification and Acceptance Plan (RTC-05)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/ANIS-RTC-005-VERIFICATION.md` |
| Version | 0.2.5 |
| Date | 2026-12-11 |
| Basis | D-06-C08, D-09-C09, D-12-C04/C05/C09, D-14-C10, N-01 to N-06, geographic clarification (2026-12-10); LB-01 to LB-10 (RTC-DEC-23); RTC-04 test matrix (140 tests: 126 PASS, 12 PARTIAL, 2 FAIL); ANIS testing policy (targeted tests first; full MariaDB at major closures; no parallel suites) |
| Status | **Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered in DOCUMENT-REGISTER as DR-29, N-07). Accepted content: 0.2.1; 0.2.2 records the acceptance and 0.2.3 adds the open observations of §4B. Nothing in §1 to §4A has changed |

## 1. Principles
- **No repeats without reason.** Accepted RTC-04 and LNK tests are not re-run unless the integration changes what they cover, or independent verification is needed (D-12-C09).
- **Evidence chain:** the PoC proves a mechanism on Windows; ANIS tests prove the integration; Linux and Internet tests prove operation. **None substitutes for the next** (D-14-C10).
- **No hidden results:** failing or partial results are reported as they are (D-12-C05).
- **Synthetic data only** (D-03, D-14-C07).
- **Engine split:**
  - **SQLite** (default suite) runs logic and constraints.
  - **MariaDB** runs locking, races and migration round-trips, run in a targeted way, one suite at a time.

## 2. Reuse of earlier evidence
| Earlier evidence | Reused for | Re-test needed? |
|---|---|---|
| RTC-04 extension rules (EXT-01 to EXT-19) | Policy logic of RTC-EXT-01 to 15 | **Yes, as ANIS unit tests.** The code is ported into ANIS, and the PoC tests ran on a harness |
| RTC-04 admission and replay (SPK, REPLAY, GATE) | Design of admission and activation | Yes, in ANIS feature tests; external parts on Linux (LB-01). REPLAY-02 / SPK-17 FAIL and SPK-15 PARTIAL stay recorded until re-tested |
| RTC-04 deadline layers (DLA, WD) | Agent unchanged; enforcer ported | Agent: no re-test on Windows; re-test as a Linux service (LB-07). Enforcer: ANIS tests |
| RTC-04 keys (KEY-01 to 05) | Key handling | Linux storage only (LB-02) |
| RTC04-LAN two-device test | Media path on LAN | **No.** Internet test replaces it (LB-04) |
| LNK final verification | LNK unchanged except four guard points (ANIS-RTC-005 §11) | Only the LNK tests touching `setMeetingLink` and the card, plus the full booking suite once (regression) |
| Booking engine tests (E0 to E5, BKE) | Engine behaviour | Re-run the booking suite, because `occupancy()` changes. MariaDB concurrency tests on the booking paths |

## 3. Test catalogue (new tests caused by the integration)

### 3.1 Unit (SQLite)
| ID | Covers |
|---|---|
| VER-UN-01 | `RtcChannel` resolution table (ANIS-RTC-005 §6.3), all six rows, including `rtc_unavailable` |
| VER-UN-02 | Extension policy: window, durations, one use, maximum, final 2 s, `ending` refusal |
| VER-UN-03 | `DeadlineRecord` encode, MAC, sequence; tampered record refused |
| VER-UN-04 | LiveKit token minting: claims, connect-only grants, expiry |
| VER-UN-05 | Webhook JWT and body-hash verification: valid, wrong key, wrong hash, expired |
| VER-UN-06 | Event detail allow-list: unknown keys dropped; token-like and e-mail-like values rejected |

### 3.2 Feature (SQLite; LiveKit faked through `Http::fake`)
| ID | Covers |
|---|---|
| VER-BE-01 | Eligibility: owner, assigned provider, ineligible provider (M-1), admin, companion, other user, unclaimed booking |
| VER-BE-02 | `RTC_ENABLED=false`: every RTC route 404; pages identical to LNK behaviour |
| VER-BE-03 | Join: time window, channel, mode (beneficiary only, first join), error codes |
| VER-BE-04 | Grant lifecycle: superseded, activation binding to the browser session, foreign session refused, connect window |
| VER-BE-05 | Admission: cookie, token, origin, revoked grant, ended generation, loopback-only |
| VER-BE-06 | Revocation hooks: cancel, reschedule, reassign, close → generation `ending`, grants revoked, same transaction |
| VER-BE-07 | Re-provisioning after reschedule and reassign (new generation; old one ended) |
| VER-BE-08 | Fallback: R10 blocked until verified; LNK accepts the link only after it; sticky `link` (N-04) |
| VER-BE-09 | LNK guard: `setMeetingLink` refused while the channel is `rtc` |
| VER-BE-10 | Extension end-to-end with the media server faked: confirmed, `not_confirmed` with revert, idempotent `request_id` |
| VER-BE-11 | Capacity: an extension blocks a later hold, confirm, admin create, reschedule and assign that overlap `effective_ends_at + buffer` (D-09-C03, C10) |
| VER-BE-12 | Capacity release: verified early end, revert, unverified end keeps the reservation (D-09-C07) |
| VER-BE-13 | Webhooks: signature failure stores nothing; duplicate id ignored; no booking or result change |
| VER-BE-14 | Independence: meeting events never change booking status or session results (D-06-C09) |
| VER-BE-15 | Audit: admin end and fallback write `audit_logs` without URLs or tokens |
| VER-BE-16 | Enforcer: claims due generations, verifies deletion, retries on failure, keeps `ending` when unverified |
| VER-BE-17 | No secrets: assert no raw token, join id or cookie in DB tables or logs after a full flow |
| VER-BE-18 | **Pinning (N-02):** confirmation with effective default `rtc` creates generation 1 in the same transaction; with `link`, or with the switch off, creates none; both booking paths (`confirm`, `createForBeneficiary`) |
| VER-BE-19 | **Setting toggles (N-02-C06):** link → rtc → link → rtc; each existing booking keeps the channel of its confirmation; external links are never deleted (C07) |
| VER-BE-20 | **Emergency disable and re-enable (N-02, §6.4):** live meeting ended with `rtc_disabled`; pinned bookings show `rtc_unavailable`; bookings confirmed during the outage stay `link` after re-enable; pinned bookings resume `rtc` |
| VER-BE-21 | **Reschedule and reassign under pins:** an `rtc`-pinned booking stays `rtc`; a `link`-pinned booking stays `link`, whatever the current setting |
| VER-BE-22 | **Buffer exactness (N-03):** with a 10-minute buffer and a 15-minute extension, a slot at `effective_end + 9 min` is refused and at `+10 min` allowed; the buffer is not counted twice; extension refused on conflict (`conflict`) |
| VER-BE-23 | **F-01:** a booking closed or cancelled during an extended meeting still blocks capacity until release |
| VER-BE-24 | **Permanent fallback (N-04):** no grant after the claim; link form locked until verified; verification needs two absent reads; no return to RTC after reschedule, reassign or setting change; status, result and `ends_at` unchanged; audit row with actor and reason |
| VER-BE-25 | **F-02:** after a fallback with an accepted extension, both panels show the link until `effective_ends_at`, then hide it; LNK removal hooks unchanged |
| VER-BE-26 | **Tokens (N-05-C11):** no `roomAdmin`, `roomCreate`, `roomList` or recording grants; publish and subscribe absent before activation; TTL bound |
| VER-BE-27 | **Settings card (N-01):** only an active administrator can change it; change audited with reason; switch state read-only; no key, secret or server address in the response or the HTML |
| VER-BE-28 | **`rtc_settings` (C-01-C05 to C08, C10, C12):** the migration creates exactly one row with `link`; a second row is refused (`unique(singleton)`); a non-administrator gets 403/404; a change writes the row and exactly one audit row; a no-op and a `409 stale` write nothing; a forced failure after the update rolls back both writes; no existing booking's channel changes; the table and the response hold no secret |
| VER-BE-29 | **Setting read and failure rules (C-01-C04, C11):** with `RTC_ENABLED` false the setting is not read (a missing table or row does not affect confirmation); with the row missing or invalid, a confirmation is pinned to `link`, logs `rtc_setting_unreadable` with the booking id, and pinned bookings keep their channel; R12 `PUT` gives `503`; a database error on the read, or a failing pin insert, rolls back the whole confirmation (booking stays `held`, no row) |
| VER-BE-30 | **History is not state (C-01-C07):** deleting or editing `meeting_channel_changed` audit rows in a test does not change the effective default; the readiness-page mismatch check (T-26) warns and changes nothing |

### 3.3 Concurrency (MariaDB only, targeted)
| ID | Covers |
|---|---|
| VER-DB-01 | Two parallel `ensure()` calls → one generation (unique `active_booking_id`) |
| VER-DB-02 | Two parallel extensions → one success |
| VER-DB-03 | Extension vs booking hold for the same provider and overlapping time → exactly one succeeds, never both (D-09-C04, C09) |
| VER-DB-04 | Extension vs admin exceptional booking → same as DB-03 (D-09-C10) |
| VER-DB-05 | Extension vs termination → never both |
| VER-DB-06 | Lock-order check: no deadlock across hold, confirm, reschedule and extension under repeated parallel runs |
| VER-DB-07 | Migrations: migrate, rollback, migrate (D-06-C10). **Four migrations** with `--step=4`; re-applying recreates `rtc_settings` with `link` (C-01-C14). On SQLite and MariaDB |
| VER-DB-08 | Two parallel activations of grants for the same role → one live connection (`live_key`) |
| VER-DB-09 | **Confirmation vs setting change (N-02-C08, C-01-C09):** parallel runs on the `rtc_settings` row (shared versus exclusive); each confirmation pins exactly the value valid at its commit order; no deadlock. Also two administrators changing at once: one succeeds, the other gets `409`. Real row locks: MariaDB only; the SQLite run checks the serialized outcome |
| VER-DB-10 | **F-03 locking read:** an extension committed while a confirmation waits on the provider lock is seen by that confirmation |
| VER-DB-11 | **Fallback vs join (N-04-C04):** parallel R10 and R3 → never a grant after the claim |

### 3.4 Integration (local LiveKit, loopback; developer machine)
| ID | Covers |
|---|---|
| VER-IT-01 | Real LiveKit 1.13.11 with `auto_create: false`: create room, join, activate, delete, verify |
| VER-IT-02 | Deadline record write and read-back; agent ends the room at the deadline without ANIS |
| VER-IT-03 | Webhook signatures from the real server verified by ANIS |
| VER-IT-04 | Caddy `forward_auth` to ANIS admission; `/twirp` and admin paths return 404 |

### 3.5 Browser (manual, local; two browsers on one machine, and a phone on LAN where needed)
| ID | Covers |
|---|---|
| VER-FE-01 | Device check: preview, level meter, device switching, permission denial, audio-only |
| VER-FE-02 | Join, audio and video, mute and camera toggles, in-call device switch |
| VER-FE-03 | Countdown from server time; 5- and 1-minute warnings |
| VER-FE-04 | Extension UI (provider) and banner (beneficiary) |
| VER-FE-05 | Reconnection: network off and on, page reload, second tab of the same user |
| VER-FE-06 | End states by reason; no rejoin after the end |
| VER-FE-07 | RTL, responsive (phone, tablet, desktop), keyboard and screen reader basics, reduced motion |

### 3.6 Linux operational (association server; RTC-DEC-21; nine areas)
| ID | LB | Covers |
|---|---|---|
| VER-LNX-01 | LB-01 | From an outside network: 7880, 3306 and the admin paths are unreachable; only the listed ports are open |
| VER-LNX-02 | LB-02 | `key_file` and env file ownership and modes; secrets absent from process lists and logs |
| VER-LNX-05 | LB-05 | NTP synchronised; skew alert fires when forced |
| VER-LNX-06 | LB-06 | Auto-create off; the guard refuses service when it is turned on |
| VER-LNX-07 | LB-07 | Agent and supervisor as systemd services; restart on failure; heartbeat alert (OBS-01 pattern) |
| VER-LNX-08 | — | Resource limits per service; monitoring of CPU, memory and network (D-10-C05, C08) |
| VER-LNX-09 | — | Backup and restore of the database; no resurrection of ended generations; pins preserved |
| VER-LNX-10 | — | Separate secrets per purpose and environment (N-05-C01 to C09); leak-response drill on a test pair |
| VER-LNX-11 | — | Development-team access path from Palestine (N-06-C16, C17): named accounts, allow-listed sources, logging; no access to beneficiary data. **Separate track; not a user test** |

### 3.7 Internet connectivity and TURN
**Primary scenario: Saudi Arabia ↔ Saudi Arabia (N-06-C09, C18).** The earlier v0.1.0 wording "Palestine ↔ Saudi Arabia or two Palestinian ISPs" is corrected by the owner's geographic clarification.

| ID | LB | Covers |
|---|---|---|
| VER-NET-01 | LB-04 | Beneficiary and provider **inside Saudi Arabia** on two independent networks (different carriers, mobile and fixed), audio and video, 30 minutes |
| VER-NET-02 | LB-04 | Reconnection after network loss and a network switch (Wi-Fi ↔ mobile data) on Saudi networks (N-06-C11) |
| VER-NET-03 | LB-03 | Forced relay over TURN/UDP on Saudi networks; relay use confirmed in the ICE statistics (N-06-C10) |
| VER-NET-04 | LB-03 | UDP blocked → TURN/TLS on 5349; relay confirmed. If it fails while 443 is reachable, the result is the trigger for the 443 decision (N-06-C12) |
| VER-NET-05 | — | Measurement record per network: carrier, ICE type chosen (host, srflx or relay), RTT, packet loss and bitrate. **Turns the TURN-TLS inference into evidence** |
| VER-NET-06 | LB-09 | Route observation (traceroute and ICE candidate addresses) for each Saudi test network: whether media and signalling paths stay inside Saudi Arabia. **Evidence for the legal review, not a guarantee** |
| VER-NET-07 | — | **Separate track:** development team in Palestine → association server, for development and authorized demos (N-06-C16). Never counted for VER-NET-01 to 04 |

### 3.8 Failure injection
| ID | Covers |
|---|---|
| VER-FI-01 | ANIS stopped during a session → agent ends it at the deadline; no new joins |
| VER-FI-02 | Agent stopped → ANIS enforcer ends it; alert |
| VER-FI-03 | LiveKit API blocked at the deadline → retry, alert, capacity kept, overrun recorded (RTC-DEC-19) |
| VER-FI-04 | Media-server write fails during extension → revert; session ends at the earlier time |
| VER-FI-05 | Crash between commit and room deletion → enforcer completes on restart |
| VER-FI-06 | Fallback with the media server unreachable → stays blocked, reason shown; reschedule possible (N-04-C11, O-02) |

### 3.9 Operations and manual acceptance
| ID | Covers |
|---|---|
| VER-OPS-01 | LB-10: written procedures; key-compromise exercise (KEY-03 behaviour known and accepted) |
| VER-MAN-01 | Integrated Demo walkthrough with synthetic accounts, on the association server, before any association demo |
| VER-REG-01 | Full regression: booking, LNK and session-result suites on SQLite, then MariaDB once at the RTC-06 closure (testing policy) |

## 4. Acceptance criteria per stage
| Stage | Accepted when |
|---|---|
| RTC-06 Backend | VER-UN, VER-BE (01 to 30) and VER-DB (01 to 11) all pass; RTC05-V01 to V04 (§4A) each shown with evidence; VER-IT-01 to 04 pass locally; VER-REG-01 passes; `RTC_ENABLED=false` default verified; implementation and test report delivered (D-12-C04) |
| RTC-07 Frontend | VER-FE-01 to 07 pass on the supported desktop browsers and one Android and one iOS device; no regression in RTC-06 tests |
| Linux verification | VER-LNX, VER-NET-01 to 04 (Saudi networks) and VER-FI pass on the association server; VER-NET-05 and 06 recorded; VER-NET-07 and VER-LNX-11 recorded separately; LB-01 to LB-07 closed only with this evidence and owner acceptance |
| Integrated Demo | All of the above; VER-MAN-01 passes; association approval for the demo recorded (D-03) |
| RTC MVP | Integrated Demo plus screen sharing (RTC-FR-22) tests, RTC-OUT-10, monitoring, and the compatibility matrix (RTC-DEC-10) |
| Production readiness | MVP plus load test, security acceptance (RTC-10), LB-08 to LB-10 closed, legal and association approvals |

The existing acceptance criteria RTC-AC-01 to 21 map to these tests in [ANIS-RTC-005-SCOPE-TRACEABILITY.md](ANIS-RTC-005-SCOPE-TRACEABILITY.md) §5.

## 4A. Mandatory verification requirements for RTC-06 acceptance (owner, 2026-12-10)
Set by the owner with the final acceptance of RTC-05 («ANIS — RTC-05 Official Documentation Registration Authorization»). **These are future verification requirements, not results:** nothing here has been run, and none is PASS. RTC-06 is not accepted until each is shown with evidence.

| ID | Requirement (owner) | Covered by | Evidence expected at RTC-06 |
|---|---|---|---|
| RTC05-V01 | Prove that the `singleton` constraint prevents more than one valid setting row | VER-BE-28; [database](ANIS-RTC-005-DATABASE.md) §3.4 | A second insert, through the model and as a raw insert, is refused by `unique(singleton)` on SQLite and MariaDB; the table holds exactly one row after migrate, rollback and migrate |
| RTC05-V02 | Verify the lock order and the safety of concurrent transactions, especially on MariaDB, and handle possible deadlocks | VER-DB-09; database §5.1 (step 6a) | Parallel confirmations and setting changes on MariaDB with real row locks: no deadlock in the documented order; each confirmation pins the value valid at its commit order; if MariaDB still reports a deadlock, the transaction rolls back whole and the outcome is recorded, not hidden |
| RTC05-V03 | Prove that the second concurrent administrative request is refused with `409`, and that the lock alone is not taken as enough for this | VER-DB-09, VER-BE-28; [contracts](ANIS-RTC-005-CONTRACTS.md) R12 | Two administrators submit the same `expected_current`: one succeeds and the other gets `409 stale` with no row and no audit write. The test shows the refusal comes from the `expected_current` comparison made under the lock; a run without that comparison must fail the test |
| RTC05-V04 | Verify that migration rollback is safe and that existing meeting-channel pins are not lost | VER-DB-07; database §7 | Rollback `--step=4` and re-apply on SQLite and MariaDB, with the setting reset (O-05) shown. **Open point for RTC-06:** the rollback in database §7 drops `booking_rtc_sessions`, which holds the pins, so as written a rollback loses them. RTC-06 must show how V04 is met before acceptance (for example a pre-rollback check or export of pins), and bring that choice to the owner; this document does not decide it. No pin may be lost or changed silently |
## 4B. Open observations from the RTC-06 group reviews (owner, 2026-12-11)
Recorded by the owner with the conditional acceptance of the second implementation group («ANIS — RTC-06 Group 2 Acceptance & Group 3 Authorization»). **Open requirements, not results:** none is closed without verification evidence, and RTC-06 is not accepted while any is open.

| ID | Requirement (owner) | Context | Evidence expected |
|---|---|---|---|
| RTC-G2-OBS-01 | Prove that the original provider's capacity cannot be lost on a reschedule or reassignment while a meeting is active or its end is unverified, including concurrent cases and time boundaries | The hook of a reschedule or reassignment claims the generation's end, and its hold counts against the booking's current time and provider. Both operations refuse a booking whose start has passed, and a room is created only from the start time | Tests on the boundary minutes around the start and in parallel on MariaDB, showing that no reschedule or reassignment releases or moves the original provider's capacity while a room may exist |
| RTC-G2-OBS-02 | Assess the effect of bookings that hold capacity on the least-busy provider choice, within the completion of B7 | `leastBusy()` counts active bookings only; a booking closed or cancelled during a meeting that still holds capacity (F-01) blocks time but is not counted | A decision with its reasoning, and tests of the chosen behaviour |
| RTC-G2-OBS-03 | Verify the lifecycle of the rollback named lock: its release on failure or on a lost connection, and the recovery procedure after a partial rollback | `RtcRollbackGuard` holds a MariaDB named lock across the four `down()` calls; DDL is not atomic (V04-C03, C04 PARTIAL) | Tests for release on refusal, on an exception and on a closed connection; a written recovery procedure for a partial rollback, verified on the test database |

## 4C. Evidence from RTC-06 group 3 (2026-12-11; not yet accepted by the owner)
**Scope of this evidence:** ANIS code with an in-memory media server (`tests/Support/FakeRtcProvider.php`) whose tokens are signed and checked by the real `LiveKitProvider` code. **No real LiveKit, Caddy or TURN was run.** Nothing below closes a criterion that needs the media path (REPLAY-02 FAIL, SPK-17 FAIL, SPK-15 PARTIAL, LB-01 to LB-10, VER-INT, VER-LNX, VER-NET stay as they were).

| Item | Status after group 3 | Evidence |
|---|---|---|
| CT-01-C01 to C12 | Implemented; tested at code level | `RtcJoinFlowTest` (SQLite): cookie attributes and no `Domain`, single use, 31 s → `410`, wrong origins incl. `null` and look-alike hosts, wrong host, preflight, GET `405`, code in URL ignored, wrong nonce, another grant's code, another browser session, eligibility change and booking close between issue and exchange. `RtcConcurrencyTest` (MariaDB): one code in three parallel processes → exactly one cookie |
| CT-01-C13 | Implemented | Three configured host names, distinct and under one parent, else every RTC route `404`. No name adopted; no DNS change |
| F-01 (real service) | Tested at code level | Close during an extended meeting keeps the extended time and buffer held (SQLite); extend vs close in parallel, three rounds (MariaDB): either extended and held, or ended and not extended |
| F-03 | Tested at code level | Capacity races (hold, staff booking vs extension) now run the real `RtcExtension` on MariaDB: no double booking, no deadlock |
| VER-DB-02 | Tested (MariaDB) | Two parallel extensions → one `extended`, one `already_extended`, one accepted event |
| VER-DB-08 | Tested (MariaDB) | Two activations of the same role → one `live_key` |
| RTC05-V02 | Extended, still **PARTIAL** | Mixed extension, staff booking, hold and close in parallel, three rounds: no deadlock reported. Not a load test; V02 needs the owner's review |
| RTC05-V04 | **Open** (unchanged) | No change in group 3 |
| Room name and the deadline agent | Checked | `room_name` is 32 hex characters, so `room_name-g<n>` has one suffix, at most 44 characters, and matches the agent's `/-g(\d+)$/`. Test: `^[0-9a-f]{32}-g1$` |
| `request_id` in event detail | Contract conflict resolved | Contracts §3.4 needs it; Database §3.3 allow-list did not list it. Added to the allow-list (Database 0.3.0) |

**RTC-G2-OBS-01 — evidence, proposed for closure by the owner:**
- `BookingAdmin` refuses reschedule, reassignment and cancellation with `started` from `starts_at`, under the booking lock; a room is created only by a join at or after `starts_at` (join refuses `too_early` before).
- Test at 1 s before the start: join refused; reassignment ends the generation immediately with no room (`room_created_at` null).
- Test after the start, joined and extended: reschedule, reassign and cancel all refused `started`; time, provider, generation and held capacity unchanged.
- The parallel case is the existing MariaDB test of a reschedule racing a confirmation (group 2) plus extend vs close above. A reschedule racing a join at exactly `starts_at` was not run in parallel; both decide under the booking row lock.

**RTC-G2-OBS-02 — decision and evidence:** `leastBusy()` keeps counting active bookings only. Reason: it orders providers who are already free; whether a provider is free is decided only by `freeProviders()`, which does see held capacity. Counting a held booking would change the fairness order for a meeting that no longer exists as a booking. Test: a provider with only a held (closed, extended) meeting is blocked over the held time and still counts zero bookings in `leastBusy()`. The reasoning is in the method's PHPDoc. **For the owner to accept or change.**

**RTC-G2-OBS-03 — evidence and recovery procedure:**
- Tested on MariaDB in a separate process holding the named lock: (a) the process ends after an exception → lock free; (b) the process is killed (lost connection) → lock free within 10 s; afterwards the setting can change again. Release on a refused rollback is covered by the group 2 rollback tests.
- **Recovery after a partial rollback** (a failure between two drops): 1. confirm no rollback runs (`SELECT IS_USED_LOCK('anis_rtc_rollback:<database>')` is null); 2. `php artisan migrate:status` shows which RTC migrations are still applied; 3. run `php artisan migrate` to re-create the dropped tables (they were empty, because the guard refused any rollback with data); 4. check the `rtc_settings` row is `link`. **Not yet verified by an injected failure between two drops**, so OBS-03 stays **PARTIAL**.

**Owner review of group 3 (2026-12-11, «ANIS — RTC-06 Group 3 Acceptance & Group 4 Authorization"):** accepted at the level of code and tests (B2, B6, B7, CT-01 staged, F-01 and F-03 with the simulated media server, room name, the amend, `request_id`). Status after the review:
- OBS-01 **PARTIAL** until a join racing a reschedule or reassignment at the start boundary is tested.
- OBS-02 **closed** within its scope (the `leastBusy` / `freeProviders` separation is accepted).
- OBS-03 **PARTIAL** until recovery after a real failure during a rollback is tested.
- V02 and V04 **PARTIAL**.
- CT-01-C04 final verification **open**: holding the code and the nonce together is not by itself independent proof of the original browser session.
- **New requirement:** verify that no media can be published or received before R4 succeeds (needs the real media server).
- `admission_hash` accepted on condition that the exchange state and the admission state are kept apart. Evidence: `test_the_exchange_state_and_the_admission_state_never_stand_for_each_other` (the code, join id or nonce never admit before the exchange; after it the cookie is not accepted as a code and the spent code is not accepted as a cookie). The separation is cryptographic: the exchange form is an HMAC with the application key that no cookie hash can equal without a SHA-256 preimage.

**Amendment of the group 2 commit (documented at the owner's request):** the commit message of group 2 was corrected once with `git commit --amend` (reflog: `9476b5a` → `85dbc24`). Both commits have the same tree `ec8a445ae7870cf300f78af851a0f7d3251d3b72` and the same parent `a444ff5`, so the content did not change. No further amend was made.

## 4D. Evidence from RTC-06 group 4, B8 and B9 (2026-12-11; not yet accepted by the owner)
**Scope:** ANIS code with the simulated media server and webhooks signed in the tests with the test key pair. **No real LiveKit, Caddy, deadline agent or TURN was run**; every criterion that needs the media path stays open.

| Item | Status after group 4 | Evidence |
|---|---|---|
| VER-BE-25, F-02 (B8) | Implemented; tested at code level | `MeetingDisplayEndTest`: after a switch to the external link with an accepted extension, the provider dashboard and both beneficiary pages show the link until `effective_ends_at` and hide it from that second; without an extension, after a time change, or for other end reasons the end stays `ends_at`; the list scopes follow the same end; cancellation still removes the link. `ends_at` never changes. The switch itself (R10) is B10 |
| VER-BE-16, enforcer (B9) | Implemented; tested at code level | `RtcEnforcerTest`: claim exactly at the effective end (extended end when extended); end only after the room is verified absent; unverified → stays `ending`, capacity held, `end_unverified` with attempt and overrun, critical log at most every 10 s, ended once the media server answers; booking-change ends closed by the enforcer with early release; a switch to the link needs two absent reads ≥ 2 s apart and keeps capacity until its effective end; `RTC_ENABLED=false` ends live meetings and keeps every pin; deadline record reconciled with a higher sequence; an extension left `pending` by a crash is confirmed after 30 s, one in flight is left alone (VER-FI-05 at code level); the sweep removes unknown identities, copied joins and connections not activated in time |
| No revival after the end | Implemented; tested | A join after a deadline end returns `ended` and creates no generation; only a reschedule or reassignment provisions a new one (`RtcJoin::REPROVISIONED_AFTER`) |
| VER-BE-13, webhooks (B9) | Implemented; tested at code level | `RtcWebhookTest`: wrong key, wrong issuer, expired, wrong body hash, no signature → `401` and nothing stored; malformed → `422`; duplicate id stored once; loopback only; off with the switch; an event of an earlier generation or older than its generation has no effect; `room_finished` ends an `ending` meeting only through the verified close |
| VER-BE-14 | Tested | Enforcer and webhooks change no booking row and record no session result |
| VER-UN-06 | Implemented; tested | Unknown keys dropped; e-mail, JWT-shaped and secret-length values dropped |
| Real row locks (MariaDB) | Tested | Three enforcers at once → one claim, one verified end; enforcer vs closing the booking at the deadline, three rounds → one claim, no deadlock; one webhook delivered three times in parallel → stored once |
| RTC-G2-OBS-01 | Boundary race tested; proposed for closure by the owner | MariaDB, eight rounds of a provider join racing a reschedule or a reassignment with each process's clock crossing `starts_at` during the race. Observed both orders: the change first (join `too_early` or `not_found`, no grant, no room) and the join first (change refused `started`, time and provider unchanged). Never both. The interleaving "join phase 1, then the change, then join phase 2" was not observed; by design phase 2 refuses it (`media_unavailable`) and the room it may have created has no grant and carries the old deadline record |
| Full SQLite suite | Ran | One failure found and fixed: the CSRF guard test listing the routes allowed to skip CSRF did not include the RTC routes added in group 3 (already committed in `6c4f70f`), and the R13 preflight route had no name. Now named and listed |

**Still open:** CT-01-C04 final verification; media blocked before R4 (needs the real media server); OBS-03 recovery after a real failure during a rollback; V02 and V04 PARTIAL; REPLAY-02, SPK-17, SPK-15; LB-01 to LB-10; the enforcer's timing against a real deadline agent and LiveKit (VER-FI-01 to 05 on Linux).

## 5. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version (RTC-05) |
| 0.2.0 | 2026-12-10 | VER-BE-18 to 27 (pinning, toggles, emergency disable, buffer exactness, F-01, permanent fallback, F-02, tokens, settings card); VER-DB-09 to 11; VER-LNX-10, 11; VER-FI-06; Internet tests refocused on Saudi ↔ Saudi with VER-NET-06 (route) and VER-NET-07 (developer track) |
| 0.2.1 | 2026-12-10 | C-01: VER-BE-28 to 30 (`rtc_settings`, read and failure rules, history is not state); VER-DB-07 four migrations; VER-DB-09 on the setting row and two administrators. Nothing run |
| 0.2.2 | 2026-12-10 | Registration (N-07) after the owner's final acceptance: status set to «Completed — Owner Accepted (Architecture & Design)»; no design change; new §4A records RTC05-V01 to V04 as RTC-06 acceptance requirements (not run); the RTC-06 row in §4 now names VER-BE 01 to 30 (it still said 01 to 27 after C-01 added 28 to 30) and §4A |
| 0.2.3 | 2026-12-11 | §4B: open observations RTC-G2-OBS-01 to 03 recorded from the owner's group 2 review; no change to §1 to §4A |
| 0.2.5 | 2026-12-11 | §4C: owner review of group 3 recorded (OBS-02 closed; admission_hash separation evidence). §4D: group 4 evidence (B8, B9, OBS-01 boundary race, CSRF guard fix). Simulated media server only; no criterion closed on simulation |
| 0.2.4 | 2026-12-11 | §4C: group 3 evidence (CT-01, F-01, F-03, VER-DB-02, 08, V02 extension, OBS-01 to 03, room name, amend record). Simulated media server only; no criterion closed |
