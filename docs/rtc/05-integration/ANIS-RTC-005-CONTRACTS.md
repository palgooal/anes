# ANIS-RTC-005 — Backend and Frontend Contracts (RTC-05)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/ANIS-RTC-005-CONTRACTS.md` |
| Version | 0.4.1 |
| Date | 2026-12-11 |
| Basis | D-12-C03, N-01, N-02, N-04, C-01; [ANIS-RTC-005](ANIS-RTC-005.md); [Database](ANIS-RTC-005-DATABASE.md); RTC-04 PoC routes (PoC-verified shapes) |
| Status | **Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered in DOCUMENT-REGISTER as DR-29, N-07). Accepted content: 0.2.1; this version only records the acceptance. No route, controller or script exists. Route names are proposals |

## 1. Conventions
- **Request format:** same-origin JSON over Fetch (ANIS-DEV-DEC-010). Each call sends:
  - the session cookie;
  - `X-CSRF-TOKEN` (Laravel `web` group);
  - `Accept: application/json`.
- **Responses are JSON.** Every RTC response includes `server_time` (ISO 8601 UTC, millisecond precision).
- **Errors:** HTTP status plus `{ "error": "<code>", "message": "<Arabic text for the user>", "server_time": … }`. Codes are stable; messages may change.
- **Authorization:** each endpoint re-derives the caller's role for the booking (ANIS-RTC-005 §6.1). Nothing from the client decides a role, a time or a permission.
- **Rate limits:** Laravel `throttle` middleware, values as in the PoC (join 60/min, activate and extend 120/min, per user). These are to be tuned in RTC-06.
- **Kill switch:** when `RTC_ENABLED=false`, every RTC endpoint returns `404`, and pages show the LNK behaviour.

## 2. Routes

| # | Method and path | Middleware | Caller | Purpose |
|---|---|---|---|---|
| R1 | `GET /rtc/bookings/{booking}` | web, auth | Beneficiary, provider | Meeting page: device check and room |
| R2 | `GET /rtc/bookings/{booking}/state` | web, auth | Beneficiary, provider | Channel, generation state, times, extension options |
| R3 | `POST /rtc/bookings/{booking}/join` | web, auth, throttle | Beneficiary, provider | Issue a grant (§3.2) |
| R4 | `POST /rtc/grants/{joinId}/activate` | web, auth, throttle | Same browser | Activate media permissions (§3.3) |
| R5 | `POST /rtc/bookings/{booking}/extend` | web, auth, throttle | Provider | Extension (§3.4) |
| R6 | `POST /rtc/bookings/{booking}/leave` | web, auth | Beneficiary, provider | Voluntary leave; revokes the caller's grant; the room stays for the other party |
| R7 | `GET /internal/rtc/admit` | none (loopback only; Caddy `forward_auth`) | Caddy | Pre-admission (§3.5) |
| R8 | `POST /webhooks/rtc/livekit` | none (loopback only; CSRF excluded) | LiveKit | Webhooks (§4) |
| R9 | `POST /staff/bookings/{booking}/rtc/end` | web, auth, staff | Administrator | Administrative end (RTC-FR-11) |
| R10 | `POST /staff/bookings/{booking}/rtc/switch-to-link` | web, auth, staff | Administrator | **Permanent** switch to the external link: end, revoke, verify (§3.6; N-04) |
| R11 | `GET /staff/bookings/{booking}/rtc` | web, auth, staff | Administrator | Admin card state (no media, no identities) |
| R12 | `GET` and `PUT /staff/settings/meetings` | web, auth, staff, `manage-meeting-channel` (proposed; same rule as `manage-bookings`) | Active administrator | Default meeting channel and the read-only switch state (§3.7; N-01) |
| R13 | `OPTIONS` and `POST https://<rtc host>/rtc/session` | throttle; no session, no CSRF, no cookie encryption; signalling host only | The meeting page, cross-origin from the ANIS origin | One-time admission exchange: code → host-only admission cookie (§3.2A; CT-01, added 0.3.0) |

**Binding and visibility:**
- `{booking}` is bound by id.
- An unauthorized caller gets `404`, never `403`, so the existence of bookings is not revealed. This follows the existing booking pages.
- Staff routes follow the existing `Staff\BookingAdminController` authorization.
- **As implemented (0.3.2, group 5):**
  - R9, R10 and R11 sit in the existing staff bookings group, so `{booking}` is bound by `reference` there, as for `staff.bookings.show`. The participant routes R1 to R6 are bound by id.
  - Route names: `rtc.meeting` (R1), `rtc.state` (R2), `rtc.leave` (R6), `staff.bookings.rtc` (R11), `staff.bookings.rtc.end` (R9), `staff.bookings.rtc.switch` (R10).
  - R1, R2 and R6 return `404` while `RTC_ENABLED=false`. R9, R10 and R11 stay reachable, so the administrator can still switch a pinned booking to the link (ANIS-RTC-005 §6.4).
  - R9 to R11 carry the staff group's middleware (`role:staff`, `can:manage-bookings`): a staff account without that permission gets `403`, and a beneficiary is redirected to the portal, as on every staff booking route (`BookingAdminHttpTest`).
  - Every R1, R2, R6 and R9 to R11 response is `Cache-Control: no-store`. R1 also sends `Referrer-Policy: no-referrer`.
  - R1 is a minimal page in this phase. The full meeting interface belongs to RTC-07 (FRONTEND).

## 3. Contracts

### 3.1 State (R2)
```json
{
  "server_time": "2026-12-20T09:59:58.120Z",
  "channel": "rtc",
  "role": "provider",
  "booking": { "starts_at": "…", "ends_at": "…", "effective_ends_at": "…" },
  "meeting": {
    "status": "live",
    "mode": "video",
    "effective_ends_at": "2026-12-20T10:45:00Z",
    "extended_seconds": 0,
    "extension_state": null,
    "joinable_from": "2026-12-20T10:00:00Z",
    "device_check_from": "2026-12-20T09:50:00Z"
  },
  "extension": { "available": false, "options": [], "opens_at": "2026-12-20T10:40:00Z" }
}
```
- `channel` is one of `rtc`, `rtc_unavailable`, `link` or `none` (ANIS-RTC-005 §6.3).
  - When it is `link`, `meeting` is null and the page shows the LNK link through the existing path.
  - When it is `rtc_unavailable` (technical switch off for a pinned booking), `meeting` carries only `status` and no join or extension option is offered.
- `booking.effective_ends_at` is the end that the page uses for display, including after a fallback with an accepted extension (F-02).
- `extension` is present for the provider only, and is advisory. R5 decides.
- **`meeting.extension_state`** (amendment 0.4.1, owner, RTC07-F3-OBS-01, 2026-12-12; additive): `null` (no extension), `pending`, `confirmed` or `reverted`, as R5 leaves the generation.
  - The page counts an extension, its new end and the beneficiary's notice only when it is `confirmed`.
  - While `pending`, `effective_ends_at` and `extended_seconds` already carry the claimed extension: the page keeps the last confirmed end, or `booking.ends_at` when it has none, which is the original end of the meeting.
  - When `reverted`, `effective_ends_at` is the earlier end again, while `extended_seconds` stays non-zero (the capacity stays held).
  - No other field, rule or endpoint changes. R5, its transactions, locks and capacity hold are unchanged.
- `status` is one of `none` (not yet provisioned), `provisioned`, `live`, `ending` or `ended`.
- **As implemented (0.3.2, B11):**
  - R2 only reads, under shared locks. It never creates a room, a grant or a generation.
  - `meeting` also carries `end_reason` while `ending` or `ended`, so the page can tell an end at the deadline from an administrative end or a switch.
  - A generation ended for a reschedule or a reassignment is reported as `none`, because the next R3 provisions a new one (VER-BE-07).
  - `booking.effective_ends_at` is the accepted extension's end while its capacity is held, and the meeting end after a switch (F-02). Otherwise it is `ends_at`.
  - `device_check_from` is the start minus 600 s. `extension.opens_at` is the effective end minus 300 s.
- **R6 (as implemented):**
  - It revokes only the caller's unrevoked grants for this browser session, with `revoke_reason = left`, and logs `grant_revoked`.
  - After the commit it removes the caller's connection if that grant was activated.
  - The room and the other party's grants stay.
  - Response: `{ "server_time": "…", "left": true|false }`. Calling it a second time returns `left: false`.
  - The admission check (R7) refuses the revoked grant from then on (VER-IT-04).

### 3.2 Join (R3)
**Request:** `{ "mode": "video" | "audio", "proof": "<sha256 hex of a random nonce kept by the page>" }`.
- `mode` is honoured only from the beneficiary, and only for the first join of a generation (RTC-DEC-02). For any other caller it is ignored.
- `proof` (added 0.3.0, CT-01-C04): the page draws a nonce of 256 bits, keeps it in memory, and sends only its hash. Without a 64-hex `proof` the answer is `422 invalid_request`.

**Response 200:**
```json
{
  "server_time": "…",
  "ws_url": "wss://rtc.<domain>",
  "token": "<LiveKit JWT, connect-only, no publish/subscribe>",
  "join_id": "<random, 43 chars>",
  "exchange": { "url": "https://rtc.<domain>/rtc/session", "code": "<random, 43 chars>", "expires_at": "…" },
  "role": "beneficiary",
  "mode": "audio",
  "effective_ends_at": "…"
}
```
- **No cookie is set by R3** (changed in 0.3.0 by CT-01). The text of 0.2.2 is kept here for the record: *"Header: `Set-Cookie: __Secure-anis_rtc_adm=<secret>; Domain=rtc.<domain>; …`. The domain layout decides whether a parent-domain cookie or a top-level redirect handshake is used. Recorded as an open design item, CT-01."* A response from the ANIS host cannot set a cookie for the signalling host without widening it to the parent domain, which CT-01-C08 forbids. The page exchanges `exchange.code` at R13 instead (§3.2A).
- **Idempotency:** a repeated join from the same browser and role revokes the previous non-activated grant and returns a new one (`superseded`). An activated grant is replaced only when the new grant activates (§3.3).

**Errors:**

| Status | `error` | When |
|---|---|---|
| 404 | `not_found` | Not the caller's booking, RTC disabled, or channel is not `rtc` |
| 409 | `too_early` | Before `joinable_from` |
| 409 | `ended` | After `effective_ends_at`, or generation `ending` or `ended` |
| 409 | `switched_to_link` | Booking moved to LNK |
| 423 | `ineligible` | Provider no longer eligible, or account inactive |
| 503 | `media_unavailable` | LiveKit API failed or unconfirmed deadline record; nothing issued |
| 503 | `config_unsafe` | Auto-create guard tripped (PoC `configurationSafe`) |
| 422 | `invalid_request` | `proof` missing or malformed (0.3.0) |
| 429 | `throttled` | Rate limit |

### 3.2A Admission exchange (R13; CT-01, owner-approved option B)
**Request:** `POST https://<rtc host>/rtc/session`, `Content-Type: application/json`, `credentials: "include"`, body `{ "join_id", "code", "proof": "<the nonce itself>" }`. The page sends it immediately after R3 and before connecting the WebSocket.

**Checks, in this order, in one transaction under the approved lock order (Database §5):**
1. R13 exists only on the configured signalling host; any other host → `404`. `RTC_ENABLED=false` → `404`.
2. `Origin` must equal the configured ANIS origin exactly; otherwise `403 forbidden_origin` with no CORS headers. A body that is not JSON → `403` (no simple-request form posts). The code is read from the JSON body only; values in the URL are ignored (CT-01-C07).
3. Format checks → `422 invalid_request`.
4. Participants, booking `FOR UPDATE`, role re-derived (CT-01-C05); generation and grant `FOR UPDATE`.
5. The stored `admission_hash` must equal `HMAC(app key, "rtc-exchange" | code | sha256(nonce) | generation id | identity | browser_session_hash)`. Any difference → `404` (CT-01-C04).
6. Issued more than 30 s ago → `410 expired` (CT-01-C02). Role, channel or generation no longer valid → `404` (CT-01-C05, C10).
7. Consumption is one conditional `UPDATE … SET admission_hash = sha256(cookie) WHERE id = ? AND revoked_at IS NULL AND admission_hash = <expected>`; exactly one row or the request fails (CT-01-C03).

**Response 200:** `{ "server_time": "…" }` with
`Set-Cookie: __Secure-anis_rtc_adm=<256-bit secret>; Path=/rtc; Expires=<effective end + 15 min>; Secure; HttpOnly; SameSite=Strict` — **no `Domain` attribute**, so the cookie belongs to the signalling host only (CT-01-C08). Headers: `Access-Control-Allow-Origin: <ANIS origin>` (never `*`), `Access-Control-Allow-Credentials: true`, `Vary: Origin`, `Cache-Control: no-store, private` (CT-01-C07, C09).

**Preflight:** `OPTIONS` answers `204` with `Allow-Methods: POST`, `Allow-Headers: Content-Type`, `Max-Age: 600` for the ANIS origin only; any other origin → `403`.

**Binding to the browser session (CT-01-C04), stated with its limit:** the signalling host never receives the ANIS session cookie, and CORS or SameSite alone do not prove a session. The binding is therefore carried as follows:
- At R3 (same-origin, authenticated, CSRF-protected) the keyed exchange hash includes `browser_session_hash` and the hash of a nonce only that page holds.
- At R13 the nonce must be presented; a code stolen from a response without the page's memory fails.
- At R4 the ANIS session cookie must again match `browser_session_hash`, so media permissions are given only to the session that joined.
- **Limit:** a script running inside the joining page itself (XSS) holds both the code and the nonce. That case is out of scope of the exchange and depends on the meeting page's own protections (CSP and output escaping), to be checked with the frontend page.

**Errors:** `403 forbidden_origin`, `404 not_found`, `410 expired`, `422 invalid_request`, `429 throttled`. Each refusal writes `admission_refused` with the `refusal` code only (`exchange_mismatch`, `expired`, `revoked`, `ineligible`, `ended`, …).

**Host names (CT-01-C13):** `RTC_HOST_ANIS`, `RTC_HOST_RTC` and `RTC_HOST_TURN` are configuration only. They must be three distinct host names under the same parent; otherwise every RTC route answers `404`. No final name is adopted and no DNS is changed.

### 3.3 Activate (R4)
- **Request:** `{ "participant_sid": "PA_…" }`. The browser session must be the one the grant was issued to.
- **200:** `{ "server_time": "…", "permissions": { "publish": ["camera","microphone"], "subscribe": true }, "effective_ends_at": "…" }`. Audio mode publishes `["microphone"]` only.
- **Errors:**
  - `404 not_found`: unknown, revoked or foreign grant;
  - `409 not_connected`: no such participant in the room;
  - `409 identity_mismatch`;
  - `410 expired`: the connect window passed;
  - `503 media_unavailable`.
- **Idempotency:** a repeated activation of the same grant with the same sid returns 200.

### 3.4 Extend (R5, provider only)
- **Request:** `{ "minutes": 5 | 10 | 15, "request_id": "<uuid from client>" }`.
- **200:** `{ "server_time": "…", "effective_ends_at": "…", "extended_seconds": 600, "state": "confirmed" }`.

**Errors (codes mirror the PoC `SessionExtension::MESSAGES`):**

| Status | `error` |
|---|---|
| 403 | `not_provider` |
| 409 | `window_not_open` |
| 409 | `final_seconds` (RTC-EXT-15) |
| 409 | `already_extended` |
| 409 | `ended` |
| 409 | `conflict` (provider busy, or a buffer conflict with another booking) |
| 409 | `unavailable` (outside availability rules, or a block or closure) |
| 422 | `invalid_minutes` |
| 503 | `not_confirmed` (media server did not confirm; reverted, end unchanged) |

- **Idempotency:** `request_id` is stored in the event detail. A repeated request with the same id returns the first outcome.
- **Broadcast:** on success the server writes the room metadata record. Both clients observe `RoomMetadataChanged` and call R2, so the beneficiary's notification always comes from server state (RTC-EXT-06).

### 3.5 Admission (R7, Caddy only)
- **Input:** Caddy forwards `Cookie`, `Origin`, `X-Forwarded-Host`, `X-Forwarded-Uri` (with the `access_token` query) and `X-Forwarded-For`.
- **Output:**
  - `200` with an empty body means admit;
  - `401` or `403` with an empty body means refuse.
- **No body detail** reaches the client. The refusal reason is recorded as an `admission_refused` event with the `refusal` code only.
- **Loopback-only:** requests from any address other than loopback get `404`.

**Amendment R7-A1 (owner, 2026-12-11; RTC07-F1-OBS-01; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4D).** The text above is kept as written; the output changes as follows.
- **Why:** after R4 the media server refreshes the client's token with the media permissions. A full reconnection joins with that token, so it had media before any new R4. From now on the media server only ever sees a token issued by R7 for the connection it admits.
- **Output on admit:** `200`, empty body, and the response header `X-Anis-Rtc-Token`: a new connect-only token signed by ANIS after every check above passed (original token, grant, admission cookie, origin, host). Same identity, room and join reference (`metadata.j`) as the grant; `canPublish`, `canSubscribe` and `canPublishData` false; no publish source; no forbidden grant; lifetime `anis_rtc.connect_seconds`. Refusals carry no such header.
- **Caddy, in this order (`route`):** remove any `X-Anis-Rtc-Token` the client sent; `forward_auth` to R7 copying `X-Anis-Rtc-Token`; refuse with `401` when it is missing (fail closed); set the `access_token` query **and** the `Authorization: Bearer` header to it, so no client token reaches the media server; remove `X-Anis-Rtc-Token`; then proxy. It never reaches the client, and no log records it.
- **Media still comes from R4 only:** the media server learns the permissions from R4's `UpdateParticipant`, for the activated connection only.
- Host separation and LB-01 (the media server's own ports are not reachable from outside) are unchanged and remain a precondition.

### 3.6 Fallback (R10, then the existing LNK route)
**R10 request:** `{ "reason": "<text, required>", "confirm_permanent": true }`. Without `confirm_permanent`, the response is `422`.

**R10 responses:**

| Status | Body | Meaning |
|---|---|---|
| 202 | `{ "state": "ending" }` | Accepted; deletion in progress |
| 200 | `{ "state": "ended", "verified": true }` | Deletion verified; the LNK form is enabled |
| 409 | `{ "error": "end_unverified" }` | Fallback stays blocked (RTC-FR-13) |
| 409 | `{ "error": "already_link" }` | The booking is already on the external link |

**Semantics (N-04):**
- `verified: true` only after two absent reads at least 2 s apart, with all grants revoked (ANIS-RTC-005 §11). A sent delete is never reported as verified.
- The switch is audited with actor and reason.
- Booking status, session result and `ends_at` are unchanged.

**Then** the existing `setMeetingLink` route accepts a link for this booking, because the channel now resolves to `link` permanently (N-04-C05). R3 for this booking returns `409 switched_to_link` from the claim commit onward.

**As implemented (0.3.2, B10):**
- **Unified refusal (owner, 2026-12-11):** this paragraph said `channel_link` while the R3 error table (§3.2) names `409 switched_to_link`. The owner adopted `switched_to_link` for a booking switched permanently, and the text now says so. A join after the claim is refused `409 switched_to_link`, and so is the admission check (R7). `channel_link` is not a response code.
- **Further refusals:**
  - `422 confirm_permanent` when the confirmation is missing;
  - `422 reason` when the reason is under 10 or over 500 characters;
  - `409 meeting_over` when the meeting has ended.
- **Repeating R10:**
  - before the end is verified, it returns `202 ending` again;
  - after it is verified, it returns `200 ended`;
  - it never ends a new generation or audits twice.
- **The switch:**
  - It claims the generation (`ending`, `end_reason = switched_to_link`, `ended_by`) and revokes every grant in the same transaction.
  - The room is deleted after the commit.
  - `verified` follows the second absent read, at least `RtcEnforcer::SECOND_READ_SECONDS` after the first.
- **A meeting that had already ended** gets a closing generation `n+1`, already `ended` with `switched_to_link`, so the channel resolves to `link` with no room to delete (DATABASE §5).
- **R9:**
  - `{ "reason": "<10 to 500 characters>" }`. It ends the active generation (`end_reason = admin`) and revokes its grants.
  - Responses: `200 { "state": "ended", "verified": true }`, or `"ending"` while the deletion is not yet verified. With no active meeting: `409 no_meeting`.
  - Audited as `booking.meeting_ended_by_admin`, with the reason.
- **R11** returns:
  - `channel` and `server_time`;
  - `meeting`: generation, status, end reason, effective end, extension, claim and verification times, `end_unverified`, and the roles connected;
  - `fallback`: `available`, `state`, `link_form_enabled`.
  - No identity, name, token, URL or IP.
- **Audit:** `booking.meeting_switched_to_link`, with the reason and `meeting_channel: rtc → link`.

### 3.7 Meeting settings (R12, N-01)
**GET response:**

```json
{
  "technical_switch": "off",
  "default_channel": "link",
  "effective_default": "link",
  "changed_at": "…",
  "history": [ { "at": "…", "actor": "<display name>", "from": "link", "to": "rtc", "reason": "…" } ]
}
```

- `default_channel` and `changed_at` come from the `rtc_settings` row ([Database §3.4](ANIS-RTC-005-DATABASE.md); C-01).
- `history` comes from `audit_logs`, for display only. It never decides the value (C-01-C07).
- When the row is unreadable, `default_channel` is `null` and the body carries `error: "setting_unavailable"`.

**PUT request:** `{ "default_channel": "rtc" | "link", "expected_current": "rtc" | "link", "reason": "<text, required>" }`. `expected_current` is the value the page showed.

| Status | Meaning |
|---|---|
| 200 | Saved and audited in one transaction (C-01-C08). Applies to bookings confirmed from now on; no existing booking changes (C-01-C10). When the technical switch is off, the body carries `effective_default: "link"` and a `notice: "switch_off"`. Saving `rtc` is allowed, but the effective default stays `link` (N-01-C07). When the new value equals the current one, nothing is written and the body carries `notice: "unchanged"` |
| 403 / 404 | Not an authorized administrator (C-01-C05) |
| 409 `stale` | The current value differs from `expected_current`: another administrator changed it. Nothing is written; the body carries the current value |
| 422 | Missing reason or an invalid value |
| 503 `setting_unavailable` | The `rtc_settings` row is missing or invalid. Nothing is written; the runbook restores the row (C-01-C11) |

**Never returned:** keys, secrets, server addresses or any LiveKit configuration (N-01-C08).

## 4. Webhook contract (R8)
- **Request:** `Content-Type: application/webhook+json`; `Authorization: <JWT>`. The JWT has `iss` = API key and a `sha256` claim of the raw body. The body is a LiveKit `WebhookEvent` (`event`, `id`, `createdAt`, `room`, `participant`).
- **Verify:**
  1. JWT signature (HS256, LiveKit secret).
  2. `exp`/`nbf` with 10 s tolerance.
  3. Body hash equality.
  4. On any failure, `401` and nothing stored.
- **Idempotency:** insert the event with `external_id = id`. On a duplicate, return `200` and skip.
- **Handled:** `participant_joined` (sweep), `participant_left`, `room_finished`, `room_started`.
- **Ignored but logged:** `track_*`.
- **Responses:** `200` within 1 s. Heavy work (sweep, delete) runs after the response, or through the enforcer.
- **No effect on bookings or results** (RTC-DEC-15).
- **As implemented (0.3.1, B9):**
  - Loopback only and `404` while `RTC_ENABLED=false`, like every RTC route. Malformed body: `422`, nothing stored.
  - The event is matched to a generation by the full room name `<room_name>-g<n>`, so an event of an earlier generation never touches a later one. Unknown room: stored with no generation.
  - Kinds other than the four handled ones are stored as `webhook_other`. Neither the identity nor the connection id is stored; only the role.
  - Follow-up checks the current state, never the event's word: `participant_joined` sweeps that connection; `room_finished` of an `ending` generation runs the enforcer's close, which ends it only after the room is verified absent. An event created before its generation has no follow-up.

## 5. Flows (sequence summaries)

| Flow | Steps |
|---|---|
| **Join** | R1 page → R2 state → device check (local only) → R3 join → `Room.connect(ws_url, token)` (Caddy R7 admits) → R4 activate → publish |
| **Extension** | Provider R2 shows options from `opens_at` → R5 → server T1 → deadline record → T2 → 200 → metadata change → both clients R2 → countdown updated; beneficiary banner |
| **Reconnection** | Client `Reconnecting` → `Reconnected` (same grant; admission still valid) → R2 re-sync. On `Disconnected` with reason ≠ server end, the user may press "Rejoin" → R3 → R4 (the old connection is replaced) |
| **Revocation** | Booking change (cancel, reschedule, reassign, close) or R9 → generation `ending`, grants revoked → enforcer deletes the room → clients receive `Disconnected(ROOM_DELETED)` → R2 shows `ended` or `switched_to_link` |
| **Fallback** | Admin R10 → `ending` → verified → admin stores the link (existing LNK) → participants' R2 shows `channel: link`, and the page reveals the link through the existing LNK rule |
| **Deadline** | Agent and enforcer at `effective_ends_at` → room deleted → `Disconnected` → page shows "انتهت الجلسة"; R3 returns `ended` |

## 6. Session states seen by the client
| `channel` | `meeting.status` | UI state ([Frontend](ANIS-RTC-005-FRONTEND.md)) |
|---|---|---|
| `none` | — | No meeting block (in person, cancelled, ended) |
| `link` | — | Existing LNK behaviour |
| `rtc` | `none`, `provisioned` | Before start: device check from 10 minutes before; join disabled until `joinable_from` |
| `rtc` | `live` | Join or in-room |
| `rtc` | `ending` | "Ending…"; no join |
| `rtc` | `ended` | "Session ended"; no rejoin |
| `rtc_unavailable` | any | "The integrated meeting is temporarily unavailable"; no join (ANIS-RTC-005 §6.4) |
| `link` after a switch | — | Existing LNK link, visible until `effective_ends_at` |

## 7. Open contract items
| ID | Item | To settle in |
|---|---|---|
| CT-01 | Admission cookie across `anis.*` and `rtc.*` host names (parent-domain cookie vs handshake) | **Decided 2026-12-11 (owner, option B): one-time exchange code, host-only cookie (§3.2A).** Kept here for traceability |
| CT-02 | Exact throttle values | RTC-06 |
| CT-03 | Whether R6 "leave" should end the room when the provider leaves | Owner, if needed; the default keeps the room until the deadline (RTC-DEC-07) |

## 8. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version (RTC-05) |
| 0.2.0 | 2026-12-10 | R12 meeting settings (N-01); `rtc_unavailable` channel (N-02); permanent fallback semantics and verification rule for R10 (N-04); `effective_ends_at` for display (F-02) |
| 0.2.1 | 2026-12-10 | C-01: R12 reads and writes `rtc_settings`; history from `audit_logs` for display only; `expected_current`, `409 stale`, `422`, `503 setting_unavailable` and `notice: "unchanged"` |
| 0.2.2 | 2026-12-10 | Registration (N-07) after the owner's final acceptance: status set to «Completed — Owner Accepted (Architecture & Design)»; no design change |
| 0.4.1 | 2026-12-12 | R2: `meeting.extension_state` added (owner-approved limited amendment, RTC07-F3-OBS-01). Additive; no other contract change |
| 0.4.0 | 2026-12-11 | Amendment R7-A1 (owner, RTC07-F1-OBS-01): on admit, R7 returns a connect-only substitute token in `X-Anis-Rtc-Token`; Caddy replaces the client's token with it (query and Authorization), fail closed. §3.5 original text kept |
| 0.3.2 | 2026-12-11 | RTC-06 group 5 (B10, B11): R1, R2, R6, R9, R10, R11 as implemented (§2, §3.1, §3.6); staff routes bound by reference; the conflict between §3.6 `channel_link` and the §3.2 table `switched_to_link` resolved in favour of the table, and §3.6 unified on `switched_to_link` after the owner's adoption. No contract shape changed |
| 0.3.1 | 2026-12-11 | RTC-06 group 4 (B8, B9): R8 as implemented (§4); R13 preflight named `rtc.exchange.preflight`; R3 after a meeting ended at its deadline, by an administrator or by the switch returns `ended` and never provisions a new generation (only a reschedule or reassignment does, VER-BE-07). No contract shape changed |
| 0.3.0 | 2026-12-11 | CT-01 (owner-approved limited change, option B; Decision Register §2D): R3 no longer sets a cookie and returns `exchange`; R3 takes `proof`; new R13 exchange (§3.2A) with its binding mechanism and limit; `invalid_request`; configurable host names. The 0.2.2 cookie text is quoted, not deleted. No other contract changed |
