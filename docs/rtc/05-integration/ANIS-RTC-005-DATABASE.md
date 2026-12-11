# ANIS-RTC-005 — Database Design (RTC-05)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/ANIS-RTC-005-DATABASE.md` |
| Version | 0.3.2 |
| Date | 2026-12-11 |
| Basis | D-06 (C01 to C10), D-09 (C01 to C10), D-08, N-01 to N-04, **C-01 (Option B modified, C01 to C15)**; [ANIS-RTC-005](ANIS-RTC-005.md); ANIS schema at `b90c927` (Code-verified) |
| Status | **Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered in DOCUMENT-REGISTER as DR-29, N-07). Accepted content: 0.2.1; this version only records the acceptance. No migration exists or runs before RTC-06 is approved (C-01-C15). **Four tables**: the three of D-06 plus `rtc_settings`, the single exception allowed by C-01 (C-01-C01, C-01-C03). `bookings` is unchanged (C-01-C02, N-02-C09, N-04-C12) |

## 1. Identity model check (D-06-C03; Code-verified)

| Relation | Existing column | Use in RTC |
|---|---|---|
| Booking → beneficiary account | `bookings.user_id` → `users.id`, nullable, `nullOnDelete` | The beneficiary who may join. A null value means nobody may join as beneficiary (observation O-01) |
| Booking → provider profile | `bookings.reserved_provider_id` → `service_providers.id`, `restrictOnDelete` | — |
| Provider profile → account | `service_providers.user_id` → `users.id` | The provider who may join; checked with `isActive()`, `role->canProvideServices()` and `service_eligibilities` (M-1) |
| Account role | `users.role` (`UserRole`: patient, companion, guide, fiqh, medical, legal, admin) | `admin` never receives a grant. There is no hidden join (D-08) |
| Demo isolation | `bookings.is_demo` | RTC follows the booking; demo bookings stay demo |

**Conclusion:**
- The foreign keys below reference `bookings.id` and `users.id` only.
- No relation to `service_providers` is stored. The provider is always re-derived from the booking at check time, so a reassignment can never leave a stale provider with access.

## 2. ERD

```mermaid
erDiagram
  bookings ||--o{ booking_rtc_sessions : "generations"
  booking_rtc_sessions ||--o{ rtc_join_grants : "grants"
  booking_rtc_sessions ||--o{ rtc_session_events : "events"
  users ||--o{ rtc_join_grants : "holder"
  users ||--o{ booking_rtc_sessions : "extended_by / ended_by"
  users ||--o{ rtc_session_events : "actor"
  bookings ||--o| booking_meeting_links : "LNK (unchanged)"
  bookings ||--o{ session_results : "SR (unchanged)"
  rtc_settings {
    boolean singleton
    string default_channel
  }
```

There is no relation between the RTC tables and `booking_meeting_links` or `session_results`. The separation is deliberate (D-06-C09, RTC-DEC-15).

`rtc_settings` has no foreign key. It is one row, read by the confirmation and written by the administrator (§3.4). The actor of each change is in `audit_logs`, not in this table.

## 3. Data dictionary

### 3.1 `booking_rtc_sessions`: one row per meeting generation of a booking
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint unsigned PK | no | auto | |
| `booking_id` | FK → `bookings.id`, `restrictOnDelete` | no | | |
| `generation` | int unsigned | no | | 1, 2, …, per booking |
| `active_booking_id` | bigint unsigned | yes | null | Equals `booking_id` while the generation is not `ended`; null afterwards. **Unique index** → at most one non-ended generation per booking (D-06-C01). Portable: MariaDB and SQLite both allow many NULLs in a unique index |
| `room_name` | char(32) | no | | Random hex, unique; no personal data (D-08) |
| `provider_identity` | char(24) | no | | Random; stable within the generation |
| `beneficiary_identity` | char(24) | no | | Random; stable within the generation |
| `mode` | string(10) | no | `video` | `video` or `audio`. Audio is enforced on the server at activation (RTC-DEC-02) |
| `status` | string(16) | no | `provisioned` | `provisioned`, `live`, `ending`, `ended` (§4) |
| `scheduled_ends_at` | datetime | no | | Copy of `bookings.ends_at` at provisioning (D-06-C04). The booking stays authoritative; a reschedule invalidates the generation |
| `effective_ends_at` | datetime | no | | Initialised to `scheduled_ends_at` (D-06-C04). The single authoritative end for admission, countdown and termination (D-09-C06) |
| `extended_seconds` | smallint unsigned | no | 0 | 0, 300, 600 or 900. The 900 maximum is enforced in the service and by a CHECK where supported |
| `extension_state` | string(10) | yes | null | null, `pending`, `confirmed` or `reverted`. A conditional update on null gives one extension only |
| `extended_at` | datetime | yes | | |
| `extended_by` | FK → `users.id`, `nullOnDelete` | yes | | Provider account |
| `deadline_seq` | int unsigned | no | 0 | Sequence of the signed deadline record |
| `room_created_at` | datetime | yes | | Set when the media room exists |
| `end_claimed_at` | datetime | yes | | Termination claimed |
| `end_verified_at` | datetime | yes | | Room verified absent |
| `end_reason` | string(24) | yes | | `deadline`, `admin`, `booking_cancelled`, `rescheduled`, `reassigned`, `closed`, `provider_ineligible`, `switched_to_link`, `rtc_disabled` (N-02, emergency technical disable) |
| `ended_by` | FK → `users.id`, `nullOnDelete` | yes | | Administrator or the actor of the booking change. Set by R9 and R10 (group 5) |
| `capacity_released_at` | datetime | yes | | Set when the extra capacity is released (D-09-C07) |
| `created_at`, `updated_at` | timestamps | | | |

**Indexes:**
- `unique(booking_id, generation)`
- `unique(active_booking_id)`
- `unique(room_name)`
- `index(status, effective_ends_at)` for the enforcer
- `index(booking_id, capacity_released_at)` for occupancy

**Channel pin (N-02; no new column):**
- Generation 1 is inserted in the transaction that confirms the booking, when the effective default is `rtc` (ANIS-RTC-005 §6.3).
- **Any row for a booking means the booking is pinned to RTC. No row means it is pinned to the external link.**
- Rows are never deleted while the booking exists (§8), so the pin survives every later setting change, reschedule and reassignment.
- The latest generation's `end_reason = 'switched_to_link'` makes the link channel permanent (N-04-C05).

**Setting storage (N-01):** no column here. The central setting is the table `rtc_settings` (§3.4), approved by C-01.

### 3.2 `rtc_join_grants`: one row per issued join credential
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned PK | no | |
| `booking_rtc_session_id` | FK → `booking_rtc_sessions.id`, `restrictOnDelete` | no | |
| `user_id` | FK → `users.id`, `nullOnDelete` | yes | The holder. When the account is deleted the grant is already revoked; the row stays for audit until purge |
| `role` | string(12) | no | `provider` or `beneficiary` |
| `join_id_hash` | char(64) | no | SHA-256 of the random join id. **Unique.** The raw value is never stored (D-06-C05) |
| `admission_hash` | char(64) | no | SHA-256 of the admission cookie secret. **Unique**. Since 0.3.0 (CT-01): from issue until the exchange it holds the keyed exchange hash (HMAC with the application key of code, nonce hash, generation, identity and session hash); the exchange replaces it with SHA-256 of the cookie in one conditional update. The two forms cannot collide (keyed versus unkeyed). No column added |
| `browser_session_hash` | char(64) | no | Keyed hash of the Laravel session id. Binds the grant to one browser |
| `issued_at` | datetime | no | |
| `connect_by` | datetime | no | End of the connect window, about 60 s after issue |
| `activated_at` | datetime | yes | |
| `participant_sid` | string(40) | yes | LiveKit connection id after activation |
| `live_key` | string(40) | yes | `"{session_id}:{role}"` while activated and not revoked; null otherwise. **Unique** → one live connection per role (D-06-C02) |
| `revoked_at` | datetime | yes | |
| `revoke_reason` | string(24) | yes | `superseded`, `replaced`, `session_ended`, `booking_changed`, `ineligible`, `admin`, `expired`; `left` added in RTC-06 group 5 (R6, voluntary leave) |

**Indexes:**
- `unique(join_id_hash)`
- `unique(admission_hash)`
- `unique(live_key)`
- `index(booking_rtc_session_id, role, revoked_at)`
- `index(issued_at)` for purge

**Never stored:** LiveKit tokens, raw join ids, cookie values, API keys or IP addresses (D-06-C05).

### 3.3 `rtc_session_events`: append-only technical log
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned PK | no | |
| `booking_rtc_session_id` | FK, `restrictOnDelete` | yes | Null for a webhook about an unknown room |
| `source` | string(12) | no | `webhook`, `app`, `enforcer`, `agent`, `admission` |
| `event` | string(40) | no | From a fixed list (e.g. `room_created`, `grant_issued`, `grant_activated`, `grant_revoked`, `admission_refused`, `extension_accepted`, `extension_refused`, `extension_reverted`, `end_claimed`, `end_verified`, `end_unverified`, `participant_joined`, `participant_left`, `room_finished`, `switched_to_link`; added in RTC-06: `admission_issued`, `extension_confirmed`, `room_started`, `webhook_other`, `participant_removed`, `room_absent`, `deadline_reconciled`) |
| `external_id` | string(64) | yes | LiveKit webhook event id. **Unique** (D-06-C07) |
| `role` | string(12) | yes | |
| `actor_user_id` | FK → `users.id`, `nullOnDelete` | yes | App events only |
| `detail` | json | yes | **Allow-list only** (D-06-C06): `minutes`, `reason`, `seq`, `attempt`, `latency_ms`, `overrun_s`, `status_code`, `refusal`, `request_id` (added 0.3.0: Contracts §3.4 keeps the extension's client UUID in the event detail for idempotency; the 0.2.2 list omitted it — a contract conflict found in RTC-06 group 3 and resolved in favour of the contract). Anything else is dropped before insert. No names, URLs, tokens, IPs or user agents. Since 0.3.1 (VER-UN-06) each value must also be a number, a boolean or a short code (at most 40 characters of letters, digits, `_`, `-`, `:`, `.`; not a JWT shape); any other value is dropped |
| `occurred_at` | datetime(3) | no | |

**Indexes:** `index(booking_rtc_session_id, occurred_at)`, `unique(external_id)`, `index(occurred_at)` for purge.

**Administrative actions** (fallback switch, administrative termination) are also written to the existing `audit_logs` through new `AuditAction` cases. Presence only, never a URL or a token (the LNK-6 pattern).

### 3.4 `rtc_settings`: the central meeting-channel setting (C-01, N-01)

**Scope (C-01-C01, C-01-C13):**
- One row, one setting: the **default meeting channel** for bookings confirmed from now on.
- It is not a general settings system. There is no key-value store, no other setting and no per-environment column.
- The name follows the existing convention: plural snake case with a `_settings` suffix, as in `whatsapp_settings`. The model would be `RtcSetting`, as `WhatsAppSetting` is.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint unsigned PK | no | auto | |
| `singleton` | boolean | no | `true` | **Unique.** A second row cannot be inserted. This is the existing `whatsapp_settings` pattern (Code-verified) |
| `default_channel` | string(10) | no | `link` | `link` or `rtc`. A backed enum cast in the model; the service accepts only these two values |
| `created_at`, `updated_at` | timestamps | | | `updated_at` is the time of the last change, and the moment it takes effect |

**Indexes:** `unique(singleton)`. Nothing else, because the table is read only by its single row.

**Deliberately absent:**
- **No secret, key, URL or server address** (C-01-C12). LiveKit credentials stay in the server environment (N-05).
- No `RTC_ENABLED` copy. The technical switch stays a separate configuration value (C-01-C04), and the panel only shows it.
- No actor column. The actor, reason and old and new values are in `audit_logs` (C-01-C06).
- No "effective from" column. A change takes effect when its transaction commits. Scheduled changes are not in the approved scope.

**One valid central row:**
- The migration creates the table and inserts the single row with `default_channel = 'link'` (C-01-C11). Before activation, ANIS therefore behaves as LNK.
- No code path creates or deletes the row. The application only updates it.
- `unique(singleton)` blocks a second row on both engines.
- The value is checked on every read. Anything other than `link` or `rtc` counts as **unreadable** (below).
- The readiness page (`staff.bookings.readiness`, which already checks the lock rows; Code-verified) gains one check while `RTC_ENABLED` is true: the row exists and holds a valid value. It also warns when the row differs from the latest `meeting_channel_changed` audit entry (Threat T-26). With no audit entry yet, the expected value is the initial `link`. The warning changes nothing.

**Change (C-01-C05, C-01-C08):**
- Allowed only to an active administrator through R12 (gate `manage-meeting-channel`, proposed; same rule as `manage-bookings`).
- One transaction:
  1. lock the row `FOR UPDATE`;
  2. compare it with the value the administrator saw (`expected_current` in R12); if they differ, stop with `409 stale` and write nothing;
  3. if the new value equals the current value, write nothing (no change, no audit row);
  4. otherwise update `default_channel` and `updated_at`;
  5. insert the `audit_logs` row: action `meeting_channel_changed`, subject `rtc_settings` / the row id, `changes = {from, to}`, the reason, `created_at` equal to the same `updated_at`;
  6. commit.
- Either both writes commit or neither does. The audit row is **a record only**. No code reads `audit_logs` to decide a channel (C-01-C07). The panel reads it only to show the change history.

**Read at confirmation (C-01-C09, C-01-C11):**

| State | Result for the booking being confirmed | Existing pinned bookings |
|---|---|---|
| `RTC_ENABLED` false | The setting is **not read and not locked**. The effective default is `link` | Unchanged. Channel `rtc_unavailable` for pinned RTC bookings (ANIS-RTC-005 §6.4) |
| Row valid, value `link` | `link`: no generation row | Unchanged |
| Row valid, value `rtc`, booking remote | `rtc`: generation 1 inserted in the same transaction | Unchanged |
| Row missing or value invalid (`unreadable`) | **No RTC provisioning.** The booking is confirmed on `link`. A critical log entry `rtc_setting_unreadable` with the booking id, and an alert | Unchanged. Channel resolution never reads the setting |
| Database error while reading the row | The exception propagates. The **whole confirmation rolls back**: the booking stays `held`, nothing is pinned, and the existing error response is shown | Unchanged |

**Partial-failure rule:**
- The pin insert has no network call and runs in the confirmation transaction.
- If the insert fails, the exception is **not caught**: the confirmation rolls back.
- So there is never a confirmed booking without a pin row while the effective default was `rtc`. A missing row can only mean `link`.
- Later generations (2 and above) are created only for a booking that already has generation 1. Their failure cannot change the channel.

**Recovery of an unreadable row:**
- R12 `PUT` refuses with `503 setting_unavailable` and writes nothing.
- The runbook restores the row with value `link`. An administrator then sets the wanted value through R12, which writes an audit row.
- Bookings confirmed while the row was unreadable stay `link` for life, as for an emergency disable (O-03). The critical log lists them by booking id.

## 4. Generation states and transitions

| From | To | Trigger | Guard |
|---|---|---|---|
| — | `provisioned` | `RtcProvisioner::ensure()` | Booking eligible; no non-ended generation (unique `active_booking_id`) |
| `provisioned` | `live` | First join from `starts_at` | Room created and deadline record confirmed |
| `provisioned` | `ended` | Booking change before any room existed | Nothing to delete; `end_verified_at = end_claimed_at` |
| `live` | `ending` | Deadline reached, booking change, admin end, fallback, provider ineligible | Conditional update `WHERE status='live'` |
| `ending` | `ended` | Room verified absent | `end_verified_at` set; `active_booking_id = null`; grants revoked |
| `ending` | `ending` | Deletion not verified | Retry with alerts; capacity kept (RTC-DEC-19) |

**Rules:**
- **No backward transitions.** A new meeting for the same booking is always a new generation.
- **Extension** is allowed only in `live`, inside the window, when `extension_state` is null.

## 5. Transactions and locking

### 5.1 Existing order (Code-verified, BKE-TD-04)
1. catalog
2. phone
3. accounts (`users`, ordered by id)
4. service (shared)
5. provider profiles (`service_providers`, `FOR UPDATE`, ordered by id)
6. closures (`operation_locks`, shared)
6a. **RTC adds:** the `rtc_settings` row, **shared** when a confirmation reads it, and only while `RTC_ENABLED` is true. An administrator's change takes it **exclusively** (N-02-C08, C-01-C09)
7. bookings (`FOR UPDATE`)

`operation_locks` gets no new row. The `rtc_channel` lock row of v0.2.0 is replaced by the setting row itself, because the row that holds the value is also the one that serializes readers and writers.

### 5.2 RTC rule
- **RTC rows are always locked after `bookings`:** the generation first, then its grants.
- **No RTC code locks a booking-engine table out of this order.**
- **No network call** (LiveKit API) is ever made inside a transaction.

### 5.3 Operations
| Operation | Locks, in order | Writes | Network (after commit) |
|---|---|---|---|
| Confirm (pin, N-02) | the existing `confirm()` / `createForBeneficiary()` order; then `rtc_settings` (shared, step 6a, only while `RTC_ENABLED` is true) → booking `FOR UPDATE` | `confirmed_at` (existing); insert generation 1 when the effective default is `rtc` | — |
| Change default channel (N-01, C-01) | actor account (shared) → `rtc_settings` `FOR UPDATE` | `default_channel`, `updated_at` and the `audit_logs` row, in one transaction (§3.4) | — |
| Switch to external link (N-04) | the existing `BookingAdmin::operate()` order → booking `FOR UPDATE` → generation `FOR UPDATE` → its grants | `ending`, reason `switched_to_link`; revoke all grants; `audit_logs` row | Delete; verify twice; then `ended`. The link form opens only after that |
| Switch after the meeting ended (group 5) | the same order | Insert a closing generation `n+1`: `ended`, `switched_to_link`, end claimed and verified now, capacity released now, `ended_by`; `audit_logs` row | — (no room) |
| Administrative end R9 (group 5) | the same order | `ending`, reason `admin`, `ended_by`; revoke grants (`admin`); `audit_logs` row | Delete and verify |
| Voluntary leave R6 (group 5) | account (shared) → booking `FOR UPDATE` → active generation `FOR UPDATE` → the caller's grants | `revoked_at`, `revoke_reason = left` | Remove the caller's connection if it was activated |
| Ensure generation | booking `FOR UPDATE` → generation | Insert generation (generation ≥ 2, only for an already pinned booking) | — |
| Join (grant issue) | account (shared) → booking `FOR UPDATE` → generation `FOR UPDATE` → grants of the role | Revoke non-activated grants of the role; insert grant | Create the room if needed. If the room is created after commit, a second short transaction sets `live` |
| Activate | booking (shared) → generation (shared) → grant `FOR UPDATE` | Set `activated_at`, `participant_sid`, `live_key` (old live grant of the same role → `replaced`) | `UpdateParticipant` permissions; remove the replaced sid |
| Admission | none (read only, consistent read) | Event on refusal (sampled) | — |
| Extension T1 | account → service (shared) → provider `FOR UPDATE` → closures (shared) → booking `FOR UPDATE` → generation `FOR UPDATE` | `effective_ends_at`, `extended_seconds`, `extension_state='pending'`, `deadline_seq+1`, event | Write and read back the deadline record |
| Extension T2 | generation `FOR UPDATE` | `confirmed` or `reverted` (+ revert values) | Revert record if needed |
| Booking change hook | inside the existing operation, after its booking lock: generation `FOR UPDATE` | `ending` + reason, revoke grants | Enforcer deletes the room |
| Enforcer claim | generation `FOR UPDATE SKIP LOCKED` where supported; otherwise a conditional update | `ending` | Delete and verify; then `ended` |

### 5.4 Concurrency control summary
| Condition | Mechanism |
|---|---|
| D-06-C01, one active generation | Unique `active_booking_id`; insert under the booking lock; a duplicate-key error is treated as "already exists" (idempotent) |
| D-06-C02, no reuse or displacement | Raw join id and cookie are single-use secrets. Activation is bound to the browser session hash. Unique `live_key`. A grant can only be issued to the account that is eligible for that role |
| D-09-C04, booking vs extension | Both take the provider row `FOR UPDATE` before the occupancy read |
| One extension | `UPDATE … WHERE id=? AND extension_state IS NULL` → affected rows = 1 |
| Extension vs end | Same generation row; `ending` refuses extension; extension requires `live` |
| Webhook replay | Unique `external_id`; insert-or-ignore |
| N-02-C08 and C-01-C09, confirmation vs setting change | The `rtc_settings` row: shared for the confirmation, exclusive for the change. The change takes no other engine lock, and the confirmation takes this row after the locks it already holds and before `bookings`. So the order stays acyclic and no deadlock is possible. A confirmation sees either the value before the change or after it. The one that takes the lock first is first in the commit order |
| Two administrators changing at once | Exclusive lock on the same row; the second sees the first one's value and gets `409 stale` unless it saw the same value (§3.4) |
| N-04-C04, never both channels | Claim and grant revocation commit before the link form opens. `setMeetingLink()` re-checks the channel under the booking lock |
| F-03, reading extensions in `occupancy()` | Locking read when `$lock = true`. Under MariaDB REPEATABLE READ a plain read could use an older snapshot |
| Join, change or switch reading the latest generation (VER-DB-11, group 5) | The latest generation is read `FOR UPDATE` in `RtcJoin::admitted()` and in the switch. A plain read inside the transaction returned the first snapshot under REPEATABLE READ, so a join that waited on the booking lock behind a switch wrote over the claim: the generation ended `live` with `switched_to_link` (lost update). It was found by the switch/join race on MariaDB and fixed in group 5. It also covered a cancel or reschedule racing a join (group 3 code) |
| Locking only RTC rows | Transactions that lock only RTC rows (enforcer, webhooks, activation T2) never take an engine lock afterwards. This keeps the order acyclic |

**SQLite and MariaDB (D-06-C08):**
- SQLite has no row locks; `lockForUpdate()` and `sharedLock()` are ignored and writes serialize per database. For `rtc_settings` this still gives one value per confirmation, because a whole transaction is serialized against the change.
- Unique-index guarantees behave the same on both engines, including `unique(singleton)`.
- Lock-order and race tests that need real row locks **run on MariaDB only**. This follows the existing ANIS convention (concurrency tests on MariaDB; see the testing policy).

## 6. Capacity protection (D-09; RTC-EXT-16)

### 6.1 Busy-until rule
A booking returned by `BookingService::occupancy()` is busy until:

```text
busy_until = max(bookings.ends_at, s.effective_ends_at)      -- no buffer here
  where s = the booking's generation with extended_seconds > 0
        and capacity_released_at IS NULL
```

**Buffer (N-03, Option C):**
- `freeProviders()` adds the booking's own `buffer_minutes` after `busy_until`, exactly once, as it does today after `ends_at`.
- `busy_until` must never include the buffer. Otherwise the buffer would be counted twice (Code-verified: `occupancy()` adds none, and `freeProviders()` adds it on both sides of the comparison).
- The buffer value comes from the engine only (N-03-C02, C03).

**Example:**
- A booking ends at 10:00 with a 10-minute buffer. It is extended by 15 minutes.
- The provider is busy until 10:15 and free from 10:25.
- A new slot starting 10:20 is refused; a slot starting 10:25 is allowed.
- VER-BE-22 asserts both minutes.

### 6.2 Implementation shape (Design)
- **Base query:** `occupancy()` keeps its query on `bookings`: the `active()` statuses and the ±60-minute window.
- **Extra bookings (F-01):** it adds, by `UNION` or by a second query, the bookings of the same providers that have a generation with an **unreleased hold**, whatever the booking status (`completed`, `no_show`, `cancelled`). This happens when a booking is closed or cancelled while its extended meeting is running or its end is unverified. A hold is unreleased when `extended_seconds > 0 AND capacity_released_at IS NULL`, or when the generation is `ending` and unverified.
- **Extension read (F-03):** one query fetches the unreleased holds for the returned booking ids. Under `$lock = true` it is a **locking read** (`FOR UPDATE`) after `bookings`, which respects the lock order.
- **In-memory value:** it sets a read-only in-memory `busy_until` used by `freeProviders()`. `ends_at` is not overwritten. The `Booking` models are never saved from this path.
- **Schema:** the `bookings` structure does not change.
- **Why one method is not enough (owner instruction):**
  - `occupancy()` provides the data;
  - `freeProviders()` must compare against `busy_until`;
  - the display filters must use the effective end (F-02);
  - the extension itself must take the provider lock **before** the occupancy read (§5.3).
  - Each is tested separately (VER-BE-22, VER-DB-03, 04, 10).

### 6.3 Paths covered (Code-verified callers)
| Path | Method |
|---|---|
| Public listing (no lock) | `availableSlots()` |
| Public hold | `hold()` → `freeAt()` |
| Confirm | `confirm()` |
| Admin create, including attested manual bookings | `createForBeneficiary()` → `freeAt()` |
| Reschedule (normal and exception) | `reschedule()` |
| Assign | `assign()` → `isAvailable()` |
| Admin reschedule slots | `rescheduleSlots()` |

This covers D-09-C03 and C10. The `exception` flag of reschedule and cancel concerns late notice (`isLate()`), not capacity, so it cannot bypass the reservation.

### 6.4 Extension availability check (D-09-C01)
The interval `[effective_ends_at, effective_ends_at + minutes + buffer)` for the provider must have:
- no other busy booking, by the same `occupancy()` and `freeProviders()` logic, excluding the booking itself;
- availability under the provider's rules, with no availability block or closure. This reuses the rule check that `stillBookable()` performs for a booking interval, adapted to an arbitrary interval.

### 6.5 Release (D-09-C07)
| Event | `capacity_released_at` |
|---|---|
| Extension reverted, and the earlier record confirmed | Set |
| Generation `ended` with a verified end **before** `effective_ends_at` | Set (time is freed early) |
| Generation `ended` after `effective_ends_at` | Set (the interval has passed anyway) |
| End unverified (`ending`) | **Not set**: capacity stays reserved (fail-safe) |
| Switched to external link with an accepted extension (N-04-C09) | **Not set** until `effective_ends_at` passes. The meeting continues on the external platform until then |
| Emergency disable (`rtc_disabled`) | As for any verified end |

## 7. Migrations and rollback (D-06-C10)
- **Four migrations,** one per table, created with `php artisan make:migration`, each with a complete `down()`. None is created or run before RTC-06 is authorized (C-01-C15):
  1. `create_rtc_settings_table`: creates the table and inserts the single row `default_channel = 'link'`. Its `down()` drops the table;
  2. `create_booking_rtc_sessions_table`;
  3. `create_rtc_join_grants_table`;
  4. `create_rtc_session_events_table`.
- `down()` order: events → grants → sessions → settings.
- **No change** to existing table structures, and **no data row** in any existing table. The `rtc_channel` row of v0.2.0 is no longer needed (§5.1). No real data is seeded.
- **Rollback procedure:**
  1. `RTC_ENABLED=false`. From this point the confirmation no longer reads `rtc_settings` (§3.4).
  2. The enforcer ends every non-ended generation and verifies it.
  3. Export events if retention requires it. The setting history stays in `audit_logs`, which is not rolled back.
  4. `migrate:rollback --step=4`.
  5. Verify the booking tests are green.
  - The `occupancy()` change tolerates the tables being absent only if guarded. RTC-06 must ship the code and the migrations together, and roll them back together.
  - **Re-applying** after a rollback recreates the row as `link`. The earlier value is not restored automatically. An administrator sets it again, with a new audit row.
- **Tests (C-01-C14):**
  - migrate and rollback on SQLite (suite);
  - migrate, rollback and migrate again on MariaDB;
  - for `rtc_settings`: the single row and its default; refusal of a second row; authorization; one audit row per change and none for a no-op or a `409`; atomic rollback of both writes; the confirmation-versus-change race (MariaDB); behaviour when the row is unreadable; behaviour with `RTC_ENABLED` false.

## 8. Retention and privacy
| Data | Proposed retention | Status |
|---|---|---|
| `rtc_join_grants` | 30 days after the generation ends; then purged | **Proposal.** Technical data; association retention decision pending (SCOPE-PND-18) |
| `rtc_session_events` | Same period as other operational logs, as decided under SCOPE-PND-18 | Pending |
| `booking_rtc_sessions` | Kept for the life of the booking. The rows are the channel pin (N-02), and they hold no personal data. They are needed for the audit of ends and extensions | Pending SCOPE-PND-18. A purge must never remove rows of a booking that still exists |
| LiveKit, Caddy and agent logs | Minimal level; rotation at 14 days or less | Proposal (D-10, infrastructure) |
| `rtc_settings` | One row for the life of the feature. No personal data | Not subject to purge |
| `audit_logs` rows `meeting_channel_changed` | As other audit rows. They are history, not state, so a future purge cannot change the setting (C-01-C07) | Existing policy (no purge today; Code-verified) |

**Privacy:**
- No column holds names, phone numbers, e-mail addresses, health data, meeting URLs, tokens, IP addresses or user agents.
- Pseudonymous identifiers are still personal data, because ANIS can link them (RTC-PRV-01).
- Purge jobs are scheduled commands with `withoutOverlapping()`.

## 9. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version (RTC-05) |
| 0.2.0 | 2026-12-10 | N-01 to N-04 revision. Added: channel pin by generation row; `rtc_channel` lock row; new operations (pin at confirmation, default change, switch to link); concurrency rows; buffer exactness and example; F-01 (closed or cancelled bookings with live holds) and F-03 (locking read); release rules for fallback and emergency disable; retention rule for pin rows. End reason `disabled` renamed `rtc_disabled`. Still three tables; `bookings` unchanged |
| 0.2.1 | 2026-12-10 | C-01 Option B modified: fourth table `rtc_settings` (§3.4) with fields, default, single-row guarantee, change transaction, read rules, failure handling and recovery. The setting row replaces the `rtc_channel` lock row (§5.1, 5.3, 5.4). Four migrations and rollback `--step=4` (§7). Retention rows (§8). The three D-06 tables and `bookings` are unchanged |
| 0.2.2 | 2026-12-10 | Registration (N-07) after the owner's final acceptance: status set to «Completed — Owner Accepted (Architecture & Design)»; no design change |
| 0.3.2 | 2026-12-11 | RTC-06 group 5: `revoke_reason = left`; closing generation for a switch after the end; R9 and R6 operations; locking read of the latest generation (VER-DB-11 lost update fixed); audit field `meeting_channel` (`audit_logs` allow-list, not an RTC table). No column, table or `bookings` change |
| 0.3.1 | 2026-12-11 | RTC-06 group 4: detail value rule (VER-UN-06); event names used by the enforcer and webhooks listed. No column, table or `bookings` change |
| 0.3.0 | 2026-12-11 | RTC-06 group 3: `admission_hash` also holds the CT-01 exchange hash before the exchange (no new column); `request_id` added to the event detail allow-list to match Contracts §3.4. Four tables and `bookings` unchanged |
