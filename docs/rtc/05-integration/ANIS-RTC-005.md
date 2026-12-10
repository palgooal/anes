# ANIS-RTC-005 — RTC Integration Architecture (RTC-05)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/ANIS-RTC-005.md` |
| Version | 0.2.2 |
| Date | 2026-12-10 |
| Stage | RTC-05 (architecture and design only) |
| Basis | Owner decisions D-01 to D-14, N-01 to N-07 and C-01, and the geographic scope clarification ([register](RTC-05-OWNER-DECISION-REGISTER.md) §2A, §2B, §2C); [Readiness Review](RTC-INTEGRATION-READINESS-REVIEW.md); RTC-04 PoC evidence ([acceptance report](../04-proof-of-concept/RTC-04-ENGINEERING-ACCEPTANCE-REPORT.md)); ANIS code at `b90c927` |
| Status | **Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered in DOCUMENT-REGISTER as DR-29, N-07). Accepted content: 0.2.1; this version only records the acceptance. Not implemented. Conflict C-01 decided (Option B modified, §6.2, §15). Association and legal approvals pending |
| Companions | [Database](ANIS-RTC-005-DATABASE.md) · [Contracts](ANIS-RTC-005-CONTRACTS.md) · [Threat model](ANIS-RTC-005-THREAT-MODEL.md) · [Frontend](ANIS-RTC-005-FRONTEND.md) · [Infrastructure](ANIS-RTC-005-INFRASTRUCTURE.md) · [Verification](ANIS-RTC-005-VERIFICATION.md) · [Scope and traceability](ANIS-RTC-005-SCOPE-TRACEABILITY.md) · [Implementation plan](RTC-05-IMPLEMENTATION-PLAN.md) |

**Evidence labels used in this set:**

| Label | Meaning |
|---|---|
| **PoC-verified** | Shown in the isolated RTC-04 PoC (Windows, loopback or LAN, synthetic identities). Not evidence for ANIS, Linux or the Internet |
| **Code-verified** | Read in the ANIS code at `b90c927` |
| **Design** | Proposed here, not built or tested |
| **Assumption** | Needs measurement or confirmation |

## 1. Purpose and scope
- This document fixes how LiveKit OSS joins ANIS before any code is written (D-01, D-12-C03).
- It covers the components, trust boundaries, provisioning, join authorization, deadline enforcement, extension with capacity protection, webhooks, the LNK fallback and failure handling.
- **Out of scope:** recording, group meetings, remote control, chat, files and whiteboard (RTC-DEC-22), and E2EE (RTC-DEC-12, deferred).

## 2. Responsibilities
| Concern | Owner | Never owned by |
|---|---|---|
| Bookings, eligibility, assignment, status, results | ANIS (booking engine, `BookingAdmin`, `SessionResults`) | Media server |
| Who may join, as which role, until when | ANIS (`RtcAccess`) | Media server, browser |
| Effective end and extension | ANIS database (authoritative); copied as a signed record to the media server | Browser |
| Pre-admission of signalling connections | Caddy, asking ANIS | LiveKit alone |
| Media routing, ICE, TURN | LiveKit | ANIS |
| Ending rooms at the deadline | Deadline agent + ANIS enforcer (either alone is enough) | Browser countdown (display only) |
| Meeting channel (RTC or LNK) | ANIS channel resolver and per-booking pin (§6.3) | Participants |

**Principle:** ANIS is the single source of truth for bookings, eligibility and authorization. The media server holds no personal data and makes no business decision.

## 3. System context

```mermaid
flowchart LR
  B[Beneficiary browser] -- HTTPS --> A[ANIS web]
  P[Provider browser] -- HTTPS --> A
  M[Administrator browser] -- HTTPS --> A
  B -- WSS signalling --> C[Caddy rtc.*]
  P -- WSS signalling --> C
  C -- forward_auth --> A
  C -- loopback --> L[LiveKit SFU]
  B <-- media UDP/TCP/TURN --> L
  P <-- media UDP/TCP/TURN --> L
  A -- Twirp API loopback --> L
  L -- webhooks loopback --> A
  G[Deadline agent] -- Twirp API loopback --> L
  A --- D[(MariaDB local)]
```

- **External actors:** the beneficiary (booking owner account), the provider (assigned service provider account), and the administrator (ANIS staff, no media access).
- **External systems:**
  - WhatsApp, which is never used to send meeting URLs (RTC-DEC-08);
  - public DNS and the certificate authority (D-04);
  - STUN/TURN clients on Saudi mobile and fixed networks.
- **Geography (owner clarification, 2026-12-10):**
  - **Operating scenario:** beneficiaries, providers, administrators, the server, the database, RTC and TURN are all in Saudi Arabia. The primary scenario is **Saudi Arabia ↔ Saudi Arabia**.
  - **Development team:** the PalGoals team works from Palestine. Its access is a separate, restricted path for development, maintenance and authorized demos only (TB-8, TB-9). Developers are not assumed to be authorized to access real beneficiary data.
  - **Network paths:** all parties being in Saudi Arabia does **not** prove that every network path stays inside it. Carrier routing, public DNS, the certificate authority, OS package mirrors and remote support can cross borders. This must be measured (VER-NET-06), not assumed.

## 4. Components

| # | Component | Runs as | Responsibility | Origin |
|---|---|---|---|---|
| C1 | ANIS Laravel app | PHP-FPM 8.3, user `anis` | Bookings; RTC services (§4.1); pages; webhook endpoint; admission endpoint | Existing + new code (RTC-06/07) |
| C2 | Caddy 2.11.9 | systemd, user `caddy` | TLS for ANIS and `rtc.*`; `forward_auth` before LiveKit; closes admin and API paths | PoC-verified config, adapted |
| C3 | LiveKit server 1.13.11 | systemd, user `livekit` | SFU, ICE, built-in TURN; `auto_create: false`; signalling on loopback | PoC-verified, Windows only |
| C4 | Deadline agent | Node.js LTS, systemd, user `rtc-agent` | Ends rooms whose signed deadline passed or whose record is missing or invalid; verifies deletion; never restarts LiveKit | PoC-verified (`deadline-agent.mjs`) |
| C5 | ANIS RTC enforcer | `php artisan rtc:enforce` long-running worker (systemd) or sub-minute scheduler | Same idempotent end steps from the database view; reconciles deadline records; sweeps unauthorized connections | PoC-verified (`Enforcer`), to port |
| C6 | MariaDB | systemd, socket or loopback only | ANIS data, including the four RTC tables (three of D-06 and `rtc_settings` of C-01) | Existing |
| C7 | Browser client | `livekit-client` 2.26.2 bundled by Vite, Vanilla JS | Device check, join, controls, countdown, reconnection UI | New (RTC-07) |

### 4.1 New ANIS services (Design; names are proposals for RTC-06)
| Service | Role |
|---|---|
| `RtcProvider` (interface) / `LiveKitProvider` | Server API adapter: create, delete and list rooms; list, update and remove participants; update room metadata; mint access tokens (HS256 via `hash_hmac`); verify webhook JWTs. HTTP via Laravel `Http` with short timeouts. No SDK (D-05). Isolates LiveKit so it can move to another host (D-10-C07) |
| `RtcChannel` | Resolves the meeting channel of a booking: `rtc`, `rtc_unavailable`, `link` or `none` (§6.3) |
| `RtcProvisioner` | Ensures the current generation exists for an eligible booking; invalidates it on booking changes (§6) |
| `RtcAccess` | Eligibility of a user for a booking and role; issues grants; activation; admission decision (§8) |
| `RtcExtension` | Policy (RTC-EXT-01 to 15) + capacity check (RTC-EXT-16) + deadline record update (§7) |
| `RtcEnforcer` | End claims, verified room deletion, reconciliation and sweep (§10) |
| `RtcWebhooks` | Verification, idempotency and dispatch of LiveKit events (§10.3) |
| `DeadlineRecord` | Signed deadline record in room metadata, with a separate key (RTC-DEC-17) |

## 5. Trust boundaries, network and data flow

### 5.1 Trust boundaries
| Boundary | Crossing | Control |
|---|---|---|
| TB-1 Internet → Caddy | HTTPS / WSS | Public TLS (D-04); only ANIS routes and `rtc.*` signalling paths; everything else returns 404 |
| TB-2 Caddy → LiveKit signalling | Loopback | `forward_auth` to ANIS `/internal/rtc/admit` before every signalling request; LiveKit listens on 127.0.0.1 only (LB-01) |
| TB-3 Internet → LiveKit media | UDP / TCP / TURN | ICE with DTLS-SRTP. Media ports are open by design (RTC-DEC-23); a connection receives media only after activation (§8.3) |
| TB-4 ANIS ↔ LiveKit API | Loopback HTTP | API JWT signed with the LiveKit pair; short expiry |
| TB-5 LiveKit → ANIS webhooks | Loopback HTTP | Signature JWT with body hash; idempotency (D-06-C07, D-10-C09) |
| TB-6 Agent ↔ LiveKit | Loopback HTTP | API JWT; separate deadline key |
| TB-7 ANIS ↔ MariaDB | Socket | Not reachable from the network (D-10-C02) |
| TB-8 Operator → server | SSH | Keys only; restricted source addresses; no root login |
| TB-9 Development team (Palestine) → server or ANIS | SSH or HTTPS | Separate named accounts; allow-listed source addresses; least privilege; no production beneficiary data in development or demos; access logged. Cross-border technical access needs the association's and the legal approval (N-06-C17, D-03) |

### 5.2 Network topology (single association host, D-10)
| Port | Protocol | Service | Exposure |
|---|---|---|---|
| 80 | TCP | Caddy (ACME, redirect) | Internet |
| 443 | TCP | Caddy: ANIS host and `rtc.*` signalling | Internet |
| 5349 | TCP | LiveKit TURN/TLS (N-06-C05) | Internet. Moving to 443 needs a second IP or an SNI router (§9) |
| 3478 | UDP | LiveKit TURN/UDP | Internet |
| 7881 | TCP | LiveKit ICE/TCP | Internet |
| 7882 | UDP | LiveKit ICE/UDP (single-port mux) | Internet |
| 7880 | TCP | LiveKit signalling and API | **127.0.0.1 only** |
| 3306 | TCP | MariaDB | **Closed** (socket or loopback) |
| 22 | TCP | SSH | Restricted source addresses |

Details, sizing and firewall: [ANIS-RTC-005-INFRASTRUCTURE.md](ANIS-RTC-005-INFRASTRUCTURE.md).

### 5.3 Data flow and data classes
| Data | Where it lives | Sent to LiveKit? |
|---|---|---|
| Names, phone, e-mail, health and booking content | ANIS DB | **Never** (D-08) |
| Booking ID, reference | ANIS DB | Never; the room name is random |
| Room name (random, 32 hex characters) | ANIS DB, LiveKit | Yes |
| Participant identity (random, per generation and role) | ANIS DB, LiveKit | Yes |
| Role (`provider` / `beneficiary`) | ANIS DB, LiveKit participant attribute | Yes; the role is needed for permissions and for display |
| Signed deadline record (room, generation, deadline, sequence, MAC) | LiveKit room metadata | Yes; no personal data |
| Audio and video | Transient in LiveKit memory | Yes; never recorded (RTC-DEC-03) |
| Join token, admission cookie | Browser and Caddy, in transit | The token, yes. **Never stored or logged in ANIS** (D-06-C05) |
| IP addresses | LiveKit and Caddy logs (minimal level, short retention) | — |

## 6. Automatic provisioning (D-07)

### 6.1 Eligibility (Code-verified basis)
A booking is **RTC-eligible** when all of these hold:
1. `status = 'confirmed'`.
2. `delivery_method = Remote`.
3. `ends_at` is in the future. This is the same test as `Booking::acceptsMeetingLink()`.
4. It is assigned (`reserved_provider_id`, with `assigned_at` set).
5. The provider's account is active, has a provider role, and is still eligible for the booking's service (`service_eligibilities`). This is the same rule as `DashboardController::withJoinLinks()`, review finding M-1.
6. The channel resolves to `rtc` (§6.3).

**Participants (D-06-C03):**
- **Beneficiary:** the account in `bookings.user_id`. This is the owner returned by `BookingService::ownedBy()`, as for LNK.
- **Provider:** the user of `service_providers.user_id` for `reserved_provider_id`, as in `Booking::assignedTo()`.
- **Nobody else:**
  - administrators get no join credential;
  - companions join only when the booking is theirs under the existing ownership rules.
- **No account yet:** a booking without a linked account (not claimed) has no beneficiary who can join. This is the same as for LNK today (observation O-01, §15).

### 6.2 Hybrid control: technical switch and central setting (N-01)

**Two independent controls:**

| Control | Where | Who changes it | Effect |
|---|---|---|---|
| **Technical switch** `RTC_ENABLED` | `config/anis_rtc.php` reading the environment; default `false` (N-01-C01) | The technical operator, through a recorded deployment change | `false` stops all RTC activity: no new room, grant or admission (§6.4) |
| **Default meeting channel** (`link` or `rtc`) | Administration panel, **Meetings** card (Frontend §2.7) | An active administrator only (`manage-bookings`; a dedicated `manage-meeting-channel` gate is proposed; N-01-C02) | Applies only to bookings confirmed **after** the change (N-01-C06) |

**Precedence (N-01-C07):**
- The effective default at a given moment is `rtc` only when `RTC_ENABLED` is true **and** the panel setting is `rtc`.
- The panel cannot turn RTC on while the switch is off. It shows the switch state read-only.

**Secrets (N-01-C08):** the panel shows no LiveKit key, secret, URL credential or server address. It shows only the two values above and the change history.

**Audit (N-01-C05):** every change writes an `audit_logs` row:
- the actor;
- action `meeting_channel_changed`;
- `changes` = `{from, to}`;
- the reason;
- the time.

The change and its audit row are written in one transaction that holds an exclusive lock on the `rtc_settings` row (§6.3, N-02-C08, C-01-C08).

**Storage: checked against the existing settings system (N-01-C03). Result: it does not fit (v0.2.0 finding, kept).**

| Candidate | Finding (Code-verified) |
|---|---|
| `whatsapp_settings` and `whatsapp_settings_audits` | The only settings store in ANIS. It is WhatsApp-specific: encrypted Cloud API credentials, fingerprint, take-over flow, its own audit table, and gate `manage-whatsapp`. Storing a meeting setting there would need a new column (forbidden by N-01-C04) and would mix domains |
| A generic `settings` table | Does not exist. Creating one is a fourth table (forbidden by N-01-C04) |
| `config/*.php` / `.env` | Not editable from the panel (fails N-01-C02) |
| Cache store | Not durable (fails N-01-C05 and C06) |

Because none fitted, v0.2.0 raised **conflict C-01** (§15).

**Decision C-01 (owner, 2026-12-10): Option B modified.**
- The value lives in a **fourth, single-purpose table `rtc_settings`**: one row, one column `default_channel` (`link` or `rtc`), default `link`. Full design in [Database §3.4](ANIS-RTC-005-DATABASE.md).
- This is the only exception to the table limit of D-06 and N-01-C04 (C-01-C03).
- `audit_logs` records every change, but is never the source of the operational value (C-01-C06, C07).
- `RTC_ENABLED` stays a separate technical switch (C-01-C04).
- No secret is stored in the table (C-01-C12), and it is not a general settings system (C-01-C13).
- A single `RtcChannelSetting` service reads and writes the value.

### 6.3 Channel pinning per booking (N-02)

**Rule:** a booking's channel is **decided once, inside the transaction that confirms it**, and is never re-evaluated afterwards.
- The decision moment is the confirmation itself, not `created_at` or `updated_at` (N-02-C01).
- `bookings.confirmed_at` is checked to be a reliable confirmation time (Code-verified). It is written only in that same transaction, by:
  - `BookingService::confirm()`, public flow, under the provider row lock;
  - `BookingAdmin::createForBeneficiary()`, admin booking, created as `confirmed` with `confirmed_at = now`.
- **No other code path sets `status = 'confirmed'`.** Rows confirmed before the confirmation migration (`2026_12_01_300000`) have `confirmed_at = null`. They are treated as confirmed before activation.

**Pin mechanism (no new column, no new table; N-02-C09):**
- When the effective default is `rtc` at confirmation **and** the booking is remote, the same transaction inserts generation 1 into `booking_rtc_sessions`, with status `provisioned` and no room.
- **The existence of any generation row for the booking is the pin.** No row means the booking is pinned to `link`.
- The pin is written once and never removed. Generations end, but rows stay (Database §8).
- Toggling the setting any number of times changes no existing booking (N-02-C06).
- In-person bookings never get a row.
- **Delivery method:** both booking paths create remote bookings only, and no path changes the method afterwards (Code-verified: `delivery_method` is written only at creation).

**Concurrency with a setting change (N-02-C08):**
- While `RTC_ENABLED` is true, the confirmation transaction reads the setting after taking a **shared** lock on the `rtc_settings` row. This happens right after `closures` in the existing lock order (step 6a, [Database §5.1](ANIS-RTC-005-DATABASE.md)).
- While `RTC_ENABLED` is false, the setting is neither read nor locked, and the effective default is `link`.
- A setting change holds the **exclusive** lock on the same row while it writes the new value and its audit row.
- So a confirmation sees either the old value or the new one, never a mix, and the audit time orders the two events (C-01-C09).

**Failure rules (C-01-C11):**
- **Unreadable setting** (row missing or value invalid): no RTC provisioning. The booking is confirmed on `link`, with a critical log entry and an alert.
- **Database error** while reading the setting: the whole confirmation rolls back, and nothing is pinned.
- **Pin insert failure:** the confirmation rolls back. A confirmed booking without a generation row therefore always means `link`, and never a failed RTC provisioning.
- Channel resolution (below) never reads the setting, so none of these failures can change a booking that is already pinned.

**Channel resolution** (`RtcChannel`, server-side, on every page and every join):

| Order | Condition | Channel |
|---|---|---|
| 1 | In person, not confirmed, or past its effective end | `none` |
| 2 | No generation row for the booking (confirmed before activation, while the default was `link`, while the switch was off, or legacy) | `link` (N-02-C02) |
| 3 | A `booking_meeting_links` row exists | `link`. Defensive only: the LNK guard prevents this for pinned bookings. The link is kept (N-02-C03, C07) and an integrity alert is raised |
| 4 | The latest generation ended with reason `switched_to_link` | `link`, permanent (N-04-C05) |
| 5 | `RTC_ENABLED` is false | `rtc_unavailable` (§6.4) |
| 6 | Otherwise | `rtc` |

**Effects:**
- When the channel is `rtc` or `rtc_unavailable`:
  - the LNK card refuses to store a link, except through the fallback (§11);
  - participants never see a link (RTC-BR-04).
- When the channel is `link`, behaviour is exactly today's LNK. Activation deletes no external link (N-02-C07).
- **Before the first activation**, no booking has a generation row. With `RTC_ENABLED=false`, ANIS therefore behaves exactly as at `b90c927` (D-13).
- **Activation record (N-02-C04):**
  - each change of `RTC_ENABLED` is recorded in the deployment change log;
  - each change of the panel setting is recorded in `audit_logs`;
  - the pin row's `created_at` records when each booking was pinned.

### 6.4 Administrative default change versus emergency technical disable (N-02)

| Aspect | Panel default changed (`rtc` ↔ `link`) | Technical switch set to `false` (emergency) |
|---|---|---|
| Existing pinned RTC bookings | Unchanged; they keep RTC | Channel `rtc_unavailable`: no join, no room, no grant. The booking keeps its pin |
| Bookings confirmed during the state | Follow the new default | Pinned to `link` (the effective default is `link`), and stay `link` for life |
| Active meetings | **Continue untouched** | **Ended:** the enforcer claims every live generation with reason `rtc_disabled`, deletes and verifies rooms; admission refuses reconnection at once. Capacity stays held until a verified end (D-09-C07) |
| Participant message | None | "The integrated meeting is temporarily unavailable; the association will contact you" |
| Administrator options per booking | — | Wait for re-enable; switch the booking to an external link (§11, permanent); or reschedule |
| Re-enable | — | Pinned bookings resume RTC. Bookings pinned to `link` during the outage stay `link` |
| Audit | `audit_logs` row | Deployment change record; ended generations carry reason `rtc_disabled` |

The kill switch never converts a booking to `link` by itself. The switch to an external link is always an administrative decision (N-04-C01).

### 6.5 Provisioning and invalidation

- **Materialisation (Design).**
  - Generation 1 is created in the confirmation transaction (§6.3).
  - Later generations, after a reschedule or reassignment, are created idempotently by `RtcProvisioner::ensure()` the first time they are needed: a join, or a page that shows the meeting state.
  - Creation happens inside the booking lock, so there is never more than one active generation (D-06-C01; DB constraint in [Database §3](ANIS-RTC-005-DATABASE.md)).
  - The LiveKit room is created only at the first join from the start time (`auto_create: false`; PoC-verified).
- **No administrator action is needed.** Eligibility alone decides (D-07).
- **Invalidation hooks**, in the same transaction as the booking change, beside the existing `dropMeetingLink()` calls (Code-verified locations in `BookingAdmin`: reassign, reschedule, cancel, plus `close`):

| Booking change | RTC effect |
|---|---|
| Cancel | Active generation → end claimed, reason `booking_cancelled`; grants revoked |
| Reschedule | Reason `rescheduled`; a new generation is materialised lazily for the new time |
| Reassign provider | Reason `reassigned`; provider grants revoked; new generation lazily |
| Close (completed / no-show) | Reason `closed`; meeting state does not change the result, and the result does not depend on the meeting (D-06-C09) |
| Provider loses eligibility | Join refused at the next check; enforcer sweep removes live connections |
| `RTC_ENABLED` set to false | Reason `rtc_disabled` for every live generation (§6.4); the booking itself is unchanged |

**Media side:** room deletion happens **after** the transaction commits, through the enforcer path (§10). No network call is made while database locks are held. The claim is durable, so a crash between commit and deletion is recovered by the enforcer and the agent.

## 7. Session lifecycle, extension and capacity

### 7.1 Generation states (Design; full transition table in [Database §4](ANIS-RTC-005-DATABASE.md))
`provisioned` → `live` (room created) → `ending` (end claimed) → `ended` (deletion verified).
- `provisioned` → `ending` / `ended`: invalidated before the room exists.
- `ending` stays `ending` while deletion is unverified (RTC-DEC-19). There are alerts, and capacity is kept.

### 7.2 Extension (RTC-EXT-01 to 16; D-09)
**Policy (unchanged, PoC-verified):**
- provider only;
- within the final 300 s;
- 5, 10 or 15 minutes;
- one extension, at most 900 s;
- refused in the final 2 s (RTC-EXT-15);
- the beneficiary is notified;
- the original `ends_at` is never changed.

**Flow, with transaction boundaries:**
1. **Transaction T1 (engine lock order):**
   - lock the caller's account, then the service (shared), then the provider's `service_providers` row (`FOR UPDATE`), then closures (shared), then the booking (`FOR UPDATE`), then the generation (`FOR UPDATE`);
   - validate the policy against server time;
   - check availability (§7.3);
   - write `effective_ends_at`, `extended_seconds`, `deadline_seq + 1`, and `extension_state = 'pending'`;
   - write the event, then commit.
   - **Capacity is reserved from this commit.** It is the fail-safe direction.
2. **Media server (no locks held):** write the signed deadline record with the higher sequence, then read it back. It must be identical and confirmed before `previous end − 2 s` (PoC `confirmOnMediaServer`).
3. **Transaction T2:**
   - **On success:** `extension_state = 'confirmed'`.
   - **On failure:** revert `effective_ends_at`, write the earlier record with a higher sequence, set `extension_state = 'reverted'`, and record the event.
   - **Capacity after a failure:** kept until the reverted record is confirmed, or until the meeting end is verified (D-09-C07).
4. **Response** to the provider, and a broadcast to both participants. The countdown always reads the server value (§10.4).

**Concurrency outcomes:**

| Race | Outcome |
|---|---|
| Two extension requests | One wins: a conditional update on `extension_state IS NULL`, under the generation lock |
| Extension vs termination | Serialized on the generation row. An `ending` generation refuses extension (RTC-EXT-09) |
| Extension vs a new booking for the same provider | Serialized on the provider row. Whichever commits first is seen by the other's occupancy check (§7.3) |
| Agent ends the room at the old deadline before step 2 confirms | Ends early (safe side). T2 records a revert; capacity is released after the verified end. This is the known DLA-14 / R-13 limitation, kept |

### 7.3 Capacity protection (RTC-EXT-16; Design)
- **The gap today (Code-verified):** every capacity decision goes through `BookingService::occupancy()` and `freeProviders()`:
  - public hold;
  - confirm;
  - admin create;
  - reschedule, including the exceptional path;
  - assign.
  - The availability listing also uses them, without locks.
  - They read `bookings.ends_at`, so an extension is invisible to them.
- **How the buffer is applied today (Code-verified, N-03 check):**
  - `occupancy()` returns bookings with their raw `starts_at`, `ends_at` and `buffer_minutes`. **It adds no buffer.**
  - `freeProviders()` adds the buffer once, on each side of the comparison. A slot conflicts with a busy booking when:
    - `slot.start < busy.ends_at + busy.buffer_minutes`, **and**
    - `busy.start < slot.end + new buffer`.
  - **Consequence for RTC:** `busy_until` must be passed **without** the buffer. `freeProviders()` adds it, exactly once. If the extended end already included the buffer, it would be counted twice. VER-BE-22 asserts the exact boundary minute.
  - The buffer value stays the engine's own: the booking's stored `buffer_minutes` and `config('anis_booking.buffer_minutes')` for new slots. RTC holds no buffer value (N-03-C02, C03, C09).
- **Why changing `occupancy()` alone is not sufficient (owner instruction; Code-verified):**

  | # | Gap | Evidence | Required change |
  |---|---|---|---|
  | **F-01** | `occupancy()` filters `active()`: confirmed, or held and unexpired. A booking closed (`completed`/`no_show`) or cancelled **during** an extended meeting drops out at once, so its slot could be resold while the meeting is still running or its end is unverified | `Booking::scopeActive`; `BookingAdmin::close()` is allowed from `starts_at` | `occupancy()` must also return bookings that have an **unreleased RTC hold**, whatever their status (Database §6.2) |
  | **F-02** | Display filters use the original `ends_at`. The beneficiary list keeps `ends_at->isFuture()`, the provider "current" list keeps `ends_at > now`, and `acceptsMeetingLink()` and `awaitingMeetingLink` do the same. An extended meeting, or the external link after a fallback, would vanish from the panels before the effective end | `DashboardController` lines 108 and 153; `Booking` lines 82–86 and 203–207 | Panels and the link-visibility test use the **effective end** for bookings that have an accepted extension (§11, Frontend §2) |
  | **F-03** | The read of extension rows must be a **locking (current) read** when `$lock = true`. Under MariaDB REPEATABLE READ, a plain read inside the transaction could use an older snapshot and miss an extension committed just before | `occupancy()` uses `lockForUpdate()` under `$lock` | The extension read uses the same locking mode, after `bookings` in the lock order (Database §5) |
  | F-04 | The availability listing (`availableSlots`) reads without locks | Code | Acceptable: it is advisory. Hold, confirm and every admin path re-check under the provider lock |

- **Change set** (all inside the engine; `bookings` is unchanged, D-09):
  - `occupancy()` returns `busy_until = max(ends_at, effective_ends_at)` for bookings with an unreleased hold, and includes F-01 bookings;
  - `freeProviders()` compares against `busy_until` instead of `ends_at`; its buffer arithmetic is unchanged;
  - the display filters change (F-02).
  - Every booking path inherits the protection, including manual, administrative and exceptional ones (D-09-C03, N-03-C07; list in Database §6.3).
- **Lock order:** the extension takes the provider row `FOR UPDATE`, as every booking path already does before `occupancy()`. This serializes the extension against every booking for that provider (D-09-C04, N-03-C08).
- **Availability rules:**
  - The extension interval must also be inside the provider's availability rules and outside availability blocks and closures (RTC-EXT-07).
  - RTC-06 adds a narrow interval check to the existing availability service; it does not restructure it.
- **Buffer after an extension:** the engine's buffer applies after the extended end (**N-03**, Option C).
- **Conflict:** the extension is refused with `conflict` (N-03-C06).
- **Query window:** the existing 60-minute look-around in `occupancy()` covers at most 15 minutes of extension plus a 10-minute buffer. RTC-06 adds an assertion that fails if `max extension + buffer_minutes` exceeds the window.
- **Engines (D-06-C08):**
  - Logic is tested on SQLite.
  - Lock and race behaviour is proven on MariaDB only (VER-DB). SQLite serializes writers per database and ignores `lockForUpdate()`.

## 8. Join authorization, pre-admission and activation (PoC-verified pattern)

### 8.1 Join request
1. The browser calls `POST /rtc/bookings/{booking}/join` from the booking page ([Contracts](ANIS-RTC-005-CONTRACTS.md) §3.2).
2. `RtcAccess` checks, under the booking lock:
   - the session user and their role for the booking (§6.1);
   - that the channel is `rtc`;
   - the time window: from `starts_at` to `effective_ends_at`, with a local device check allowed from 10 minutes before (RTC-DEC-07);
   - the generation state;
   - `RTC_ENABLED`.
3. It ensures the generation exists, and creates the room if absent:
   - `max_participants = 2`, `empty_timeout` short;
   - the deadline record written and read back before any token is issued.
4. It issues a **grant**:
   - a random `join_id` and a random admission secret (only their hashes are stored);
   - bound to the browser session (hash);
   - the identity is the generation's random identity for that role;
   - earlier non-activated grants of the same role are revoked.
5. **Response:**
   - the signalling URL `wss://rtc.<domain>`;
   - a LiveKit token **without publish or subscribe permission**, with a short connect TTL;
   - the `join_id`;
   - the `Set-Cookie` admission cookie (`__Secure-`, HttpOnly, Secure, SameSite=Strict, path `/rtc`, scoped to the `rtc.*` host);
   - the server time and `effective_ends_at`.

### 8.2 Pre-admission (Caddy `forward_auth`)
- Every request to `rtc.*` signalling paths calls `GET /internal/rtc/admit` on ANIS, over loopback.
- **ANIS admits only when all of these hold:**
  - the admission cookie matches an unrevoked grant;
  - the grant's generation is `live` and before `effective_ends_at`;
  - the token in the query string verifies, and its identity and room match the grant;
  - the `Origin` equals the ANIS origin.
- Otherwise ANIS returns 401 or 403 and the request never reaches LiveKit.
- A copied token without the cookie is refused (PoC-verified, SPK series).
- LiveKit's `/twirp` API and all admin paths are not routed at all, and return 404 (LB-01).

### 8.3 Activation
1. After connecting, the browser calls `POST /rtc/grants/{join_id}/activate` with its `participant_sid`.
2. ANIS checks the grant, the session hash, the identity, and that the participant exists in the room.
3. It then grants publish and subscribe through the API, to that one connection only:
   - the beneficiary in audio mode gets **audio sources only**, enforced on the server (RTC-DEC-02);
   - the provider gets screen sharing **in the MVP only** (RTC-FR-22, deferred from the demo by D-11).
4. A connection that does not activate within 5 s is removed by the sweep (PoC `JoinGate::ACTIVATION_GRACE_SECONDS`).
5. **Displacement (D-06-C02):** a newer activated grant of the **same user and role** replaces the older connection. A different user can never obtain that role's grant, because eligibility is per account.

### 8.4 Reconnection
- **Short network loss:** `livekit-client` resumes or reconnects with the same session. The admission cookie and the grant stay valid until `effective_ends_at`. LiveKit refreshes the token on the live connection.
- **Full rejoin** (page reload, new device of the same user): a new join request and a new grant replace the old connection (§8.3).
- **After the end:** no new grant is issued and admission refuses (RTC-BR-03).

## 9. LiveKit and TURN integration
- **Server API (Twirp over loopback):** `CreateRoom`, `DeleteRoom`, `ListRooms`, `ListParticipants`, `UpdateParticipant`, `RemoveParticipant`, `UpdateRoomMetadata` (PoC-verified set).
- **Configuration baseline:**
  - `auto_create: false` (with a runtime guard that probes and refuses service when auto-create is on; PoC `checkAutoCreate`);
  - signalling bound to 127.0.0.1;
  - `rtc.tcp_port` 7881;
  - `rtc.udp_port` 7882 (single-port mux);
  - `node_ip` = the public IPv4;
  - key from a `key_file` owned by `livekit`, mode 0600 (LB-02);
  - logging at `info` without participant metadata;
  - webhooks to `http://127.0.0.1/webhooks/rtc/livekit` on the ANIS virtual host.
- **TURN:**
  - the built-in LiveKit TURN, with `turn.udp_port` 3478 and TURN/TLS;
  - a public certificate for `turn.<domain>` (D-04);
  - relay addresses limited to the host;
  - TURN credentials issued by LiveKit inside the session; ANIS does not mint long-lived TURN credentials.
- **TURN/TLS strategy (N-06, approved):**
  - **Start:** one fixed public IPv4. TURN/TLS on **5349/TCP**, TURN/UDP on 3478, and HTTPS/WSS on 443 (N-06-C02, C04, C05).
  - **Is TURN/TLS on 443 with one IP impossible? No.** The limit is that one address can have only one listener on 443/TCP, and Caddy already holds it for HTTPS. The ways to put TURN/TLS on 443:

    | Path | How | Cost and limits |
    |---|---|---|
    | P1: second public IPv4 | LiveKit TURN/TLS binds 443 on the second address, and `turn.<domain>` points to it | Provider must offer it (N-06-C03). Monthly cost. No new software. **Preferred** if needed |
    | P2: SNI router on 443 | A layer-4 proxy reads the TLS SNI: `turn.<domain>` goes to LiveKit TURN/TLS, everything else to Caddy | Needs a new component (a Caddy layer-4 build or a separate proxy), so a dependency decision (N-05-C14). Depends on clients sending SNI for TURN/TLS, **not verified**. One more failure point in front of ANIS |
    | P3: external TURN/TLS termination | A TLS terminator forwards to LiveKit TURN with `external_tls` | Same new-component cost as P2 |
    | P4: move ANIS HTTPS to another port | — | Not acceptable: users must reach ANIS on 443 |
  - **Trigger to move (N-06-C12, C15):**
    - VER-NET-03/04 shows that participants on target Saudi networks fail on UDP and on 5349 but succeed on 443;
    - **and** the owner approves the path.
  - **Until then:** no second IP and no new component.
  - The TURN-TLS need remains an **engineering inference, not measured** (Readiness Review §8).
- **No E2EE, no recording, no egress or ingress services** are deployed.

## 10. Deadline enforcement and webhooks

### 10.1 Layers (any one alone ends the meeting)
| Layer | Reads | Acts | Origin |
|---|---|---|---|
| L1 Deadline agent (Node) | Signed record in room metadata; LiveKit API only; no DB | Deletes rooms whose deadline passed, or whose record is missing or invalid after 5 s; verifies deletion; 0.5 s loop; never restarts LiveKit | PoC-verified |
| L2 ANIS enforcer | `effective_ends_at` in the DB | Claims due generations (`ending`), deletes rooms, verifies, reconciles deadline records, sweeps unauthorized connections | PoC-verified (`Enforcer`), to port |
| L3 Admission | Grant + generation state | Refuses any signalling after the end | PoC-verified |
| L4 Client | Server time + effective end | Countdown, 5- and 1-minute warnings, leaves at the end. **Display only, not a control** | PoC-verified UI |

**Clock:**
- NTP is required on the host (LB-05).
- The agent applies a 2 s skew allowance.
- The client uses server time from every response (§10.4).

### 10.2 Termination
- `RtcEnforcer::close()` runs `DeleteRoom`, then `ListRooms` until the room is absent.
- It records every attempt, and never reports success without verification.
- On API failure (RTC-DEC-19):
  - retry;
  - raise an alert;
  - issue no new grant;
  - keep the capacity;
  - record the overrun.

### 10.3 Webhooks (D-06-C07, D-10-C09)
- **Endpoint:** `POST /webhooks/rtc/livekit`. It is excluded from CSRF and session, and accepts loopback only (Caddy does not route it publicly).
- **Verification:**
  - the `Authorization` JWT must be signed with the LiveKit pair;
  - `sha256` claim = SHA-256 of the raw body, encoded the way the JWT carries it;
  - short `exp`/`nbf` tolerance.
  - Failure: 401, and nothing is stored.
- **Idempotency:** a unique `external_id` (the LiveKit event id) on `rtc_session_events`. A duplicate returns 200 and does nothing.
- **Use:**
  - `participant_joined` triggers a sweep of unauthorized connections;
  - `participant_left` and `room_finished` record events;
  - `room_finished` confirms an end claim when the enforcer's verification has not yet run.
- **Webhooks are informational** (RTC-DEC-15). They never change a booking or a session result, and are never the only end signal.

### 10.4 Server-authoritative countdown
- Every RTC response carries `server_time` and `effective_ends_at`.
- The client computes the offset once per response and re-syncs on extension broadcasts and on reconnection.

## 11. LNK coexistence and permanent fallback (RTC-FR-13, RTC-DEC-08; D-13-C09; N-04)
- **LNK changes are limited to four points (N-04-C06):**
  1. `BookingAdmin::setMeetingLink()` refuses when the channel is `rtc` or `rtc_unavailable`, except in the fallback step.
  2. The LNK card shows "Integrated meeting" instead of the form while the channel is `rtc`.
  3. The fallback action enables the link form only after the RTC end is verified.
  4. Link visibility uses the effective end for a switched booking with an accepted extension (F-02).
- Everything else in LNK is unchanged: encryption, M-1 eligibility, removal hooks, audit, and no WhatsApp delivery of URLs.

**Fallback flow (an authorized administrator, never automatic; N-04-C01):**
1. The administrator requests "switch to external link permanently", with a mandatory reason. The request requires `manage-bookings` and an explicit confirmation step, which states that the switch is permanent.
2. **Transaction:** the existing booking lock order, then the generation `FOR UPDATE`.
   - The generation is claimed `ending` with reason `switched_to_link`.
   - **Every grant of the generation is revoked** (N-04-C03).
   - An `audit_logs` row is written with the actor, the reason and the time (N-04-C07).
   - From this commit, channel resolution returns `link` (§6.3 row 4), so **no new grant can ever be issued for this booking** (N-04-C05).
3. **Verified termination (N-04-C02).** Sending `DeleteRoom` is **not** taken as proof. The end is verified when all of these hold:
   - `ListRooms` shows the room absent on two reads at least 2 s apart. LiveKit runs with `auto_create: false`, so a reconnecting client cannot recreate the room;
   - admission refuses any signalling for the generation, because its grants are revoked;
   - the deadline agent's record is gone with the room.
   - If the room never existed (meeting not started), the first two checks still run.
4. **Only after verification** is the link form enabled. The administrator stores the link through the existing LNK path, and participants see the link instead of the join button. **Both channels are never available at the same time** (N-04-C04): while the generation is `ending`, the join is refused and the link form stays locked.
5. **If the end cannot be verified** (media server unreachable), the fallback stays blocked and the administrator sees why (RTC-FR-13). The remaining option is a reschedule. See observation O-02 (§15).

**What the fallback keeps (N-04-C08 to C10):**
- Booking status and session result are not changed.
- The original `ends_at` is not changed.
- An **accepted extension** stays in force:
  - `effective_ends_at` is kept on the switched generation;
  - capacity and the engine buffer stay reserved until `effective_ends_at` (Database §6.5);
  - the external link stays visible to both participants until `effective_ends_at` (F-02).
- No new extension can be requested after the switch. Extension is an RTC function.

**Limits of ANIS control over an external platform (owner instruction):**
- ANIS controls **who sees the link and until when**. After `effective_ends_at` the link is hidden, and it is removed on cancel, reschedule or reassign, as today.
- ANIS **cannot** end, time-limit, record-check or audit a meeting that runs on an external platform. Anyone who already copied the URL can keep using it while that platform allows.
- Duration and admission inside the external meeting are the host's settings on that platform. They are an operating procedure for the association, not an ANIS control.

**After a reschedule, reassignment or cancel:** the booking stays on `link` for its whole life (N-04-C05). The existing LNK removal hooks apply unchanged.

## 12. Failure and recovery

| Failure | Detection | Response | Data state |
|---|---|---|---|
| LiveKit API down at join | HTTP timeout (1.5 s) | Join refused with `media_unavailable`; no grant; alert | Unchanged |
| LiveKit API down at the deadline | Enforcer and agent errors | Retry, alert; no new grants; capacity kept; manual runbook (RTC-DEC-19) | Generation `ending`, unverified |
| Agent down | Heartbeat age (RTC04-LAN-OBS-01 pattern) | ANIS enforcer still ends rooms; alert | — |
| ANIS down | External monitor | Agent still ends rooms at the signed deadline; no new joins (admission fails closed) | — |
| Crash between the DB commit and the media call | Enforcer finds `ending` or `pending` rows | Idempotent retry; reconcile records with a higher sequence | Durable claims |
| Webhook lost | — | Not needed for correctness; the enforcer verifies directly | — |
| Webhook replayed | Unique `external_id` | Ignored | — |
| Clock skew | NTP monitor; agent skew allowance | Alert; the agent errs on the early side by at most 2 s | — |
| Participant network loss | Client events | Automatic reconnect (§8.4); after failure, the provider or administrator may use the fallback (§11) | — |
| Both channels fail | Administrator | Reschedule with consent (RTC-DEC-08) | Booking unchanged |
| Database restored from backup | — | Generations `live` in the DB but absent on LiveKit are closed by the enforcer; no resurrection | — |
| Emergency technical disable (`RTC_ENABLED=false`) | Operator decision | Live meetings ended with reason `rtc_disabled`; pinned bookings show "temporarily unavailable"; the administrator decides per booking (§6.4) | Pins kept; capacity held until verified end |
| Fallback partially done (claim committed, deletion unverified) | Generation `ending`, reason `switched_to_link` | Join refused; link form locked; enforcer keeps retrying; alert | No channel available until verified; reschedule possible |
| Setting changed while a booking is confirming | Lock on the `rtc_settings` row (shared versus exclusive) | The confirmation sees one consistent value | Pin follows that value |
| Setting row missing or invalid (C-01-C11) | Read check; readiness page; critical log `rtc_setting_unreadable` | No RTC provisioning; new confirmations go to `link`; R12 `PUT` refuses with `503`; runbook restores the row | Pinned bookings unchanged; bookings confirmed meanwhile stay `link` (listed by id in the log) |
| Database error reading the setting, or pin insert failure | Exception | Whole confirmation rolls back; the booking stays `held` | No partial state |
| Setting change fails after the update but before the audit row | — | Impossible by design: one transaction (C-01-C08) | Neither write survives |

## 13. Dependency, licence and vulnerability review (D-05; review only, nothing installed)

**Review date:** 2026-12-10. **Nothing was installed, upgraded or changed.**

**Sources, all read-only:**

| Source | Used for |
|---|---|
| npm registry metadata | `livekit-client` and its tree |
| `npm audit --package-lock-only` on a **copy** of the PoC-tested lockfile, in a scratch folder outside the repository and the PoC | Known npm advisories |
| OSV database (`api.osv.dev`), queried by exact version | npm and Go ecosystems |
| GitHub repository security advisories (`livekit/livekit`, `caddyserver/caddy`) | Advisories published by the projects |
| GitHub licence API | Licence of each repository |

| Item | Candidate | Licence (verified) | Known-vulnerability result (2026-12-10) |
|---|---|---|---|
| `livekit-client` | 2.26.2 (tested in RTC-04) | Apache-2.0 | `npm audit`: 0 in its tree. OSV: 0 for 2.26.2. A newer 2.26.3 exists (patch, untested); D-05 keeps 2.26.2 |
| Transitive npm (13) | as locked | All permissive: `webrtc-adapter` 9.0.6 (BSD-3-Clause), `sdp` 3.2.3 (MIT), `typed-emitter` 2.1.0 (MIT), `tslib` 2.8.1 (0BSD), `sdp-transform` 2.15.0 (MIT), `machina` 7.0.1 (MIT), `loglevel` 1.9.2 (MIT), `jose` 6.3.0 (MIT), `events` 3.3.0 (MIT), `@types/sdp-transform` 2.15.0 (MIT), `@livekit/protocol` 1.54.2 (Apache-2.0), `@bufbuild/protobuf` 1.10.1 (Apache-2.0 AND BSD-3-Clause), `@livekit/mutex` 1.1.1 (Apache-2.0). No copyleft | Covered by the `npm audit` above |
| LiveKit server | 1.13.11 | Apache-2.0 | OSV (`github.com/livekit/livekit-server`): 0 for 1.13.11 and **0 at any version**. GitHub: 0 published advisories. The absence of records at any version means these sources give **little assurance**; it is not evidence of no vulnerabilities |
| Caddy | 2.11.9, standard build, no plugins | Apache-2.0 | OSV: 0 for 2.11.9 (35 records exist for older versions). GitHub: 23 published advisories, all with affected ranges ≤ 2.11.8 (latest batch fixed in 2.11.8, 2026-11-04). Several concern `forward_auth`, which this design uses (GHSA-7r4p-vjf4-gxv4, GHSA-f59h-q822-g45g, GHSA-6365-7ppr-5r92); all are fixed before 2.11.9. **Do not deploy below 2.11.8** |
| Node.js | LTS line current at RTC-06 start | MIT | **Not reviewed:** the exact version is not fixed yet. The agent uses no npm packages (PoC-verified) |
| PHP side | — | — | No new Composer package (D-05) |

**Verified versus not verified:**

| Verified | Not verified |
|---|---|
| Licences of the three projects and of all 13 npm transitive dependencies | Go module dependencies compiled into the LiveKit and Caddy binaries (would need `govulncheck` on the release binaries; not run because no binary may be downloaded in RTC-05) |
| Known-advisory status by exact version in npm audit, OSV and GitHub, as of 2026-12-10 | The Node.js LTS version and its advisories |
| Caddy advisories relevant to `forward_auth` are fixed in the candidate | Binary integrity: release checksums and signatures are verified at download, in RTC-06 or Linux |
| | Configuration-level security: verified in the Linux stage (LB-01 to LB-10) |

A clean `npm audit` or OSV result is **not** a security guarantee. It covers only published advisories in those databases (owner instruction of 2026-12-10). The review is repeated at RTC-06 start and before deployment. A version change needs separate approval (D-05).

**Pinning:**
- exact version in `package.json` (no `^`), recorded in `package-lock.json`;
- server binaries pinned by version and SHA-256 in the runbook.

## 14. Effect on the booking engine and LNK (summary)

| Area | Change | Size |
|---|---|---|
| `bookings` table | None | — |
| `BookingService::occupancy()` | Read unreleased RTC holds with a locking read; include held bookings whatever their status (F-01, F-03) | Small, central (§7.3) |
| `BookingService::freeProviders()` | Compare against `busy_until`; buffer arithmetic unchanged | One line |
| `BookingService::confirm()` and `BookingAdmin::createForBeneficiary()` | While `RTC_ENABLED` is true, read the `rtc_settings` row under a shared lock; insert generation 1 when the effective default is `rtc` (§6.3) | Small, two call sites |
| `BookingAdmin` cancel / reschedule / assign / close | One call to `RtcProvisioner::invalidate()` beside `dropMeetingLink()` | Small, four call sites |
| `BookingAdmin::setMeetingLink()` / LNK card | Channel guard; fallback gating (§11) | Small |
| Display filters (`DashboardController`, `acceptsMeetingLink`, `awaitingMeetingLink`) | Effective end for extended bookings (F-02) | Small |
| Dashboard (beneficiary and provider panels) | Join button when the channel is `rtc` instead of the link | RTC-07 |
| Administration panel | **Meetings** card: default channel and switch state (§6.2); one check on the readiness page | Small; storage in `rtc_settings` (C-01) |
| Availability service | Narrow interval-availability check for extension | Small |
| `AuditAction` / `AuditSubject` enums | New cases: `meeting_channel_changed`, `meeting_switched_to_link`, `meeting_ended_by_admin` | Small |
| `operation_locks` | **No change.** The `rtc_channel` row of v0.2.0 is replaced by the `rtc_settings` row (C-01) | — |
| New table `rtc_settings` | One row; the only exception to the table limit (C-01-C01, C03) | Small |
| Lock order | The existing steps are unchanged. `rtc_settings` is taken as step 6a, after `closures` and before `bookings`. RTC tables are locked last, after `bookings` | — |

**With `RTC_ENABLED=false` and no generation rows**, the only active change is the `occupancy()` read, which finds no hold. The setting is not read at confirmation.

Existing booking tests must stay green.

## 15. Conflicts, observations and new decisions for the owner

### 15.1 Open after the final revision (2026-12-10)

> **C-01 is decided (owner, 2026-12-10): Option B modified**, with conditions C-01-C01 to C15 ([Decision Register §2C](RTC-05-OWNER-DECISION-REGISTER.md)). The design is in §6.2 and [Database §3.4](ANIS-RTC-005-DATABASE.md). The v0.2.0 text below is kept as the record of the conflict. Its recommendation (Option A) was **not** adopted.

**C-01 — Where the central meeting-channel setting is stored (N-01-C03 versus N-01-C04).** *(v0.2.0 text, now decided.)*

**Evidence:**
- The only settings store, `whatsapp_settings`, is WhatsApp-specific (§6.2).
- A durable, audited, panel-editable value needs somewhere to live.
- N-01-C04 forbids a fourth table and any change to `bookings`.

| Option | Storage | Schema change | Assessment |
|---|---|---|---|
| **A** | The current value is the **latest `audit_logs` row** with action `meeting_channel_changed` (`changes.to`). No row means `link`. It is written under the `rtc_channel` lock | **None.** One data row in `operation_locks` | Durable; in the database backup; transactional; audit is built in (N-01-C05); same on SQLite and MariaDB. **Cost:** the audit log becomes the source of a setting, a new use for it, and audit rows of this action must never be purged (today no purge exists, Code-verified). One indexed query per confirmation |
| B | New single-purpose table `rtc_settings`, or a generic `settings` table | A fourth table | Cleanest model. **Needs the owner to relax N-01-C04** |
| C | A new column on an existing table (`whatsapp_settings`, or a value column on `operation_locks`) | A new field | Mixes domains or changes a lock table. Needs a new approval. Not recommended |
| D | A file in the application's private storage, plus an audit row | None | Outside database transactions and backups, so restore can disagree with the audit. Not recommended |
| E | Configuration only, no panel (the v0.1.0 recommendation) | None | Contradicts N-01-C02. Would revise N-01 |

**Recommendation: Option A** for the Integrated Demo and the MVP, with three conditions:
1. a test that the latest row wins;
2. a rule that this audit action is never purged;
3. a review of Option B before production, if more RTC settings appear.

**O-02 — Fallback when the media server is unreachable.**
- N-04-C02 and RTC-FR-13 require a verified RTC end before the link form opens. If LiveKit itself is down, the end cannot be verified, so the fallback stays blocked. Only a reschedule remains.
- **Option:** accept, as verification, an operator-recorded stop of the LiveKit service. A stopped SFU carries no media. This would be a procedure decision.
- **Recommendation:** keep the strict rule for the demo, and decide before production with the runbook (VER-OPS).

**O-03 — Bookings confirmed during an emergency disable stay on `link` for life (§6.4).**
- This follows from N-02-C06 and N-04-C05, and needs no decision. It is listed so that the association knows it.

**F-01 to F-03** (§7.3) are design corrections inside the approved decisions, not new decisions.

### 15.2 Decided by the owner (history of v0.1.0 recommendations)

| ID | Subject | Evidence | Options | v0.1.0 recommendation → **owner decision (2026-12-10)** |
|---|---|---|---|---|
| **N-01** | Where the central channel setting lives (D-07) | No settings table exists for this; `whatsapp_settings` is WhatsApp-specific (Code-verified) | A: config/env (no UI). B: admin screen with a new settings table (fourth table, needs a decision) | A → **Option C, hybrid** (§6.2); storage is conflict C-01 |
| **N-02** | Meaning of "existing bookings are not converted" | D-07 text | A: cut-off by `confirmed_at` against `RTC_PROVISION_FROM`, plus any booking that already has a link. B: cut-off by `starts_at` | A → **Option B modified**: confirmation time plus existing link, with per-booking pinning (§6.3) |
| **N-03** | Buffer after an extended end | Engine applies `buffer_minutes` after every booking (Code-verified, default 10) | A: full buffer after the extended end. B: the extension may consume the buffer | A → **Option C**: the engine's policy after the extended end; no RTC value (§7.3) |
| **N-04** | After a fallback to LNK | RTC-DEC-08 "no automatic switch back" | A: booking stays on LNK for its whole life, including after a reschedule. B: a reschedule returns it to RTC | A → **Option A modified** (§11) |
| **N-05** | D-10-C03 "separate keys" vs RTC-DEC-17 "one LiveKit key pair" | Agent needs LiveKit API access (PoC-verified) | A: one LiveKit pair used by ANIS and the agent (RTC-DEC-17), with a separate deadline key and separate files and permissions. B: a second LiveKit pair for the agent (revises RTC-DEC-17) | A → **Option A modified**: one pair per environment; secrets separated by purpose (Threat T-06) |
| **N-06** | TURN/TLS on 443 with one IPv4 | 443/TCP is used by Caddy | A: a second public IPv4 for TURN/TLS on 443. B: TURN/TLS on 5349 plus TURN/UDP 3478. C: an SNI router on 443 (extra component) | B, then a measurement-based choice. The v0.1.0 text said "after the Palestine network measurement"; this is **corrected** by the geographic clarification to the Saudi network measurement → **Option A modified v2** (§9) |
| **C-01** | Where the central setting is stored (N-01-C03 versus N-01-C04) | `whatsapp_settings` is WhatsApp-specific; no other store fits (Code-verified) | A: latest `audit_logs` row. B: new table. C: new column. D: file. E: configuration only | A → **Option B modified**: single-purpose table `rtc_settings`; `audit_logs` records only; N-01-C04 relaxed for this table only (§6.2) |
| O-01 | Bookings without a linked beneficiary account | `bookings.user_id` nullable (Code-verified) | — | Same as LNK today; no change proposed. The association should know that beneficiaries need an account to join. Still open as an observation |

None of these reopens D-01 to D-14 or N-01 to N-07. Each is a gap the decisions leave open, or a technical constraint discovered here. C-01 changes N-01-C04 and the table count of D-06 for `rtc_settings` only.

## 16. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version (RTC-05) |
| 0.2.0 | 2026-12-10 | Final revision for N-01 to N-07 and the geographic clarification. Changes: hybrid control and the settings-system check (§6.2); per-booking channel pinning at confirmation (§6.3); kill switch versus default change (§6.4); buffer and `occupancy()` analysis with findings F-01 to F-04 (§7.3); TURN/TLS strategy with the 443 paths (§9); permanent fallback with verified termination and external-platform limits (§11); new failure rows (§12); dependency review completed for LiveKit server and Caddy, with what was and was not verified (§13); engine impact (§14); conflict C-01 and observations O-02, O-03 (§15); TB-9 and the Saudi ↔ Saudi operating scenario (§3, §5) |
| 0.2.1 | 2026-12-10 | Targeted revision for C-01 (Option B modified). Storage in `rtc_settings`, with the audit row written in the same transaction (§6.2). The setting row replaces the `rtc_channel` lock row; the setting is not read while `RTC_ENABLED` is false; failure rules (§6.3). New failure rows (§12). Engine-impact rows (§14). C-01 moved to decided, with the v0.2.0 text kept (§15). No other section changed |
| 0.2.2 | 2026-12-10 | Registration (N-07) after the owner's final acceptance: status set to «Completed — Owner Accepted (Architecture & Design)»; no design change |
