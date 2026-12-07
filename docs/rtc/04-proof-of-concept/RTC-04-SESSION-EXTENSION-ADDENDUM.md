# ANIS-RTC — RTC-04 Proof of Concept: Session Extension Addendum

| Field | Value |
|---|---|
| Document | RTC-04 PoC Session Extension Addendum (no formal document ID assigned) |
| Version | 0.2 (2026-12-07: owner manual acceptance recorded, §3A; limitations L-4, L-6 and L-10 updated) |
| Status | **Session Extension — Core Manual Functional Acceptance: Owner Accepted.** This is not final PoC acceptance, production readiness, association approval, or authorization to integrate RTC into the booking engine. Isolated technical experiment; not production, not a pilot |
| Date | 2026-12-07 (first issue 2026-12-06) |
| Authorization | Owner instruction «ANIS RTC PoC — Session Extension» (2026-12-06) |
| Policy source | RTC-DEC-07, revision of 2026-12-06: [decision matrix §3](../01-requirements/RTC-DECISION-MATRIX.md) |
| Related | [Setup guide](RTC-04-POC-SETUP-GUIDE.md) §7A (owner steps); [Test matrix](RTC-04-TEST-MATRIX.md); [Technical report](RTC-04-TECHNICAL-REPORT.md) |

## 1. Four things kept apart
| Layer | State |
|---|---|
| Owner-approved engineering and functional policy | Approved: rules EXT-R01 to R14 in the decision matrix §3.2 |
| Association operational approval | **Pending** (AQ-RTC-04, widened on 2026-12-06) |
| PoC verification | Done here, in the isolated PoC, with synthetic identities and **synthetic scheduling fixtures** |
| Production booking-engine integration | **Not started, not authorized.** Nothing in ANIS application code, the booking engine or LNK was touched |

## 2. What was built in the PoC
All of it is inside `F:\ANIS-RTC-04-POC\harness` (outside this repository). No new dependency was added.

| Part | Behaviour |
|---|---|
| Two end times | `ends_at` keeps the original scheduled end and is never written again. `effective_ends_at` is the authoritative end. Token issue, join eligibility, countdown, expiry and termination all read the effective end |
| Eligibility (server-side, server clock) | Role is the provider; duration is 5, 10 or 15; the session is active and not past its effective end; it has started; no earlier extension; now is within the final 300 s; the new end does not pass the next booking start or the end of provider availability |
| Atomic application | One conditional `UPDATE` that succeeds only if the row is still active, not yet extended, not expired and inside the window. Of any number of simultaneous requests one can match |
| Termination safety | The termination process reads the effective end on every pass; nothing is scheduled in advance, so no earlier timer can fire. It first claims the room (`active → ending`) in one conditional `UPDATE`; extension needs `active`, so the two cannot both win. Administrative termination claims the room the same way (`active → terminating`) before calling the media server |
| Continuity | The room, its generation and both media connections are untouched. No token is reissued. The media server is told nothing except a room-metadata note |
| Notification | After a successful extension the harness updates the LiveKit room metadata; both pages receive that event over the existing connection and then read the authoritative state from the application. A 3 s state poll is the fallback. No additional real-time component |
| Audit | Table `poc_extension_audits`: room, generation, role, synthetic identity, requested minutes, outcome, reason, scheduled end, effective end before and after, server time, channel. No token, credential or media |
| Interface | Provider page only: panel «تمديد الجلسة» with «5 دقائق إضافية», «10 دقائق إضافية», «15 دقيقة إضافية»; active only when connected and inside the window; durations that would conflict stay inactive. The panel is not rendered at all in the beneficiary page |
| Synthetic fixtures | The control page can attach to a room a synthetic "next booking starts N seconds after the end" and a synthetic "provider availability ends N seconds after the end". They stand in for the booking engine |

Messages used: «تم تمديد الجلسة بنجاح»; «تم تمديد الجلسة لمدة 10 دقائق إضافية» (beneficiary: followed by «يمكنك المغادرة في أي وقت»); «لا يمكن تمديد الجلسة بسبب تعارض المواعيد»; «تم استخدام التمديد المسموح لهذه الجلسة»; «لا يمكن تمديد جلسة منتهية»; «يتاح التمديد في الدقائق الخمس الأخيرة من الجلسة».

## 3. Extension verification
Automated, Chrome 158 headless, synthetic media. Evidence: `F:\ANIS-RTC-04-POC\evidence\results-ext.json` (final run), `results-ext-S10.json` (audit check), `results-ext-run1.json` (first run, kept), `screens\EXT-*.png`. The suite was run twice in full; the table shows the final run. In the first run the interruption test sampled at the wrong moment and the audit check was too strict about requests that lose a race; both were corrected in the test script, not in the PoC. Statuses and method limits as in the test matrix §1.

| ID | Scenario | Observed | Result |
|---|---|---|---|
| EXT-01 | Extension before the window | 400 s session, request ≈390 s before the end: refused «too_early», end unchanged, buttons inactive | PASS |
| EXT-02 | Provider extends by 5 minutes | Pressed in the interface: accepted; effective end = scheduled + 300 s; scheduled end preserved | PASS |
| EXT-03 | By 10 minutes | Accepted; + 600 s | PASS |
| EXT-04 | By 15 minutes | Accepted; + 900 s. Values 20, 0, −5 refused | PASS |
| EXT-05 | Both countdowns updated | Both pages within 1 s of the server value | PASS |
| EXT-06 | Audio and video stay connected | Same room and generation; no disconnect or reconnect event on either side; audio packets and video frames kept increasing on both sides | PASS |
| EXT-07 | Beneficiary notified | Arabic notice with the duration about 1.5 s after the provider's click, delivered by the room-metadata event; leave button active | PASS |
| EXT-08 | Beneficiary cannot extend | No control in the page source; direct request refused (403), end unchanged | PASS — see limitation L-1 |
| EXT-09 | Second extension | 5, 10 and 15 all refused «تم استخدام التمديد المسموح لهذه الجلسة»; end unchanged | PASS |
| EXT-10 | Concurrent requests | 12 HTTP requests together: 1 accepted. 8 separate processes released within ≈0.2 s: 1 accepted, 7 refused, one accepted audit row | PASS — see L-3 |
| EXT-11 | Conflicting next booking | **Simulated.** Next booking 7 min after the end: 10 and 15 refused, 5 accepted. Back-to-back: all refused. Availability ending 200 s after the end: refused | PASS (simulated) — see L-2 |
| EXT-12 | After expiry | Refused «لا يمكن تمديد جلسة منتهية»; nothing reopened | PASS |
| EXT-13 | After administrative termination | Refused, same message; room not recreated | PASS |
| EXT-14 | Original deadline does not close the session | 9 s past the original end: room open, both present on the media server, media flowing, termination log silent | PASS |
| EXT-15 | Automatic end at the updated deadline | Room deleted ≈0.5 s after the updated end; both disconnected (room deleted); verified gone on the media server. The 5-minute and 1-minute warnings appeared again for the new end | PASS — depends on the termination process (POC-SEC-10) |
| EXT-16 | Administrative termination after extension | ≈10 minutes before the extended end: room deleted, verified, both disconnected in ≈0.41 s | PASS |
| EXT-17 | Reconnection under the updated deadline | After the original end the beneficiary reopened the page and joined; the provider's signalling connection was dropped on purpose and recovered; both present on the media server | PASS — see L-4 |
| EXT-18 | Rejoin after the updated deadline | No token; replay of the last token refused; join button inactive; countdown 00:00 | PASS |
| EXT-19 | Audit | All 87 rows written by the two full runs: 13 accepted, 74 rejected across seven reasons; all fields present; consistent with room state; never more than one accepted row per room; 7 rows are requests that passed the first check and then lost a race, correctly recorded as rejected; no secret value and no token-shaped string | PASS |
| EXT-20 | Regression of the existing PoC tests | See §5 | See §5 |

## 3A. Owner manual acceptance (recorded 2026-12-07)
**Session Extension — Core Manual Functional Acceptance: Owner Accepted.** Source: owner instruction «ANIS RTC-04 PoC — Security Remediation and Final Verification» §2. The owner manually verified and accepted:

| # | Accepted observation |
|---|---|
| 1 | Extension controls appear only on the provider interface |
| 2 | The controls are disabled before the final five-minute window |
| 3 | The controls are available during the window |
| 4 | A ten-minute extension was applied |
| 5 | Both countdowns reflected the extension |
| 6 | Both participants were notified |
| 7 | The room identifier and generation were unchanged |
| 8 | Both participants remained connected with visible video |
| 9 | The session stayed active beyond the original deadline |
| 10 | The session ended automatically at the updated deadline |
| 11 | Rejoining after the updated deadline was rejected |

The manual testing is **not** claimed to prove: uninterrupted media transport, audible audio, real booking-conflict enforcement, production authorization, or independent-device compatibility. The automated evidence of §3 (EXT-01 to EXT-19) is preserved unchanged and was re-run after the security remediation: 19 PASS. The manual tests were not repeated; the remediation changed the join step (a connection is now authorized by the application before it carries media) but not the extension rules, the countdown, the notifications or the end-of-session behaviour.

## 4. Findings from the owner's manual testing
Reported by the owner, recorded as reported. They are **owner observations**, not results produced by the automated runs.

| # | Owner observation | Classification | Action |
|---|---|---|---|
| M-1 | Two-way video was seen | Manual observation, video only | Recorded. **Audible audio and independent-device verification are not claimed**: no evidence was supplied for either |
| M-2 | Administrative termination and refusal of rejoin worked | Manual functional pass | Recorded; consistent with POC-SEC-06 and EXT-16 |
| M-3 | Automatic expiry and refusal of rejoin were seen | Manual functional pass | Recorded; consistent with POC-SEC-09 and EXT-15 |
| M-4 | The one-minute warning was seen | Manual functional pass | Recorded |
| M-5 | The join button stayed active after administrative termination | **Confirmed interface defect** (the server refused the join; only the button was wrong) | **Fixed.** The page now reads the session state and disables the button with a status line. Test UI-01: PASS |
| M-6 | The countdown stayed frozen after administrative termination | **Confirmed interface defect** | **Fixed.** Countdown shows 00:00 when the session is not active. Test UI-02: PASS |
| M-7 | A removed participant could rejoin | **Not a defect of removal.** The control used was a temporary removal, which leaves access in place | The control page now offers two separate actions. Temporary removal: verified absent on the media server, may rejoin (KICK-01, PASS). Explicit revocation: verified absent, join inactive, new token refused (KICK-02, **PARTIAL**: a token issued before the revocation is still accepted by the media server until it expires — the known POC-SEC-04 risk) |
| M-8 | Unplugging the Internet did not interrupt the session | Expected: both browsers and the server are on one machine over loopback. **Not evidence of reconnection** | A controlled interruption was run instead (NET-01 below) |

### 4.1 Controlled media interruption and recovery (NET-01)
The media-server process was frozen (no packet in or out) during a two-way video session, then resumed.

| Freeze | During | After |
|---|---|---|
| 5 s | Audio packets and video frames received: 0 | Media resumed without any reconnect event; both participants present on the media server |
| 20 s | 0 | Both clients reported «جارٍ إعادة الاتصال…» about 16 s into the freeze and reconnected about 2 s after the server resumed; media resumed; both present on the media server |

Result: **PASS** for this controlled local case. It is a real interruption of the media path, but produced on one machine. It is not a Wi-Fi or mobile-network change and involves no TURN or TLS; recovery on real networks remains unverified (test matrix NV-05, NV-07).

### 4.2 Server-side verification of disconnection
Every removal, revocation, termination and expiry test above reads the participant list or room list from the media server after the action (fields `participantsOnServer`, `roomOnServer`, `verified_gone`, `verifiedAbsent` in the evidence). No result rests on a page message alone. The control page button «تحديث الحالة» shows the same server-side list for manual checks.

## 5. Regression (EXT-20)
The complete earlier suite (`av.mjs` in Chrome and Edge, `sec.mjs`, `ops.mjs`) was run again after the change.

| Group | Tests | Result after the change | Result before |
|---|---|---|---|
| Audio and video, Chrome and Edge (A, B, D-PERM) | 28 | 28 PASS | 28 PASS |
| Security and lifecycle (POC-SEC) | 14 | 10 PASS, 2 PARTIAL (04, 12), 2 FAIL (06b, 10) | identical |
| Browser, layout, operations (D) | 8 | 6 PASS, 2 PARTIAL (D-NETWORK, D-SERVER-RESTART) | identical |
| **Earlier suite** | **50** | **44 PASS, 4 PARTIAL, 2 FAIL** | **identical** |

**EXT-20: PASS.** No earlier result changed. The two FAIL and four PARTIAL results are the open findings already reported (technical report §5); the extension work did not close them and did not add to them.

Whole PoC after this addendum: **74 automated tests — 67 PASS, 5 PARTIAL, 2 FAIL** (`evidence\INDEX.json`). The 24 new tests: 23 PASS, 1 PARTIAL (KICK-02).

## 6. Limitations and unresolved items
| # | Item |
|---|---|
| L-1 | **Provider identity is not authenticated in the PoC.** The role comes from the page address because the PoC has no accounts. EXT-08 shows the rule and the interface, not real authorization. In ANIS the check must be "authenticated user is the active, assigned provider of this booking" |
| L-2 | **Conflict checks are simulated.** Synthetic fixtures replace the booking engine. Real conflict detection, buffers, breaks, provider availability, and locking against a booking being created at the same moment are future integration work |
| L-3 | Concurrency was proven on SQLite on one machine. The same conditional update must be verified on the production database, together with the booking-side lock of L-2 |
| L-4 | A reconnect inside an existing media connection does not ask the application again. It is bounded only by the room being deleted at the effective end, so the effective end is enforced by deleting the room. **Updated 2026-12-07:** enforcement is now layered (termination process, separate sentinel process, web requests); the total-outage case remains open (WD-04, [security remediation report](RTC-04-SECURITY-REMEDIATION-REPORT.md) §6) |
| L-5 | Notification relies on LiveKit room metadata plus a 3 s poll. Delivery time was measured once, locally |
| L-6 | Tokens issued before a revocation remain acceptable to the media server until they expire. **Updated 2026-12-07:** such a token now yields no audio or video and the connection is removed within about 5 s; a replay can still briefly displace a connected participant ([security remediation report](RTC-04-SECURITY-REMEDIATION-REPORT.md) §4, §5). Token lifetime is also capped at the time left to the effective end |
| L-7 | No charge logic exists in the PoC, so "no automatic additional charge" is satisfied by absence; the rule must be restated when payments and RTC meet |
| L-8 | Effects on booking duration fields, session results, provider calendars, reminders and reports are not designed |
| L-9 | Human verification is still missing for audible audio, a second physical device, real networks and phones |
| L-10 | **Closed 2026-12-07:** the requirements baseline was regenerated as ANIS-RTC-001 0.2.2 with the rules as RTC-EXT-01 to RTC-EXT-14 and acceptance criterion RTC-AC-21 (Owner Requirements Baseline v1.1). The owner has not separately accepted the regenerated documents |
