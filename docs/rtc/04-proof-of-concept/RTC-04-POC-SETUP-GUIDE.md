# ANIS-RTC — RTC-04 Proof of Concept: Setup and Execution Guide

| Field | Value |
|---|---|
| Document | RTC-04 PoC Setup and Execution Guide (no formal document ID assigned) |
| Version | 0.3 (2026-12-07: sentinel process, join authorization, new tests, §7B) |
| Status | **Pending owner acceptance.** Isolated technical experiment; not production, not a pilot, not legal or association approval |
| Date | 2026-12-07 (first issue 2026-12-06) |
| Authorization | Owner instruction «ANIS — RTC-02 / RTC-03 Finalization and RTC-04 Isolated LiveKit OSS Proof of Concept» (2026-12-06) |
| Related | [Test matrix](RTC-04-TEST-MATRIX.md); [Technical report](RTC-04-TECHNICAL-REPORT.md); [Session extension addendum](RTC-04-SESSION-EXTENSION-ADDENDUM.md); [ANIS-RTC-002](../03-technology/ANIS-RTC-002-Technology-Infrastructure-Cost-Study.md) §19; [ANIS-RTC-003](../02-privacy-security/ANIS-RTC-003-Privacy-Security-Study.md) §20 |

## 1. What it is
Two browser pages exchange audio and video through a local LiveKit OSS server. A separate, isolated Laravel project (the "harness") issues tokens and calls the LiveKit server API. Everything uses synthetic identities. **The PoC source is not in the ANIS repository and uses none of its code, database, sessions, accounts or configuration.**

```
Synthetic beneficiary browser ──HTTP/fetch──▶ Isolated Laravel harness ──signed JWT / server API──▶ Local LiveKit OSS
Synthetic provider browser    ──────────────────────── WebRTC ────────────────────────────────────▶ (same room)
```

## 2. Location and versions
| Item | Value |
|---|---|
| PoC folder | `F:\ANIS-RTC-04-POC` (outside the ANIS application tree; not in Git) |
| LiveKit server | **1.13.11**, official Windows amd64 binary from the LiveKit GitHub release; SHA-256 matched the release `checksums.txt`; licence file in the archive: Apache License 2.0 |
| LiveKit JavaScript SDK | **livekit-client 2.26.2** (npm, exact version), bundled by Vite |
| Harness | Laravel 13.45.0 on PHP 8.3.16 (the PHP build already installed with the local development stack); SQLite file inside the harness |
| Frontend | Blade, Tailwind CSS 4, Vite 8, vanilla JavaScript, Fetch API. No Livewire, Alpine, Vue, React, Reverb or Pusher |
| Test tooling | playwright-core 1.x (drives the installed Chrome 158 and Edge 156; no browser download), Node.js 24.19 |
| Docker / WSL | Not used. Docker is not installed; WSL has no distribution |
| External expenditure | **0**. No account, subscription, server or paid service |
| System changes | None: no global installs, no Windows features, no firewall rules, no security settings |

## 3. Layout of the PoC folder
| Path | Content |
|---|---|
| `livekit\` | `livekit-server.exe`, `livekit.yaml` (generated API key and secret; not for sharing) |
| `harness\` | Isolated Laravel project: `app\Poc\LiveKit.php` (token signing, server API, webhook verification), `app\Http\Controllers\Poc\`, `app\Poc\JoinGate.php` (join authorization, revocation), `app\Poc\Enforcer.php` (deadline enforcement, configuration guard), `app\Console\Commands\PocWatchdog.php`, `PocSentinel.php`, `resources\views\poc\`, `resources\js\session.js` |
| `tests\` | Automated experiments (`av.mjs`, `sec.mjs`, `ops.mjs`, `ext.mjs`, `sec2.mjs`, `wd.mjs`, `load.mjs`, `index.mjs`) |
| `evidence\` | Result files, `INDEX.json`, screenshots of the synthetic interface |
| `evidence-archive\` | Dated copies: `2026-12-06-before-remediation`, `2026-12-07-after-remediation` |
| `run\` | Process IDs and logs |
| `start-poc.ps1`, `stop-poc.ps1`, `status-poc.ps1`, `control-url.ps1` | Start, stop, status, and the local control-page address |

## 4. Start, stop, status
Run in PowerShell:

| Action | Command |
|---|---|
| Start | `powershell -ExecutionPolicy Bypass -File F:\ANIS-RTC-04-POC\start-poc.ps1` |
| Status | `powershell -ExecutionPolicy Bypass -File F:\ANIS-RTC-04-POC\status-poc.ps1` |
| Control-page address | `powershell -ExecutionPolicy Bypass -File F:\ANIS-RTC-04-POC\control-url.ps1` |
| Stop | `powershell -ExecutionPolicy Bypass -File F:\ANIS-RTC-04-POC\stop-poc.ps1` |

Start launches four processes: LiveKit, the harness web server, the termination process (`poc:watchdog`, which deletes rooms whose time has ended) and the sentinel (`poc:sentinel`, a second, separate process that enforces the same deadlines, removes unauthorized connections, checks the media-server configuration and reports when the termination process is silent).

**Joining since 2026-12-07.** Pressing «انضمام» connects the page with a token that cannot hear, see or publish; the page then asks the application to authorize that connection. This normally takes well under a second. If the same participant is opened elsewhere, the older page is displaced and, when it is still the authorized one, reconnects by itself.

**Configuration guard.** If the media server is ever started with automatic room creation enabled, room creation and joining are refused with «media server misconfigured» until it is restarted with `livekit.yaml`.

## 5. Addresses (loopback only)
| Page | Address |
|---|---|
| Synthetic beneficiary «المستفيد التجريبي» | `http://127.0.0.1:8090/session/beneficiary` |
| Synthetic provider «مقدم الخدمة التجريبي» | `http://127.0.0.1:8090/session/provider` |
| Local test-control page | Printed by `control-url.ps1` (it contains a local key; it is not linked from participant pages) |
| LiveKit signalling | `ws://127.0.0.1:7880` |

Test identities: `poc-beneficiary-01`, `poc-provider-01`. Room names are generated (`poc-<random>-g<generation>`).

## 6. Configuration summary (no secrets)
| Setting | Value |
|---|---|
| LiveKit HTTP and WebSocket | 127.0.0.1:7880 |
| LiveKit media | UDP 127.0.0.1:7882; **TCP 7881 on all interfaces** (see the limitation below) |
| Automatic room creation | **Disabled** (`room.auto_create: false`); rooms are created only through the server API |
| Participant limit | `max_participants = 2`, set when the room is created |
| Webhooks | LiveKit → `http://127.0.0.1:8090/webhooks/livekit`, verified by signature and body hash |
| Token lifetime | 60 s by default; room-scoped, identity-scoped; publish sources `microphone` (audio room) or `microphone, camera` (video room); no data publishing |
| Recording, egress | Not deployed |
| API key and secret | Generated for this PoC only; stored in `harness\.env` and `livekit\livekit.yaml`; never sent to the browser |

**Limitation on binding.** LiveKit 1.13.11 has no setting that binds its TCP media listener to loopback, and Chrome does not complete media over loopback UDP, so that listener is needed. It advertises only 127.0.0.1. The Windows firewall is enabled and has no allow rule for the binary or the port. Reachability from another device was not tested. No tunnel is used.

## 7. Owner manual demonstration
1. Start the PoC (§4) and open the control page (address from `control-url.ps1`).
2. Choose «صوت فقط» and press «إنشاء غرفة جديدة».
3. Open the beneficiary page in one browser window and the provider page in another (a second browser, or a private window).
4. Press «انضمام» on both. The browser asks for the microphone only. Speak and listen. With one computer both pages share one microphone and speaker, so use headphones to avoid feedback; a true two-person check needs two people at the two windows.
5. Press «كتم الميكروفون» and «تشغيل الميكروفون»; the other page shows «مكتوم» / «يعمل».
6. Press «مغادرة» on both.
7. In the control page choose «صوت وصورة», create a new room, and join again on both pages.
8. Press «تشغيل الكاميرا» and «إيقاف الكاميرا». Audio continues when the camera is off.
9. In the control page press «إخراج المستفيد»: the beneficiary page shows «تم إخراجك من الجلسة من قِبل النظام».
10. Join again, then press «إنهاء الغرفة»: both pages show «انتهت الجلسة وأُغلقت الغرفة».

Human listening and viewing have **not** been performed by the author; they are for the owner (test matrix, MAN-01 to MAN-04).

## 7A. Owner manual test of session extension
The extension control appears only on the provider page, and its buttons become active only when both conditions hold: the provider is connected, and five minutes or less remain.

**A. Successful extension (about 3 minutes, then as long as you wish to watch)**
1. Open the control page. Choose «صوت وصورة», set «المدة بالثواني» to `420` (seven minutes), leave the synthetic next-booking field empty, press «إنشاء غرفة جديدة».
2. Open the provider page and the beneficiary page in two windows and press «انضمام» on both.
3. On the provider page look at the «تمديد الجلسة» panel: the three buttons are inactive and the hint says the extension opens in the last five minutes. The beneficiary page has no such panel.
4. Wait until the countdown passes `05:00`. Both pages show «تبقّى خمس دقائق على نهاية الجلسة», and the provider buttons become active.
5. Press «10 دقائق إضافية».
6. Expected on the provider page: «تم تمديد الجلسة بنجاح. تم تمديد الجلسة لمدة 10 دقائق إضافية.», the badge «مُدّدت الجلسة», the countdown jumps by ten minutes, and the buttons become inactive with «تم استخدام التمديد المسموح لهذه الجلسة».
7. Expected on the beneficiary page within about three seconds: «تم تمديد الجلسة لمدة 10 دقائق إضافية. يمكنك المغادرة في أي وقت.», the same badge and countdown. Audio and video are not interrupted.
8. Optional: wait for the original end time to pass (the countdown simply continues). The session stays open.
9. Press «إنهاء الغرفة» in the control page. Both pages show «انتهت الجلسة وأُغلقت الغرفة», the countdown shows `00:00`, and «انضمام» is inactive.

**B. Conflict with a following booking (about 1 minute)**
1. In the control page set the duration to `120` and the synthetic next-booking field to `420` (a synthetic booking starting seven minutes after the end). Create the room and join as provider.
2. Expected: «5 دقائق إضافية» is active; «10 دقائق إضافية» and «15 دقيقة إضافية» are inactive, with the hint «بعض المدد غير متاحة بسبب تعارض المواعيد.».
3. Create another room with the next-booking field set to `0`. Expected: all three inactive and «لا يمكن تمديد الجلسة بسبب تعارض المواعيد».

**C. Automatic end at the extended time (about 6 minutes)**
1. Create a room with duration `60`, join on both pages, press «5 دقائق إضافية».
2. Leave both pages open. Expected: nothing happens at the original end; at the extended end both pages show «انتهت الجلسة وأُغلقت الغرفة» and «انضمام» becomes inactive.

**D. Removal versus revocation**
- «إخراج المستفيد» is a temporary removal: the beneficiary is disconnected and may press «انضمام» again.
- «إلغاء صلاحية المستفيد وإخراجه» revokes access: the beneficiary is disconnected, «انضمام» becomes inactive and the page shows «تم إلغاء صلاحية الدخول إلى هذه الجلسة.».

«سجل محاولات التمديد» in the control page lists every accepted and rejected extension attempt. «تحديث الحالة» shows who is actually present on the media server; use it rather than the page messages when checking a disconnection.

## 7B. Targeted manual checks after the security remediation (2026-12-07)
These cover only what the remediation changed. The extension checks of §7A that the owner already accepted need not be repeated, except step 5 as a quick confirmation.

1. **Join.** Create a «صوت وصورة» room (duration `600`), join on both pages. Expected: both show «متصل» and see and hear each other as before.
2. **Explicit revocation.** Press «إلغاء صلاحية المستفيد وإخراجه». Expected: the beneficiary page is disconnected, shows «تم إلغاء صلاحية الدخول إلى هذه الجلسة.» and «انضمام» is inactive; the provider page stays «متصل». «تحديث الحالة» lists only the provider. «سجل الصلاحيات والإخراج» shows the revocation with its verification.
3. **Temporary removal.** Create a new room, join both, press «إخراج المستفيد». Expected: the beneficiary is disconnected and can press «انضمام» again.
4. **Deadline with the termination process stopped.** Create a room with duration `60` and join both. In PowerShell run `Stop-Process -Id (Get-Content F:\ANIS-RTC-04-POC\run\watchdog.pid) -Force`. Expected: at `00:00` both pages still show «انتهت الجلسة وأُغلقت الغرفة»; «حالة الإنفاذ والتنبيهات» on the control page shows an alert that the termination process is silent. Run the start script afterwards to bring it back.
5. **Extension unchanged.** Create a room with duration `120`, join both, wait for the last five minutes (immediately), press «10 دقائق إضافية». Expected: as in §7A.

## 8. Reproducing the automated experiments
With the PoC started, from `F:\ANIS-RTC-04-POC\tests`:

| Command | Covers |
|---|---|
| `node av.mjs chrome` and `node av.mjs msedge` | Audio and video (RTC-04A, RTC-04B) |
| `node sec.mjs` | POC-SEC-01 to 08 |
| `node ops.mjs` | POC-SEC-06b, 09 to 12, browser and layout checks (RTC-04D). Stops and restarts the PoC processes |
| `node ext.mjs` | Session extension EXT-01 to EXT-19, interface fixes, removal versus revocation, controlled media interruption. Takes about ten minutes: one real five-minute extension is followed to its end |
| `node sec2.mjs` | Token replay (REPLAY-01 to 05, GATE-01), explicit revocation (REVOKE-01 to 09), room creation and configuration guard (ROOM-01, 02), log scan (LOG-01). Talks to the media server directly. ROOM-02 restarts LiveKit with the unsafe configuration and restores it |
| `node wd.mjs` | Deadline enforcement under failures (WD-01 to WD-10). Stops and restarts the website, the termination process and the sentinel; one five-minute extended session. About 20 minutes |
| `node load.mjs` | LOAD-01: 1, 5 and 10 simultaneous rooms, each a separate synthetic booking |
| `node index.mjs` | Rebuilds `evidence\INDEX.json` |

`ops.mjs D4` (POC-SEC-06b) needs the unsafe configuration: it runs only after a recorded, time-limited guard override (`POST …/control/guard-override`, at most 300 s). Run the suites one at a time; they share one media server.

Tests keep tokens in memory only. Result files contain no token, no API secret, no media.

## 9. Removal
Stop the PoC and delete `F:\ANIS-RTC-04-POC`. Nothing else was installed or changed.
