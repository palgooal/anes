# ANIS-RTC — RTC-00 Corrections Report (RTC-F01 to RTC-F07)

| Field | Value |
|---|---|
| Status | Draft — Pending Owner Review |
| Date | 2026-12-05 |
| Basis | «ANIS-RTC — RTC-00 Conditional Acceptance & RTC-01 Authorization» |
| Nature | Study and documentation only. No provider, library, SDK, server or recording policy is adopted. |

## 0. Scope governance: documented scope vs formally approved scope

| Source | Status (evidence) | What it says about meetings |
|---|---|---|
| Project Overview 1.0.0 (DR-01) | "Approved" per the 1.1.0 changelog; approving body not stated; text not available (Overview 14.3 "مرجعيات مفقودة") | Unknown |
| Project Overview 1.1.0 (DR-02) | Draft — Under Review | Internal meeting system out of scope (carried into Overview 12.1) |
| Project Overview 1.2.0 / 1.3.x (DR-10, DR-11) | Approved (Internal — Owner, for Development) — **Pending Association Approval** | 12.1: "إنشاء روابط الاجتماعات تلقائيًا، ونظام اجتماعات داخلي" out of MVP |
| Scope document v0.5 (DR-03) | "مسودة للمراجعة والاعتماد، غير معتمدة نهائيًا"; **no association approval**; adopted as the initial functional baseline by owner decision ANIS-DEV-DEC-002 (2026-11-25) | 2.13 and 4.6: remote sessions through an external meeting service approved by the association; 4.12: no internal meeting system |
| SRS PDF (DR-04) | No approval status stated; historical reference for an AppSheet/WhatsApp design, "not a definition of MVP scope" (DR-04) | Remote reflection sessions are "لقاء في الزوم" (pages 13 and 18) |
| CHANGE-REQUESTS 0.3.1 | Register approved internally; "اعتماد السجل لا يعني اعتماد أي طلب فيه"; CR-002 and CR-003 Proposed | No RTC request |

**Conclusion:**
- **Documented scope:** every current source places remote sessions on an external meeting service and excludes an internal meeting system. These sources are Overview 1.3.8 and scope document v0.5, which is the owner baseline.
- **Formally association-approved scope:** none is confirmed in the repository. The scope document itself is a draft, and every owner approval is marked "Pending Association Approval".
- So ANIS-RTC is outside the documented scope and outside any approved scope. It needs ANIS-CR-004, and association approval of both that change request and the base scope.

## 1. Corrections

### RTC-F01 — Transaction boundaries (corrects RTC-00 §4 "revoke inside the transaction")
RTC-00 proposed revoking room access inside the booking transaction, following the `dropMeetingLink()` pattern. **Corrected:** no call to an RTC provider is made inside a booking transaction, because an external call cannot be rolled back. The proposed model:

| Mechanism | Study position |
|---|---|
| Local authorization state | A local record per booking communication (e.g. `session_rooms`: status `active`/`revoked`, `access_version`). The booking transaction updates **only this local state**. It is the single source of truth for "may this person be in this room now". |
| Transactional outbox | In the same transaction, insert an outbox row (`revoke_room`, `close_room`, `remove_participant`) with an idempotency key. Commit or rollback applies to the state change and the outbox row together. |
| After-commit processing | A queued worker reads the outbox after commit and calls the provider. Nothing external runs before commit. |
| Idempotent operations | Every provider call is keyed (booking, room, access_version, operation). Repeating a call cannot re-open access or double-apply. "Room already closed" or "participant already gone" count as success. |
| Retry and reconciliation | Bounded retries with backoff. A periodic reconciliation compares the provider's active rooms and participants with the local state, and removes or closes anything not authorized. Webhook events (participant joined) are checked against the local state, and an unauthorized join triggers removal. |
| Immediate participant revocation | The server API "remove participant" / "close room" is the revocation mechanism. Token expiry is not. |
| Fail-closed | Token issuance and the join page check the local state at request time. If the state is revoked, unknown or unreadable, or the provider status is uncertain, access is refused. A worker failure never re-grants access. Its effect is limited to a delay in removing someone already connected, which reconciliation and alerting then cover. |
| Revocation latency | A target is required (proposal for decision: removal within ≤ 30 s of commit in normal operation, alert if exceeded). It must be measured in a PoC, not assumed. |

**Dependency:** this model needs a running queue worker and scheduler on the server. Neither runs in production today (EXT-WA-06), and cPanel hosting may not support them reliably.

### RTC-F02 — RTC access tokens (withdraws RTC-00 "reuse the OneTimeCode pattern")
RTC-00 suggested the `OneTimeCode` pattern could be reused. **Withdrawn.** OTP codes authenticate a person to ANIS; they do not authorize a media connection. RTC access uses the provider's own access tokens, issued by the ANIS server. Requirements:
- **Room-scoped:** valid for one room only.
- **Participant identity:** an opaque participant ID, never the phone number, name or e-mail.
- **Limited permissions:** publish audio and/or video only as the booking's mode allows; no room-admin, recording or other privileges.
- **Short expiry:** e.g. a few minutes. The value is to be decided.
- **Replay protection** where the provider supports it (unique token ID, single use, not-before time).
- **Issued server-side only:** provider secrets never reach the browser.
- **Revalidation on reconnect:** every new token re-runs the join policy against the local state.
- **Active removal:** the server removes participants when access is revoked.
- **Expiry is not enough:** token expiry alone is **not** a guarantee that an established connection ends. Media usually continues after the token used to join has expired, so revocation always uses the server-side removal of RTC-F01.

### RTC-F03 — Concurrency (corrects RTC-00 §9 "≤ 10 concurrent sessions")
"10" is a **theoretical upper bound on concurrent bookings** under the current assumptions: 10 providers, and no overlapping bookings per provider (`BookingAdmin::isFree()` under lock). It is **not a proven bound on RTC load.** The dimensions to study:

| Dimension | Why it differs from the booking count |
|---|---|
| Concurrent rooms | Rooms may open before the start (early-join window) and close after the end (grace period), so windows of adjacent bookings overlap. Test or demo rooms add more. |
| Concurrent participants | Nominally 2 per room. Companions or interpreters (SCOPE-PND-12, 16) would raise it if ever approved. |
| Multiple devices and tabs | One person may connect from a phone and a laptop, or several tabs. A policy is needed (single active connection per identity vs limited multiple). |
| Reconnection | Old and new connections overlap during network changes. Short spikes are possible. |
| TURN relay usage | Users behind restrictive networks (hospital, mobile carrier) relay all media through TURN, which doubles server traffic for those users. The share is unknown and must be measured. Plan for the worst case. |
| Recording workloads | Server-side recording adds a recorder per room (CPU, memory, egress) plus storage writes. |
| Peak bandwidth | Roughly (participants × per-participant bitrate × up+down) + TURN relay + recording egress. It depends on the audio/video decision and resolution. It must come from load testing, not from 150 sessions/month. |

### RTC-F04 — Signaling (corrects RTC-00 "no WebSocket/broadcasting = gap")
The absence of Laravel Broadcasting, Reverb or Pusher is **not** a gap that requires adding one.
- **What a typical RTC provider or media server supplies** (managed or self-hosted):
  - client SDK signaling (usually a WebSocket to the media server);
  - ICE/STUN/TURN negotiation;
  - media transport, track publish/subscribe, reconnection logic;
  - server APIs (rooms, participants);
  - webhooks.
- **What Laravel needs independently:**
  - the join page (Blade, Vanilla JS per ANIS-DEV-DEC-010);
  - the join policy and token issuance endpoint;
  - provider API calls through the outbox;
  - a signed webhook receiver;
  - local state, audit and reconciliation.
- **Admin status displays** (e.g. "participant connected") can use Fetch polling within DEC-010.
- A Laravel real-time channel becomes a separate decision only if a requirement needs push updates in ANIS pages.

### RTC-F05 — Source verification (corrects RTC-00 "SRS has no calling")
- **Method:**
  - Pages 1–10 were reviewed visually in the PDF viewer.
  - Pages 11–18 were reviewed from the full text extraction (legible, with minor letter-joining artifacts). A visual check was not possible there because the viewer pane narrowed.
  - **A manual confirmation of pages 11–18 by the owner is recommended.**
- **Findings:**
  - **Remote reflection sessions:** "إذا كانت الجلسة التدبرية عن بعد فتكون لقاء في الزوم، وتتكرر حسب حاجة المريض وقرار المرشد" (pages 13 and 18). So the original requirements assume an **external meeting tool (Zoom)**. This was missed in RTC-00 because the search used the Latin "Zoom" only. It supports the external link path; it is not an RTC requirement.
  - **Data privacy agreements:**
    - the provider agreement on data privacy (page 3, «اتفاقية المرشد»);
    - the patient agreement, in person (page 4, section 7);
    - the patient agreement, remote via WhatsApp (page 14, section 3: موافق / غير موافق / رابط الاتفاقية).
    - These are general privacy agreements, **not consent to recording.**
  - **Gender matching** of guides (page 13 section 30, page 18 section 15): male guides with men or women, female guides with women only. This is relevant to any video design. It is not yet in the current documents.
  - **No requirement** for audio/video calling inside the system, session recording, recording storage, data residency or retention was found. "فيديو" appears only as a possible format for plan-follow-up messages (page 16).

### RTC-F06 — Encryption (refines RTC-00 "encryption missing")
| Layer | Meaning | Study notes |
|---|---|---|
| In transit | Signaling over TLS; WebRTC media over DTLS-SRTP, which is mandatory in WebRTC | The media server (SFU) decrypts and re-encrypts hop by hop, so it can access media unless E2EE is used. |
| At rest | Recordings and any stored media encrypted on disk/object storage | Needs key ownership, rotation and residency decisions. |
| End-to-end (E2EE) | Media encrypted between participants' browsers; the server cannot decrypt | Browser support varies; adds complexity. |
| Server-side recording | The server records decoded media | **Conflicts with E2EE:** an SFU that cannot decrypt cannot record. |
| Key management | Who holds the keys (provider, ANIS, KMS/HSM), separation from `APP_KEY`, rotation, residency of keys | Must not reuse `APP_KEY`. |

**E2EE vs recording, options for study only:**
- (a) no E2EE, with server-side recording under strict access control;
- (b) E2EE, and no recording;
- (c) E2EE with client-side recording (complex; integrity and consent issues);
- (d) E2EE by default, with recording sessions explicitly switching to non-E2EE with consent.

No option is adopted.

### RTC-F07 — Independent join policy (does not change LNK)
`Booking::acceptsMeetingLink()` and the LNK behaviour stay unchanged. A separate **Session Join Policy** is proposed for RTC rooms. It reuses existing facts (booking status, delivery method, ownership, assignment, eligibility, `starts_at`/`ends_at`, demo/live kind) but is evaluated independently. Proposal:
1. The booking is confirmed and remote, and its communication mode is RTC (audio or video).
2. The user is either:
   - the booking owner through the existing ownership mechanism (`user_id`); or
   - the actively assigned, active, currently eligible provider (M-1 logic).
   - Administrators are not participants by default (privacy; see decision RTC-DEC-13 candidate).
3. Time window: from `starts_at − early_join` to `ends_at + grace`. Both values are to be decided, e.g. 10 and 10 minutes.
4. The local room state is `active` and its `access_version` matches.
5. The booking kind matches the current mode (demo/live), as in `BookingAdmin::linkable()`.
6. Any failed condition means refusal (fail-closed).

Cancellation, rescheduling, reassignment and closure revoke access through RTC-F01, independently of LNK.
