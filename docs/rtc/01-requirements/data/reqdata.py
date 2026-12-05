"""Structured RTC-01 Revision-02 requirement data: single source for 02 (requirements) and 05 (RTM)."""

# change: U = unchanged, R = revised, N = new, S:<ids> = superseded by
# rel: R1A first release (audio phase), R1V first release (video phase), R1 first release (both),
#      FUT future capability (not first release), STUDY study/RTC-03 activity, GOV governance
# status: OPA owner provisional (association pending), OAB owner-approved study baseline,
#         POR proposed pending owner review, DEF deferred, EXS existing approved decision; +A association, +L legal
# verify: DR document review, MT manual test matrix, AT automated test (at implementation), PoC, LT load test,
#         PE provider evaluation (RTC-03), LR legal review, AR association review

R = []


def req(i, g, d, src, rel, prio, deps, acs, st, own, ch, decs, finds, ver, cw=False):
    R.append(dict(id=i, group=g, desc=d, src=src, rel=rel, prio=prio, deps=deps, acs=acs, status=st,
                  owner=own, change=ch, decs=decs, finds=finds, verify=ver, cw=cw))


# ---------------- RTC-FR ----------------
req('RTC-FR-01', 'FR', 'One-to-one **audio** session between the booking owner and the assigned provider; first capability in the audio-first sequence', 'OWN-A; RTC-DEC-02', 'R1A', 'M', 'CR-004; DEV-PND-04', ['RTC-AC-01'], 'OPA+A', 'ASSOC', 'R', ['RTC-DEC-02'], ['RTC-F09'], 'MT; PoC')
req('RTC-FR-02', 'FR', 'One-to-one **video** session (audio always included), delivered after the audio phase on the same unified RTC engine; camera optional', 'OWN-A; RTC-DEC-02', 'R1V', 'M', 'RTC-FR-01; DEV-PND-04', ['RTC-AC-01'], 'OPA+A', 'ASSOC', 'R', ['RTC-DEC-02'], ['RTC-F09'], 'MT; PoC')
req('RTC-FR-03', 'FR', 'Superseded: participant limit now specified by RTC-CMP-01 to RTC-CMP-03', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-CMP-01,RTC-CMP-02,RTC-CMP-03', ['RTC-DEC-14'], ['RTC-F14'], '—')
req('RTC-FR-04', 'FR', 'Microphone and (in video mode) camera selection before and during the session; choice remembered on the device only', 'OWN-R', 'R1', 'M', 'RTC-DEV-05', ['RTC-AC-01', 'RTC-AC-12'], 'POR', 'OWN', 'U', [], [], 'MT')
req('RTC-FR-05', 'FR', '**Local device preflight** (permissions, microphone level, camera preview in video mode, connectivity test) available from 10 minutes before `starts_at`; preflight transmits **no media** to the other participant', 'OWN-R; RTC-DEC-07', 'R1', 'M', 'RTC-BR-02; RTC-NFR-13', ['RTC-AC-03'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-07'], ['RTC-F10'], 'MT; AT')
req('RTC-FR-06', 'FR', 'Mute/unmute and camera on/off with visible state for both sides; in an audio-only booking the camera control is absent and video publishing is refused server-side (RTC-SEC-14)', 'OWN-R; RTC-DEC-02', 'R1', 'M', 'RTC-SEC-14; RTC-DEV-06', ['RTC-AC-12'], 'OPA+A', 'OWN', 'R', ['RTC-DEC-02'], ['RTC-F20', 'RTC-F21'], 'MT; AT')
req('RTC-FR-07', 'FR', '**Room lifecycle:** one room per booking per access generation; created for an RTC-mode booking, closed at `ends_at`, on closure, on revocation or on mode switch; a new generation is created when access is re-granted (RTC-SEC-15); never shared between bookings or between Demo and Live (RTC-SEC-13)', 'OWN-R; RTC-F01; RTC-F32', 'R1', 'M', 'RTC-SEC-05; RTC-SEC-13; RTC-SEC-15', ['RTC-AC-04', 'RTC-AC-14', 'RTC-AC-15'], 'POR', 'OWN', 'R', [], ['RTC-F01', 'RTC-F31', 'RTC-F32'], 'AT; PoC')
req('RTC-FR-08', 'FR', 'Join entry points in the provider dashboard, the beneficiary dashboard and «حجوزاتي», shown only when RTC-BR-01 allows (preflight from `starts_at` − 10 min); absent from the HTML source otherwise', 'OWN-R; LNK-4 (UI pattern only)', 'R1', 'M', 'RTC-BR-01', ['RTC-AC-02', 'RTC-AC-03'], 'POR', 'OWN', 'R', ['RTC-DEC-07'], [], 'AT; MT')
req('RTC-FR-09', 'FR', '**Reconnection:** automatic reconnect after network loss **only until `ends_at`**, each attempt revalidated server-side (RTC-SEC-03); provider reconnection capability to be verified in RTC-03', 'OWN-R; RTC-F02; RTC-F11', 'R1', 'M', 'RTC-SEC-03; provider evaluation', ['RTC-AC-06'], 'POR', 'OWN', 'R', ['RTC-DEC-07'], ['RTC-F10', 'RTC-F11'], 'PE; PoC; MT')
req('RTC-FR-10', 'FR', '**Ending:** either participant may leave; RTC communication terminates at the scheduled `ends_at` (authoritative server time); **no automatic grace period and no rejoining after `ends_at`**; extension deferred', 'OWN-R; RTC-DEC-07', 'R1', 'M', 'RTC-NFR-13; RTC-FR-12', ['RTC-AC-03'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-07'], ['RTC-F10'], 'AT; PoC')
req('RTC-FR-11', 'FR', '**Revocation on lifecycle events:** cancellation, rescheduling, reassignment to another provider, administrative closure, loss of eligibility or role, and mode switch revoke access in local state inside the booking transaction; provider-side removal follows after commit (RTC-SEC-05)', 'OWN-R; RTC-F01; RTC-F07', 'R1', 'M', 'RTC-SEC-05; RTC-SEC-06', ['RTC-AC-04'], 'POR', 'OWN', 'U', ['RTC-DEC-07', 'RTC-DEC-08'], ['RTC-F01'], 'AT; PoC')
req('RTC-FR-12', 'FR', '**Actual disconnection:** revoked participants are removed through the provider server API and the removal is **verified** (provider state or event); token expiry is not evidence of disconnection; an unverified removal raises an alert and is retried (RTC-SEC-05)', 'OWN-R; RTC-F02; RTC-F08; RTC-F11', 'R1', 'M', 'RTC-NFR-05; provider evaluation', ['RTC-AC-04', 'RTC-AC-19'], 'POR', 'OWN', 'R', ['RTC-DEC-07', 'RTC-DEC-08'], ['RTC-F08', 'RTC-F11'], 'PE; PoC; AT')
req('RTC-FR-13', 'FR', '**External fallback (manual):** after unsuccessful reconnection an authorized administrator may switch the booking to the external-link mode; RTC access is revoked, disconnection requested and verified **before** the link is activated; if termination cannot be verified the fallback stays blocked and the case is escalated (safe handling, RTC-BR-07); no automatic switch back to RTC; booking identity, provider and time preserved; reason, actor, timestamps and transition audited; no secret URL sent through WhatsApp; previously copied external URLs cannot necessarily be revoked locally (RTC-BR-11)', 'OWN-A; RTC-DEC-08; LNK-1 to 8', 'R1', 'M', 'RTC-BR-04; RTC-BR-07; RTC-BR-11; LNK', ['RTC-AC-07', 'RTC-AC-19'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-08'], ['RTC-F15'], 'AT; MT')
req('RTC-FR-14', 'FR', 'Superseded: connection status views now specified by RTC-OUT-09 and RTC-OUT-10', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-OUT-09,RTC-OUT-10', ['RTC-DEC-15'], [], '—')
req('RTC-FR-15', 'FR', '**Recording (future, disabled by default):** not part of the first RTC release; the architecture must allow an optional Recording Module later, governed by RTC-PRV-04 to 06', 'OWN-A; RTC-DEC-03', 'FUT', 'COND', 'RTC-DEC-03/04; legal review', ['RTC-AC-11'], 'OPA+A+L', 'ASSOC/LEGAL', 'R', ['RTC-DEC-03', 'RTC-DEC-04'], ['RTC-F12'], 'DR (extensibility only)')
req('RTC-FR-16', 'FR', '**Recording storage and access (future):** private storage, server-side authorization, short-lived restricted access URLs, downloads and sharing disabled by default; governed by RTC-PRV-05/06', 'OWN-A; RTC-DEC-05; RTC-DEC-06', 'FUT', 'COND', 'RTC-DEC-05/06; SCOPE-PND-18; legal review', ['RTC-AC-11'], 'OPA+A+L', 'ASSOC/LEGAL', 'R', ['RTC-DEC-05', 'RTC-DEC-06'], ['RTC-F12', 'RTC-F26'], 'DR')
req('RTC-FR-17', 'FR', 'Quality indicator for users and technical error events (failed joins, drops) recorded without content; measured against RTC-NFR-11', 'OWN-R', 'R1', 'S', 'RTC-NFR-11; RTC-OPS-08', ['RTC-AC-17'], 'POR', 'OWN', 'R', [], ['RTC-F22'], 'MT; PoC')
req('RTC-FR-18', 'FR', '**Communication mode per booking:** for an RTC booking the beneficiary selects audio or video; audio-only participation always remains available; camera activation optional', 'RTC-DEC-02', 'R1', 'M', 'RTC-FR-01; RTC-FR-02', ['RTC-AC-12'], 'OPA+A', 'ASSOC', 'N', ['RTC-DEC-02'], ['RTC-F20', 'RTC-F21'], 'AT; MT')
req('RTC-FR-19', 'FR', '**Session timer:** remaining time displayed; warnings at 5 minutes and 1 minute before `ends_at`, based on server time', 'RTC-DEC-07', 'R1', 'M', 'RTC-NFR-13', ['RTC-AC-03'], 'OPA+A', 'OWN/ASSOC', 'N', ['RTC-DEC-07'], [], 'MT; AT')
req('RTC-FR-20', 'FR', '**Participant identity and devices:** one active connection per participant identity per room; a new connection from the same identity (other device or tab) is subject to a single policy (proposal: newest replaces oldest, older connection removed server-side); the identity never counts twice toward the participant limit', 'RTC-F19', 'R1', 'M', 'RTC-CMP-02; RTC-CMP-03; OQ-RTC-04', ['RTC-AC-13'], 'POR', 'OWN', 'N', [], ['RTC-F19'], 'AT; PoC')
req('RTC-FR-21', 'FR', '**Pilot enablement:** external meeting links remain the default; an authorized administrator enables RTC mode for selected pilot bookings; RTC may become the default only after successful acceptance and approval', 'RTC-DEC-01', 'R1', 'M', 'CR-004; RTC-BR-04', ['RTC-AC-07'], 'OPA+A', 'OWN/ASSOC', 'N', ['RTC-DEC-01'], [], 'AT; DR')

# ---------------- RTC-NFR ----------------
req('RTC-NFR-01', 'NFR', 'Superseded: browser support now specified by RTC-DEV-01 to RTC-DEV-03', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-DEV-01,RTC-DEV-02,RTC-DEV-03', ['RTC-DEC-10'], [], '—')
req('RTC-NFR-02', 'NFR', 'Superseded: mobile support now specified by RTC-DEV-02, RTC-DEV-08 to RTC-DEV-10', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-DEV-02,RTC-DEV-08,RTC-DEV-09,RTC-DEV-10', ['RTC-DEC-10'], [], '—')
req('RTC-NFR-03', 'NFR', 'Superseded: RTL and accessibility now specified by RTC-DEV-11 and RTC-DEV-12', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-DEV-11,RTC-DEV-12', ['RTC-DEC-10'], ['RTC-F30'], '—')
req('RTC-NFR-04', 'NFR', 'Frontend constraints of ANIS-DEV-DEC-010 (Blade, Tailwind CSS 4, Vite, Vanilla JS, Fetch API; no Livewire, Volt, Flux, Alpine, Vue, React); any provider client SDK needs separate study and owner approval; no Reverb, Pusher or other signaling infrastructure introduced automatically', 'ANIS-DEV-DEC-010; RTC-F04', 'R1', 'M', 'RTC-DEC-11', ['RTC-AC-08'], 'EXS (SDK: POR)', 'OWN', 'R', ['RTC-DEC-11'], ['RTC-F04'], 'DR')
req('RTC-NFR-05', 'NFR', '**Revocation and disconnection time:** measured from local revocation commit to verified provider-side removal; **no SLA value is adopted** (the v0.1 30-second figure is withdrawn); a target is to be proposed from PoC measurements and approved by the owner; breaches alerted', 'RTC-F01; RTC-F08', 'R1', 'M', 'PoC; RTC-OPS-08', ['RTC-AC-04'], 'POR', 'OWN', 'R', [], ['RTC-F08'], 'PoC; LT')
req('RTC-NFR-06', 'NFR', '**Capacity validation:** capacity established by load tests covering concurrent rooms, concurrent participants, multiple devices and tabs, reconnection, TURN relay share and (future) recording; the theoretical booking bound (10) and a 2× scenario are **study scenarios only**, not verified capacity; usage scenarios of 50 to 1,000 beneficiaries studied (RTC-OPS-10)', 'RTC-F03; RTC-F23', 'STUDY', 'M', 'RTC-03; PoC', ['RTC-AC-10'], 'POR', 'OWN', 'R', ['RTC-DEC-16'], ['RTC-F03', 'RTC-F23'], 'LT; PE')
req('RTC-NFR-07', 'NFR', 'Superseded: observability now specified by RTC-OPS-08 and RTC-OPS-09', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-OPS-08,RTC-OPS-09', ['RTC-DEC-16'], [], '—')
req('RTC-NFR-08', 'NFR', '**Continuity:** documented, tested manual fallback to the external link (RTC-FR-13); technical failure never produces an automatic outcome', 'A.5.30; RTC-DEC-08', 'R1', 'M', 'RTC-FR-13; SCOPE-PND-08', ['RTC-AC-19'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-08'], [], 'MT')
req('RTC-NFR-09', 'NFR', '**Booking independence:** the booking engine operates when the RTC provider or the queue is unavailable; revocations queue and are applied later; no access is granted meanwhile (fail-closed)', 'RTC-F01; RTC-F13; Overview 11.6', 'R1', 'M', 'RTC-SEC-05; RTC-SEC-06', ['RTC-AC-05'], 'POR', 'OWN', 'R', [], ['RTC-F13'], 'AT; PoC')
req('RTC-NFR-10', 'NFR', '**Unified RTC engine and provider adapter (study principle):** one engine with audio and video modes; provider-specific integration isolated behind an adapter; business logic stays in ANIS; replacing a provider is expected to require integration work and cost (no cost-free claim)', 'RTC-DEC-11; RTC-F09', 'STUDY', 'S', 'RTC-03', [], 'OAB (principle) / DEF (model)', 'OWN', 'R', ['RTC-DEC-11'], ['RTC-F09'], 'DR; PE')
req('RTC-NFR-11', 'NFR', '**Communication quality targets (proposed, unapproved):** measured with WebRTC statistics in the test matrix: join time ≤ 10 s (p95); round-trip time ≤ 300 ms (p95); packet loss ≤ 3 % (p95); jitter ≤ 30 ms (p95); reconnect after a 10 s drop ≤ 15 s; ≥ 95 % successful joins on supported platforms; final values set after PoC', 'RTC-F22', 'R1', 'M', 'PoC; RTC-DEV-01 to 03', ['RTC-AC-17'], 'POR', 'OWN', 'N', [], ['RTC-F22'], 'PoC; LT; MT')
req('RTC-NFR-12', 'NFR', '**Usage planning assumptions (not limits):** 10 providers, 50 beneficiaries, 3 sessions per beneficiary per month, 30 minutes, 150 sessions, 75 session-hours, 9,000 participant-minutes per month; scenario table in RTC-OPS-10', 'OWN-A; RTC-01 Revision §6', 'STUDY', 'S', 'RTC-03', [], 'OAB (assumption)', 'OWN', 'N', ['RTC-DEC-16'], ['RTC-F23'], 'DR')
req('RTC-NFR-13', 'NFR', '**Authoritative server time** for windows, warnings, termination and event ordering; client clocks never decide access', 'RTC-DEC-07', 'R1', 'M', '—', ['RTC-AC-03'], 'OPA+A', 'OWN', 'N', ['RTC-DEC-07'], [], 'AT')

# ---------------- RTC-BR ----------------
req('RTC-BR-01', 'BR', '**Independent RTC join policy:** booking confirmed and remote with mode RTC; user is the owner by account or the active, assigned, currently eligible provider; local room state active with the current generation; Demo/Live kind matches; preflight only from `starts_at` − 10 min, media only from `starts_at` until `ends_at`; otherwise refused. `Booking::acceptsMeetingLink()` and LNK unchanged', 'RTC-F07; RTC-DEC-07', 'R1', 'M', 'RTC-SEC-13; RTC-SEC-15', ['RTC-AC-02', 'RTC-AC-03'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-07'], ['RTC-F07', 'RTC-F10'], 'AT')
req('RTC-BR-02', 'BR', '**Preflight window:** local device preflight from 10 minutes before `starts_at`; no media transmitted to the other participant before `starts_at`', 'RTC-DEC-07', 'R1', 'M', 'RTC-NFR-13', ['RTC-AC-03'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-07'], ['RTC-F10'], 'AT; MT')
req('RTC-BR-03', 'BR', '**No grace period:** RTC access ends at `ends_at`; no automatic grace and no rejoining after `ends_at`; extension deferred', 'RTC-DEC-07', 'R1', 'M', 'RTC-FR-10', ['RTC-AC-03'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-07'], ['RTC-F10'], 'AT')
req('RTC-BR-04', 'BR', '**One active communication mode within ANIS** per booking (external link or RTC); switching revokes the other mode', 'OWN-A; RTC-DEC-08', 'R1', 'M', 'RTC-FR-13', ['RTC-AC-07'], 'OPA+A', 'OWN', 'U', ['RTC-DEC-01', 'RTC-DEC-08'], [], 'AT')
req('RTC-BR-05', 'BR', 'Beneficiary account (existing ownership mechanism) required for RTC join', 'LNK-4; CNF-DEV-03', 'R1', 'M', 'CNF-DEV-03', ['RTC-AC-02'], 'P-ASSOC (CNF-DEV-03)', 'ASSOC', 'U', [], [], 'AT')
req('RTC-BR-06', 'BR', 'Superseded: no automatic conclusions now specified by RTC-OUT-02, RTC-OUT-03 and RTC-OUT-08', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-OUT-02,RTC-OUT-03,RTC-OUT-08', ['RTC-DEC-15'], [], '—')
req('RTC-BR-07', 'BR', '**Technical failure:** after failed reconnection, manual fallback (RTC-FR-13); if termination is unverified the fallback is not activated and the case is escalated; if both methods fail, reschedule through the approved procedure with the beneficiary\'s consent; never mark the beneficiary absent', 'A.5.30; RTC-DEC-08', 'R1', 'M', 'SCOPE-PND-08; staffing policy', ['RTC-AC-19'], 'OPA+A', 'ASSOC', 'R', ['RTC-DEC-08'], [], 'MT')
req('RTC-BR-08', 'BR', '**Gender matching:** RTC preserves existing rules and creates none. The current MVP documents record the beneficiary\'s gender only (BR-VAL-07) and contain no provider-gender matching rule; the SRS rule (pages 13 and 18) is historical and not MVP scope. Any matching rule is an assignment-level association decision outside RTC', 'RTC-F17; SRS; BR-VAL-07', 'R1', 'S', 'Association question AQ-RTC-05', [], 'P-ASSOC', 'ASSOC', 'R', ['RTC-DEC-02'], ['RTC-F17'], 'DR; AR')
req('RTC-BR-09', 'BR', '**Unauthorized person in session:** an authorized administrator removes the participant through a server action **without joining** the session (admin joining disabled in the first release, RTC-ADM-03); sensitive talk resumes only with consent; incident recorded without content', 'Scope A.5.33; RTC-DEC-13', 'R1', 'M', 'SCOPE-PND-14', ['RTC-AC-20'], 'OPA+A', 'ASSOC', 'R', ['RTC-DEC-13'], [], 'AT; MT')
req('RTC-BR-10', 'BR', '**Provider eligibility on access:** loss of assignment, eligibility, role or account activity revokes access as RTC-FR-11 (M-1 logic reused, not modified)', 'M-1; RTC-F07', 'R1', 'M', 'RTC-FR-11', ['RTC-AC-04'], 'POR', 'OWN', 'N', [], ['RTC-F07'], 'AT')
req('RTC-BR-11', 'BR', '**Copied external URL limitation:** revoking or switching away from an external link in ANIS cannot revoke a URL already copied or forwarded; administrators must rotate or close the meeting at the external provider when needed', 'RTC-F15; LNK-5; A.5.31', 'R1', 'M', 'LNK', ['RTC-AC-07'], 'POR', 'OWN', 'N', ['RTC-DEC-08'], ['RTC-F15'], 'DR')

# ---------------- RTC-SEC ----------------
req('RTC-SEC-01', 'SEC', 'Server-side authorization for every join, preflight and token request; the UI only displays', 'ANIS-DEV-DEC-010 (5)', 'R1', 'M', '—', ['RTC-AC-02'], 'POR', 'OWN', 'U', [], [], 'AT')
req('RTC-SEC-02', 'SEC', '**Provider access tokens (distinct from login OTP):** room- and generation-scoped, opaque participant identity, least privilege (audio-only grants for audio bookings), short expiry, replay protection where supported, issued server-side; secrets never in the browser', 'RTC-F02; RTC-F20; RTC-F32', 'R1', 'M', 'RTC-SEC-14; RTC-SEC-15', ['RTC-AC-02', 'RTC-AC-12'], 'POR', 'OWN', 'R', [], ['RTC-F02', 'RTC-F20', 'RTC-F32'], 'AT; PE')
req('RTC-SEC-03', 'SEC', 'Revalidation of RTC-BR-01 on every reconnect and token renewal', 'RTC-F02', 'R1', 'M', '—', ['RTC-AC-06'], 'POR', 'OWN', 'U', [], ['RTC-F02'], 'AT')
req('RTC-SEC-04', 'SEC', 'Token expiry is not revocation and not proof of disconnection; removal uses the provider server API with verification (RTC-FR-12)', 'RTC-F02', 'R1', 'M', 'RTC-FR-12', ['RTC-AC-04'], 'POR', 'OWN', 'U', [], ['RTC-F02', 'RTC-F11'], 'AT; PoC')
req('RTC-SEC-05', 'SEC', '**Transactional outbox and failure handling:** local state + outbox row in the booking transaction; provider calls only after commit; idempotency keys (booking, room, generation, operation); bounded retries with backoff; dead-letter after exhaustion with alert; periodic reconciliation of provider rooms/participants against local state; queue or worker outage leaves state fail-closed and is alerted; no remote call inside a database transaction', 'RTC-F01; RTC-F13', 'R1', 'M', 'Queue worker and scheduler (EXT-WA-06)', ['RTC-AC-04', 'RTC-AC-05'], 'POR', 'OWN', 'R', [], ['RTC-F01', 'RTC-F13'], 'AT; PoC')
req('RTC-SEC-06', 'SEC', 'Fail-closed: unknown, unreadable or uncertain state refuses access', 'RTC-F01', 'R1', 'M', '—', ['RTC-AC-05'], 'POR', 'OWN', 'U', [], ['RTC-F01', 'RTC-F13'], 'AT')
req('RTC-SEC-07', 'SEC', '**Webhook handling:** signature verification; timestamp window; replay rejection; idempotent processing by event ID; duplicate, delayed and out-of-order events tolerated (ordering by provider sequence/time plus generation); events for a stale generation ignored; unauthorized joins trigger removal', 'RTC-F01; RTC-F25; RTC-F32', 'R1', 'M', 'RTC-SEC-15', ['RTC-AC-14'], 'POR', 'OWN', 'R', ['RTC-DEC-15'], ['RTC-F25', 'RTC-F32'], 'AT')
req('RTC-SEC-08', 'SEC', 'Superseded: transport encryption now specified by RTC-ENC-01 and RTC-ENC-02', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-ENC-01,RTC-ENC-02', ['RTC-DEC-12'], ['RTC-F06'], '—')
req('RTC-SEC-09', 'SEC', 'Superseded: E2EE position now specified by RTC-ENC-03 to RTC-ENC-05 and RTC-ENC-10 to RTC-ENC-12', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-ENC-03,RTC-ENC-04,RTC-ENC-05,RTC-ENC-10,RTC-ENC-11,RTC-ENC-12', ['RTC-DEC-12'], ['RTC-F06'], '—')
req('RTC-SEC-10', 'SEC', 'Superseded: key management now specified by RTC-ENC-06 to RTC-ENC-08', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-ENC-06,RTC-ENC-07,RTC-ENC-08', ['RTC-DEC-12'], ['RTC-F06'], '—')
req('RTC-SEC-11', 'SEC', '**Audit without content or secrets:** room created/closed, access granted/revoked, participant removed (verified/unverified), mode switch and fallback (reason, actor, timestamps), rate-limit refusals; future: consent, refusal, withdrawal, recording start/stop, recording access; identifiers only, no tokens, URLs, keys or media', 'DEC-006; LNK-6; RTC-DEC-04; RTC-DEC-08', 'R1 (+FUT events)', 'M', '—', ['RTC-AC-08'], 'POR', 'OWN', 'R', ['RTC-DEC-04', 'RTC-DEC-05', 'RTC-DEC-08', 'RTC-DEC-13'], [], 'AT')
req('RTC-SEC-12', 'SEC', '**Mandatory rate limiting** of RTC access-token issuance, preflight and join endpoints per user, booking and IP; refusals audited', 'RTC-F24', 'R1', 'M', '—', ['RTC-AC-16'], 'POR', 'OWN', 'R', [], ['RTC-F24'], 'AT')
req('RTC-SEC-13', 'SEC', '**Demo/Live isolation:** separate provider credentials or projects, room namespaces, webhook endpoints/secrets and event processing per kind; a Demo booking can only reach Demo rooms and vice versa (kind check as in `BookingAdmin::linkable()`); no Live credentials in the Demo environment; no cross-kind data', 'RTC-F31; ANIS-SEC-01', 'R1', 'M', 'RTC-SEC-02; RTC-SEC-07', ['RTC-AC-15'], 'POR', 'OWN', 'N', [], ['RTC-F31'], 'AT; DR')
req('RTC-SEC-14', 'SEC', '**Audio-only enforcement server-side:** audio bookings receive tokens/grants that cannot publish video; client UI hiding is not relied on', 'RTC-F20; RTC-DEC-02', 'R1', 'M', 'Provider grant support (RTC-03)', ['RTC-AC-12'], 'OPA+A', 'OWN', 'N', ['RTC-DEC-02'], ['RTC-F20'], 'AT; PE')
req('RTC-SEC-15', 'SEC', '**Room generation and stale protection:** each grant of access carries a generation number; revocation increments it; tokens and reconnects for an older generation are refused; provider events for an older generation are ignored', 'RTC-F32', 'R1', 'M', 'RTC-SEC-05', ['RTC-AC-14'], 'POR', 'OWN', 'N', [], ['RTC-F32'], 'AT')

# ---------------- RTC-PRV ----------------
req('RTC-PRV-01', 'PRV', '**Data minimization:** the provider receives only an opaque participant ID and room ID; pseudonymous identifiers are treated as potentially personal data (linkable by ANIS) and covered by the privacy assessment', 'Scope 3; RTC-F16', 'R1', 'M', 'Legal review', ['RTC-AC-08'], 'POR+L', 'OWN/LEGAL', 'R', [], ['RTC-F16'], 'DR; LR')
req('RTC-PRV-02', 'PRV', '**Data residency deferred:** no country, region, provider or hosting location approved; Saudi-only hosting is one study scenario; the study covers media routing, metadata, subprocessors, backups, recording storage and cross-border processing; a regional server alone does not guarantee residency', 'RTC-DEC-09', 'STUDY', 'M', 'Legal review', [], 'DEF+A+L', 'LEGAL/ASSOC', 'R', ['RTC-DEC-09'], [], 'LR; PE')
req('RTC-PRV-03', 'PRV', 'Superseded: administrative session access now specified by RTC-ADM-01 to RTC-ADM-14', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-ADM-01..RTC-ADM-14', ['RTC-DEC-13'], [], '—')
req('RTC-PRV-04', 'PRV', '**Recording consent (future):** either participant may request; independent, explicit, session-specific consent of both; refusal never prevents participation; status always visible; either may withdraw; withdrawal triggers actual recording termination with verification; administrators cannot override; treatment of segments recorded before withdrawal subject to legal policy', 'RTC-DEC-04; RTC-F18', 'FUT', 'COND', 'RTC-DEC-03; legal review', ['RTC-AC-11'], 'OPA+A+L', 'ASSOC/LEGAL', 'R', ['RTC-DEC-04'], ['RTC-F18'], 'LR; AT (future)')
req('RTC-PRV-05', 'PRV', '**Recording access (future):** authorized provider for own eligible sessions; administrators only with a specific permission and documented reason; elevated admin status (any future "Super Admin") grants nothing automatically; booking staff none; beneficiaries no direct access by default subject to legal rights; downloads/sharing disabled by default; access reassessed on reassignment, account change or permission revocation; access audited', 'RTC-DEC-05; SR-4', 'FUT', 'COND', 'RTC-DEC-03; SCOPE-PND-17; legal review', ['RTC-AC-11'], 'OPA+A+L', 'ASSOC/LEGAL', 'R', ['RTC-DEC-05'], [], 'LR; AT (future)')
req('RTC-PRV-06', 'PRV', '**Recording retention (future):** short uniform period (value not approved; 30 days is a study scenario) counted from recording completion; access blocked on expiry; automated deletion with retry, monitoring and alerts; backup expiry aligned; restoration must not resurrect deleted recordings; no individual extension without approved legal basis; early deletion and cancelled/rescheduled bookings policy-dependent; SCOPE-PND-18 open', 'RTC-DEC-06; RTC-F26', 'FUT', 'COND', 'SCOPE-PND-18; legal review', ['RTC-AC-11'], 'OPA+A+L', 'ASSOC/LEGAL', 'R', ['RTC-DEC-06'], ['RTC-F26'], 'LR; AT (future)')
req('RTC-PRV-07', 'PRV', 'Technical telemetry kept separate from content, minimized and time-limited (retention per SCOPE-PND-18)', 'OWN-R', 'R1', 'S', 'SCOPE-PND-18', ['RTC-AC-18'], 'POR', 'OWN', 'U', ['RTC-DEC-15'], [], 'DR')
req('RTC-PRV-08', 'PRV', 'Privacy notice updated for RTC (and recording if ever approved) before any pilot', 'Overview 13.3', 'R1', 'M', 'Legal review', [], 'P-LEGAL', 'LEGAL/ASSOC', 'U', [], [], 'LR')

# ---------------- Groups adopted by owner decisions (candidate wording: evidence gap) ----------------
dev = [
    'Modern desktop browsers: latest two stable versions on Windows and macOS (exact list after testing)',
    'Mobile and tablet browsers: latest two stable versions on Android, iOS and iPadOS',
    'Native applications and legacy browsers excluded from the first release; a verified compatibility matrix is published after testing',
    'WebRTC capability detection before preflight, with a clear unsupported-browser message',
    'Microphone/camera permission handling with understandable Arabic errors (denied, missing, in use)',
    'Audio-only participation never requests camera permission',
    'Unsupported in-app browsers detected, with guidance to open the system browser',
    'Network switching (Wi-Fi/cellular) handled and tested',
    'Screen locking and backgrounding on mobile handled and tested',
    'Reconnection behaviour tested per supported platform',
    'Arabic RTL layout for all RTC screens',
    'Accessibility target WCAG 2.2 AA for all RTC screens and controls',
]
dev_ac = ['RTC-AC-01', 'RTC-AC-01', 'RTC-AC-01', 'RTC-AC-12', 'RTC-AC-12', 'RTC-AC-12', 'RTC-AC-01', 'RTC-AC-06', 'RTC-AC-06', 'RTC-AC-06', 'RTC-AC-09', 'RTC-AC-09']
dev_f = [[], [], [], [], [], ['RTC-F21'], [], [], [], ['RTC-F11'], ['RTC-F30'], ['RTC-F30']]
for n, (d, a, f) in enumerate(zip(dev, dev_ac, dev_f), 1):
    req(f'RTC-DEV-{n:02d}', 'DEV', d, 'RTC-DEC-10 (candidate wording, EG-01)', 'R1', 'M', 'Test matrix', [a], 'OAB', 'OWN', 'N', ['RTC-DEC-10'], f, 'MT', cw=True)

enc = [
    'HTTPS for all RTC pages and APIs',
    'Encrypted media transport (WebRTC DTLS-SRTP); TURN over TLS available',
    'Documentation and UI distinguish transport encryption, encryption at rest and E2EE; no unsupported "end-to-end" claims',
    'E2EE evaluation prioritized for non-recorded sessions (final selection pending RTC-03 and legal review)',
    'No silent encryption downgrade: any loss of an active E2EE state is visible and policy-controlled',
    'Key management and rotation studied; RTC and recording keys separate from `APP_KEY`',
    'Future stored recordings encrypted at rest',
    'No encryption keys, credentials or tokens in logs, errors, audit or analytics',
    'Actual provider encryption capabilities verified (RTC-03)',
    'Browser compatibility and performance of E2EE evaluated',
    'Compatibility of E2EE with future recording evaluated',
    'E2EE does not necessarily conceal metadata; metadata exposure documented',
]
ENC_VERIFY = {3: 'DR', 5: 'DR (AT if E2EE is adopted after RTC-03)', 12: 'DR'}
enc_rel = ['R1', 'R1', 'R1', 'STUDY', 'R1', 'STUDY', 'FUT', 'R1', 'STUDY', 'STUDY', 'STUDY', 'R1']
enc_ac = [['RTC-AC-08'], ['RTC-AC-08'], [], [], [], [], ['RTC-AC-11'], ['RTC-AC-08'], [], [], [], []]
for n, (d, rl, a) in enumerate(zip(enc, enc_rel, enc_ac), 1):
    req(f'RTC-ENC-{n:02d}', 'ENC', d, 'RTC-DEC-12 (candidate wording, EG-02)', rl, 'M' if rl == 'R1' else ('COND' if rl == 'FUT' else 'S'), 'RTC-03; legal review' if rl == 'STUDY' else '—', a, 'OAB (baseline) / DEF (E2EE)', 'OWN/LEGAL', 'N', ['RTC-DEC-12'], ['RTC-F06'], 'PE; DR' if rl == 'STUDY' else ENC_VERIFY.get(n, 'AT; DR'), cw=True)

adm = [
    ('Administrative session access denied by default', 'R1'),
    ('No silent monitoring under any role', 'R1'),
    ('Administrative joining disabled in the first release', 'R1'),
    ('Future exceptional support access requires a dedicated permission', 'FUT'),
    ('Future support access requires a documented reason', 'FUT'),
    ('Future support access requires independent consent from both participants', 'FUT'),
    ('Support personnel appear with a visible identity', 'FUT'),
    ('Support authorization is temporary and session-scoped', 'FUT'),
    ('Support personnel cannot initiate recording', 'FUT'),
    ('Withdrawal of either consent terminates support access (verified disconnection)', 'FUT'),
    ('Access and consent events audited without session content', 'R1'),
    ('Elevated admin status (any future "Super Admin"; no such role exists today, CNF-DEV-05) grants no session access automatically', 'R1'),
    ('Technical diagnostics available without access to media content', 'R1'),
    ('Support access is enabled only after an association-approved policy', 'GOV'),
]
for n, (d, rl) in enumerate(adm, 1):
    req(f'RTC-ADM-{n:02d}', 'ADM', d, 'RTC-DEC-13 (candidate wording, EG-03)', rl, 'M' if rl == 'R1' else 'COND', 'Association policy' if rl != 'R1' else '—', ['RTC-AC-20'] if rl == 'R1' else [], 'OPA+A', 'ASSOC', 'N', ['RTC-DEC-13'], ['RTC-F14'] if n in (3, 4, 6) else [], 'AT' if rl == 'R1' else 'DR', cw=True)

cmp_ = [
    ('First release: exactly two authorized participants (beneficiary owner and assigned provider) per session; no support participant exists in the first release (RTC-ADM-03), so the limit has no exception', 'R1'),
    ('Participant limit enforced server-side by the join policy and token issuance', 'R1'),
    ('Participant limit enforced provider-side (room maximum participants / grants) where supported', 'R1'),
    ('No companion delegation implemented now', 'R1'),
    ('Architecture remains extensible for companions, caregivers, interpreters and authorized legal representatives', 'FUT'),
    ('Future additional participants require independent identities', 'FUT'),
    ('Future additional participants require session-specific authorization', 'FUT'),
    ('Future additional participants require approved consent procedures', 'FUT'),
    ('Additional participants receive no automatic recording-access permissions', 'FUT'),
    ('Remote participants are distinguished from persons physically present beside a beneficiary (not technically controllable; handled by notice and policy)', 'FUT'),
    ('Recording consent and E2EE key management reassessed before supporting additional participants; future support access (RTC-ADM-04 to 10) counts as an additional, visible, consented identity', 'FUT'),
    ('Association approval of the delegation policy (SCOPE-PND-12/16) required before any additional participant', 'GOV'),
]
for n, (d, rl) in enumerate(cmp_, 1):
    req(f'RTC-CMP-{n:02d}', 'CMP', d, 'RTC-DEC-14 (candidate wording, EG-04)', rl, 'M' if rl == 'R1' else 'COND', 'SCOPE-PND-12/16' if rl != 'R1' else '—', ['RTC-AC-02', 'RTC-AC-13'] if rl == 'R1' else [], 'OPA+A', 'ASSOC', 'N', ['RTC-DEC-14'], ['RTC-F14'] if n in (1, 11) else (['RTC-F19'] if n == 2 else []), 'AT' if rl == 'R1' else 'DR', cw=True)

out = [
    'Connection state, booking state and session outcome kept separate',
    'Connection information is advisory only',
    'No automatic marking of sessions as completed, failed or absent from RTC events',
    'Join, leave, interruption and reconnection events captured',
    'Accurate calculation of shared connection duration studied',
    'Telemetry classified as verified, incomplete or unknown',
    'Duplicate, delayed and out-of-order provider events handled (with RTC-SEC-07)',
    'Missing telemetry never implies attendance, absence or completion',
    'Authorized connection summaries displayed to the assigned provider',
    'Administrator connection summary (presence and timing only, no media) behind existing booking permissions',
    'Existing session-outcome rules (SR-1 to SR-9) preserved unchanged',
    'Connection events carry server receipt time and provider event time to support ordering and duration calculation',
]
out_rel = ['R1', 'R1', 'R1', 'R1', 'STUDY', 'R1', 'R1', 'R1', 'R1', 'R1', 'R1', 'R1']
for n, (d, rl) in enumerate(zip(out, out_rel), 1):
    req(f'RTC-OUT-{n:02d}', 'OUT', d, 'RTC-DEC-15 (candidate wording, EG-05)' + ('; v0.1 RTC-FR-14' if n == 10 else ''), rl, 'M' if rl == 'R1' else 'S', 'RTC-SEC-07' if n in (7, 12) else '—', ['RTC-AC-18'], 'OAB (association confirmation pending)' if n != 10 else 'POR', 'OWN/ASSOC', 'N', ['RTC-DEC-15'], ['RTC-F25'] if n == 7 else [], 'AT', cw=True)

ops = [
    ('No financial commitment, purchase or subscription before the existing MVP is launched', 'GOV'),
    ('Managed, Self-Hosted and Hybrid models compared in RTC-03', 'STUDY'),
    ('Total cost of ownership calculated over 12 and 36 months', 'STUDY'),
    ('Cost model includes infrastructure, bandwidth, TURN, maintenance, staffing, monitoring, security, incident response and recovery', 'STUDY'),
    ('Usage limits studied', 'STUDY'),
    ('Budget alerts studied', 'STUDY'),
    ('Operational ownership identified before pilot launch', 'GOV'),
    ('Monitoring in place from the pilot stage (rooms, connections, errors, outbox backlog, reconciliation, webhook failures)', 'R1'),
    ('Incident response and runbooks (including manual fallback) in place from the pilot stage', 'R1'),
    ('Usage scenarios studied: 50/100/250/500/1,000 beneficiaries = 9,000/18,000/45,000/90,000/180,000 participant-minutes per month', 'STUDY'),
    ('The RTC track does not block the existing MVP launch', 'GOV'),
    ('Association budget approval required before any spending', 'GOV'),
]
for n, (d, rl) in enumerate(ops, 1):
    req(f'RTC-OPS-{n:02d}', 'OPS', d, 'RTC-DEC-16 (candidate wording, EG-06)', rl, 'M', 'Association budget' if n == 12 else ('RTC-03' if rl == 'STUDY' else '—'), ['RTC-AC-10'] if n == 10 else ([] if rl != 'R1' else ['RTC-AC-19']), 'OAB (association budget pending)', 'OWN/ASSOC', 'N', ['RTC-DEC-16'], ['RTC-F23'] if n == 10 else [], 'DR' if rl != 'R1' else 'MT', cw=True)

# ---------------- RTC-AC ----------------
AC = [
    ('RTC-AC-01', 'Audio session (and, in the video phase, video session) of 30 minutes completed by owner and provider on every platform of the verified matrix', 'R1', 'U'),
    ('RTC-AC-02', 'A third ANIS user (other beneficiary, unassigned provider, guest, administrator) cannot join or obtain a token, by UI or direct request', 'R1', 'R'),
    ('RTC-AC-03', 'Preflight allowed from `starts_at` − 10 min with no media to the other side; media from `starts_at`; 5- and 1-minute warnings shown; communication terminated at `ends_at`; rejoin after `ends_at` refused; all by server time', 'R1', 'R'),
    ('RTC-AC-04', 'Cancellation, rescheduling, reassignment, closure and eligibility loss during a live call lead to verified provider-side removal; time to removal measured (no fixed SLA); booking rollback leaves access unchanged', 'R1', 'R'),
    ('RTC-AC-05', 'With the provider API or the queue unavailable, booking operations commit, revocations queue and later apply; no access is granted meanwhile; outage alerted', 'R1', 'R'),
    ('RTC-AC-06', 'Network drop recovers automatically before `ends_at`; revoked user or stale generation cannot reconnect; mobile network switch and screen lock tested', 'R1', 'R'),
    ('RTC-AC-07', 'Pilot enablement and mode switching leave exactly one active entry point; LNK acceptance (UAT-01 to UAT-10) unaffected; copied-URL limitation shown to administrators', 'R1', 'R'),
    ('RTC-AC-08', 'Audit, logs and errors contain identifiers only (no tokens, URLs, keys, media or content); HTTPS and encrypted transport verified', 'R1', 'R'),
    ('RTC-AC-09', 'RTL layout and WCAG 2.2 AA checks pass on all RTC screens', 'R1', 'R'),
    ('RTC-AC-10', 'Load tests across the usage scenarios, including TURN-relayed clients, multiple devices and reconnection; results reported against RTC-NFR-11; 2× bound is a scenario, not a pass criterion for capacity claims', 'STUDY', 'R'),
    ('RTC-AC-11', '(Future, conditional) Recording only with both consents, visible status, verified termination on withdrawal, audited access, retention deletion incl. backups', 'FUT', 'R'),
    ('RTC-AC-12', 'Audio-only booking: camera permission never requested; server refuses video publishing; beneficiary mode selection respected', 'R1', 'N'),
    ('RTC-AC-13', 'Second device or tab for the same identity follows the single policy; identity never counted twice; third identity refused', 'R1', 'N'),
    ('RTC-AC-14', 'Duplicate, replayed, delayed, out-of-order and stale-generation webhooks are ignored or reconciled correctly; forged signatures rejected', 'R1', 'N'),
    ('RTC-AC-15', 'Demo booking cannot reach Live rooms or credentials and vice versa; events routed by kind', 'R1', 'N'),
    ('RTC-AC-16', 'Token, preflight and join rate limits enforced and audited', 'R1', 'N'),
    ('RTC-AC-17', 'Quality statistics collected in the test matrix and compared with the proposed RTC-NFR-11 targets', 'R1', 'N'),
    ('RTC-AC-18', 'Connection summaries are advisory; no automatic outcome; missing telemetry not interpreted; duplicates/out-of-order handled; SR rules unchanged', 'R1', 'N'),
    ('RTC-AC-19', 'Manual fallback: activation only after verified termination; unverified termination keeps fallback blocked and escalates; no automatic switch back; transition audited', 'R1', 'N'),
    ('RTC-AC-20', 'Administrator cannot join or silently observe a session; removal of an unauthorized participant works without joining; diagnostics expose no media', 'R1', 'N'),
]

DECISIONS = [f'RTC-DEC-{n:02d}' for n in range(1, 17)]
FINDINGS = [f'RTC-F{n:02d}' for n in range(1, 33)]
