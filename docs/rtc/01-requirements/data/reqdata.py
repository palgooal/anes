"""Structured RTC-01 requirement data (revision 0.2.2): single source for ANIS-RTC-001, ANIS-RTC-004 traceability,
the findings register (06) and the ANIS-RTC Owner Requirements Baseline (v1.1; v1.0 was generated from revision 0.2.1)."""

# change: U = unchanged, R = revised, N = new, S:<ids> = superseded by (all relative to revision 0.1)
# c21: change in revision 0.2.1 relative to 0.2.0: '—' unchanged, R revised wording, C reclassified (release or priority),
#      RC revised and reclassified, N new in 0.2.1
# c22: change in revision 0.2.2 relative to 0.2.1: '—' unchanged, R revised wording, N new in 0.2.2
# rel: R1A first release (audio phase), R1V first release (video phase), R1 first release (both),
#      FUT future capability (not first release), STUDY study/RTC-03 activity, GOV governance,
#      COND conditional on a pending decision (priority applies within the condition)
# status (decision approval status): OPA owner provisional (association pending), OAB owner-approved study baseline,
#         POR proposed pending owner review, DEF deferred, EXS existing approved decision; +A association, +L legal
# wst (requirement wording approval status): ADOPTED, OWNER_RULE or DRAFT below
# verify: DR document review, MT manual test matrix, AT automated test (at implementation), PoC, LT load test,
#         PE provider evaluation (RTC-03), LR legal review, AR association review, SR pre-launch security review

ADOPTION_DATE = '2026-12-06'
# Owner acceptance of RTC-01 v0.2.1 as the study baseline («ANIS — RTC-01 Closure and Parallel RTC-02 / RTC-03 Study»)
STUDY_BASELINE_STATUS = 'Owner Accepted — Study Baseline'
ACCEPTANCE_DATE = '2026-12-06'
ADOPTED = f'Owner-adopted wording — v0.2.1 ({ADOPTION_DATE})'
DRAFT = 'Draft wording — pending owner acceptance'
# Revision 0.2.2: synchronization with RTC-DEC-07 revision 2 («ANIS RTC PoC — Session Extension», 2026-12-06), directed by
# «ANIS RTC-04 PoC — Security Remediation and Final Verification» §10. No new business policy is introduced.
REVISION_DATE = '2026-12-07'
EXTENSION_DECISION_DATE = '2026-12-06'
OWNER_RULE = f'Owner-approved rule — RTC-DEC-07 revision of {EXTENSION_DECISION_DATE}'

R = []


def req(i, g, d, src, rel, prio, deps, acs, st, own, ch, decs, finds, ver, cw=False, wst=DRAFT, c21='—', c22='—'):
    R.append(dict(id=i, group=g, desc=d, src=src, rel=rel, prio=prio, deps=deps, acs=acs, status=st,
                  owner=own, change=ch, decs=decs, finds=finds, verify=ver, cw=cw, wst=wst, c21=c21, c22=c22))


# ---------------- RTC-FR ----------------
req('RTC-FR-01', 'FR', 'One-to-one **audio** session between the booking owner and the assigned provider; first capability in the audio-first sequence', 'OWN-A; RTC-DEC-02', 'R1A', 'M', 'CR-004; DEV-PND-04', ['RTC-AC-01'], 'OPA+A', 'ASSOC', 'R', ['RTC-DEC-02'], ['RTC-F09'], 'MT; PoC')
req('RTC-FR-02', 'FR', 'One-to-one **video** session (audio always included), delivered after the audio phase on the same unified RTC engine; camera optional', 'OWN-A; RTC-DEC-02', 'R1V', 'M', 'RTC-FR-01; DEV-PND-04', ['RTC-AC-01'], 'OPA+A', 'ASSOC', 'R', ['RTC-DEC-02'], ['RTC-F09'], 'MT; PoC')
req('RTC-FR-03', 'FR', 'Superseded: participant limit now specified by RTC-CMP-01 to RTC-CMP-03', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-CMP-01,RTC-CMP-02,RTC-CMP-03', ['RTC-DEC-14'], ['RTC-F14'], '—')
req('RTC-FR-04', 'FR', 'Microphone and (in video mode) camera selection before and during the session; choice remembered on the device only', 'OWN-R', 'R1', 'M', 'RTC-DEV-05', ['RTC-AC-01', 'RTC-AC-12'], 'POR', 'OWN', 'U', [], [], 'MT')
req('RTC-FR-05', 'FR', '**Local device preflight** (permissions, microphone level, camera preview in video mode, connectivity test) available from 10 minutes before `starts_at`; preflight transmits **no media** to the other participant', 'OWN-R; RTC-DEC-07', 'R1', 'M', 'RTC-BR-02; RTC-NFR-13', ['RTC-AC-03'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-07'], ['RTC-F10'], 'MT; AT')
req('RTC-FR-06', 'FR', 'Mute/unmute and camera on/off with visible state for both sides; in an audio-only booking the camera control is absent and video publishing is refused server-side (RTC-SEC-14)', 'OWN-R; RTC-DEC-02', 'R1', 'M', 'RTC-SEC-14; RTC-DEV-06', ['RTC-AC-12'], 'OPA+A', 'OWN', 'R', ['RTC-DEC-02'], ['RTC-F20', 'RTC-F21'], 'MT; AT')
req('RTC-FR-07', 'FR', '**Room lifecycle:** one room per booking per access generation; created for an RTC-mode booking, closed at `ends_at`, on closure, on revocation or on mode switch; a new generation is created when access is re-granted (RTC-SEC-15); never shared between bookings or between Demo and Live (RTC-SEC-13)', 'OWN-R; RTC-F01; RTC-F32', 'R1', 'M', 'RTC-SEC-05; RTC-SEC-13; RTC-SEC-15', ['RTC-AC-04', 'RTC-AC-14', 'RTC-AC-15'], 'POR', 'OWN', 'R', [], ['RTC-F01', 'RTC-F31', 'RTC-F32'], 'AT; PoC')
req('RTC-FR-08', 'FR', 'Join entry points in the provider dashboard, the beneficiary dashboard and «حجوزاتي», shown only when RTC-BR-01 allows (preflight from `starts_at` − 10 min); absent from the HTML source otherwise', 'OWN-R; LNK-4 (UI pattern only)', 'R1', 'M', 'RTC-BR-01', ['RTC-AC-02', 'RTC-AC-03'], 'POR', 'OWN', 'R', ['RTC-DEC-07'], [], 'AT; MT')
req('RTC-FR-09', 'FR', '**Reconnection:** automatic reconnect after network loss **only until the effective session end** (RTC-EXT-12), each attempt revalidated server-side (RTC-SEC-03); provider reconnection capability to be verified in RTC-03', 'OWN-R; RTC-F02; RTC-F11', 'R1', 'M', 'RTC-SEC-03; RTC-EXT-12; provider evaluation', ['RTC-AC-06'], 'POR', 'OWN', 'R', ['RTC-DEC-07'], ['RTC-F10', 'RTC-F11'], 'PE; PoC; MT', c22='R')
req('RTC-FR-10', 'FR', '**Ending:** either participant may leave; RTC communication terminates at the **effective session end** (authoritative server time): the scheduled `ends_at`, or the later end set by one controlled extension (RTC-EXT-01 to 14); **no automatic grace period and no rejoining after the effective end**', 'OWN-R; RTC-DEC-07', 'R1', 'M', 'RTC-NFR-13; RTC-FR-12; RTC-EXT-12', ['RTC-AC-03', 'RTC-AC-21'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-07'], ['RTC-F10'], 'AT; PoC', c22='R')
req('RTC-FR-11', 'FR', '**Revocation on lifecycle events:** cancellation, rescheduling, reassignment to another provider, administrative closure, loss of eligibility or role, and mode switch revoke access in local state inside the booking transaction; provider-side removal follows after commit (RTC-SEC-05)', 'OWN-R; RTC-F01; RTC-F07', 'R1', 'M', 'RTC-SEC-05; RTC-SEC-06', ['RTC-AC-04'], 'POR', 'OWN', 'U', ['RTC-DEC-07', 'RTC-DEC-08'], ['RTC-F01'], 'AT; PoC')
req('RTC-FR-12', 'FR', '**Actual disconnection:** revoked participants are removed through the provider server API and the removal is **verified** (provider state or event); token expiry is not evidence of disconnection; an unverified removal raises an alert and is retried (RTC-SEC-05)', 'OWN-R; RTC-F02; RTC-F08; RTC-F11', 'R1', 'M', 'RTC-NFR-05; provider evaluation', ['RTC-AC-04', 'RTC-AC-19'], 'POR', 'OWN', 'R', ['RTC-DEC-07', 'RTC-DEC-08'], ['RTC-F08', 'RTC-F11'], 'PE; PoC; AT')
req('RTC-FR-13', 'FR', '**External fallback (manual):** after unsuccessful reconnection an authorized administrator may switch the booking to the external-link mode; RTC access is revoked, disconnection requested and verified **before** the link is activated; if termination cannot be verified the fallback stays blocked and the case is escalated (safe handling, RTC-BR-07); no automatic switch back to RTC; booking identity, provider and time preserved; reason, actor, timestamps and transition audited; no secret URL sent through WhatsApp; previously copied external URLs cannot necessarily be revoked locally (RTC-BR-11)', 'OWN-A; RTC-DEC-08; LNK-1 to 8', 'R1', 'M', 'RTC-BR-04; RTC-BR-07; RTC-BR-11; LNK', ['RTC-AC-07', 'RTC-AC-19'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-08'], ['RTC-F15'], 'AT; MT')
req('RTC-FR-14', 'FR', 'Superseded: connection status views now specified by RTC-OUT-09 and RTC-OUT-10', 'RTC-01 v0.1', '—', '—', '—', [], '—', '—', 'S:RTC-OUT-09,RTC-OUT-10', ['RTC-DEC-15'], [], '—')
req('RTC-FR-15', 'FR', '**Recording (future, disabled by default):** not part of the first RTC release; the architecture must allow an optional Recording Module later, governed by RTC-PRV-04 to 06', 'OWN-A; RTC-DEC-03', 'FUT', 'COND', 'RTC-DEC-03/04; legal review', ['RTC-AC-11'], 'OPA+A+L', 'ASSOC/LEGAL', 'R', ['RTC-DEC-03', 'RTC-DEC-04'], ['RTC-F12'], 'DR (extensibility only)')
req('RTC-FR-16', 'FR', '**Recording storage and access (future):** private storage, server-side authorization, short-lived restricted access URLs, downloads and sharing disabled by default; governed by RTC-PRV-05/06', 'OWN-A; RTC-DEC-05; RTC-DEC-06', 'FUT', 'COND', 'RTC-DEC-05/06; SCOPE-PND-18; legal review', ['RTC-AC-11'], 'OPA+A+L', 'ASSOC/LEGAL', 'R', ['RTC-DEC-05', 'RTC-DEC-06'], ['RTC-F12', 'RTC-F26'], 'DR')
req('RTC-FR-17', 'FR', 'Quality indicator for users and technical error events (failed joins, drops) recorded without content; measured against RTC-NFR-11', 'OWN-R', 'R1', 'S', 'RTC-NFR-11; RTC-OPS-08', ['RTC-AC-17'], 'POR', 'OWN', 'R', [], ['RTC-F22'], 'MT; PoC')
req('RTC-FR-18', 'FR', '**Communication mode per booking:** for an RTC booking the beneficiary selects audio or video; audio-only participation always remains available; camera activation optional', 'RTC-DEC-02', 'R1', 'M', 'RTC-FR-01; RTC-FR-02', ['RTC-AC-12'], 'OPA+A', 'ASSOC', 'N', ['RTC-DEC-02'], ['RTC-F20', 'RTC-F21'], 'AT; MT')
req('RTC-FR-19', 'FR', '**Session timer:** remaining time displayed; warnings at 5 minutes and 1 minute before the **effective session end**, based on server time; after an extension the countdown and the warnings follow the updated end', 'RTC-DEC-07', 'R1', 'M', 'RTC-NFR-13; RTC-EXT-12', ['RTC-AC-03', 'RTC-AC-21'], 'OPA+A', 'OWN/ASSOC', 'N', ['RTC-DEC-07'], [], 'MT; AT', c22='R')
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
req('RTC-NFR-13', 'NFR', '**Authoritative server time** for windows, warnings, the extension window, the effective session end, termination and event ordering; client clocks never decide access', 'RTC-DEC-07', 'R1', 'M', '—', ['RTC-AC-03', 'RTC-AC-21'], 'OPA+A', 'OWN', 'N', ['RTC-DEC-07'], [], 'AT', c22='R')

# ---------------- RTC-BR ----------------
req('RTC-BR-01', 'BR', '**Independent RTC join policy:** booking confirmed and remote with mode RTC; user is the owner by account or the active, assigned, currently eligible provider; local room state active with the current generation; Demo/Live kind matches; preflight only from `starts_at` − 10 min, media only from `starts_at` until the effective session end (RTC-EXT-12); otherwise refused. `Booking::acceptsMeetingLink()` and LNK unchanged', 'RTC-F07; RTC-DEC-07', 'R1', 'M', 'RTC-SEC-13; RTC-SEC-15; RTC-EXT-12', ['RTC-AC-02', 'RTC-AC-03'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-07'], ['RTC-F07', 'RTC-F10'], 'AT', c22='R')
req('RTC-BR-02', 'BR', '**Preflight window:** local device preflight from 10 minutes before `starts_at`; no media transmitted to the other participant before `starts_at`', 'RTC-DEC-07', 'R1', 'M', 'RTC-NFR-13', ['RTC-AC-03'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-07'], ['RTC-F10'], 'AT; MT')
req('RTC-BR-03', 'BR', '**No grace period:** RTC access ends at the effective session end; no automatic grace and no rejoining after it; the only way the end moves is one controlled extension by the assigned provider (RTC-EXT-01 to 14)', 'RTC-DEC-07', 'R1', 'M', 'RTC-FR-10; RTC-EXT-08', ['RTC-AC-03', 'RTC-AC-21'], 'OPA+A', 'OWN/ASSOC', 'R', ['RTC-DEC-07'], ['RTC-F10'], 'AT', c22='R')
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
req('RTC-PRV-05', 'PRV', '**Recording access (future):** authorized provider for own eligible sessions; administrators only with a specific permission and documented reason; no administrative role or elevated privilege grants access automatically; booking staff none; beneficiaries no direct access by default subject to legal rights; downloads/sharing disabled by default; access reassessed on reassignment, account change or permission revocation; access audited', 'RTC-DEC-05; SR-4', 'FUT', 'COND', 'RTC-DEC-03; SCOPE-PND-17; legal review', ['RTC-AC-11'], 'OPA+A+L', 'ASSOC/LEGAL', 'R', ['RTC-DEC-05'], [], 'LR; AT (future)', c21='R')
req('RTC-PRV-06', 'PRV', '**Recording retention (future):** short uniform period (value not approved; 30 days is a study scenario) counted from recording completion; access blocked on expiry; automated deletion with retry, monitoring and alerts; backup expiry aligned; restoration must not resurrect deleted recordings; no individual extension without approved legal basis; early deletion and cancelled/rescheduled bookings policy-dependent; SCOPE-PND-18 open', 'RTC-DEC-06; RTC-F26', 'FUT', 'COND', 'SCOPE-PND-18; legal review', ['RTC-AC-11'], 'OPA+A+L', 'ASSOC/LEGAL', 'R', ['RTC-DEC-06'], ['RTC-F26'], 'LR; AT (future)')
req('RTC-PRV-07', 'PRV', 'Technical telemetry kept separate from content, minimized and time-limited (retention per SCOPE-PND-18)', 'OWN-R', 'R1', 'S', 'SCOPE-PND-18', ['RTC-AC-18'], 'POR', 'OWN', 'U', ['RTC-DEC-15'], [], 'DR')
req('RTC-PRV-08', 'PRV', 'Privacy notice updated for RTC (and recording if ever approved) before any pilot', 'Overview 13.3', 'R1', 'M', 'Legal review', [], 'P-LEGAL', 'LEGAL/ASSOC', 'U', [], [], 'LR')

# ---------------- Groups adopted by owner decisions ----------------
# The owner adopted the groups RTC-DEV, ENC, ADM, CMP, OUT and OPS by ID range (RTC-DEC-10, 12 to 16). Their earlier
# discussed wording was never available (evidence gaps EG-01 to EG-06). On ADOPTION_DATE the owner adopted the 0.2.0
# candidate wording, as corrected below, as NEW v0.2.1 wording («ANIS — RTC-01 v0.2.1 Final Documentation Revision»,
# Decision A). This is not historical wording and is not backdated. New IDs (CMP-13, CMP-14, OPS-13, OPS-14) were
# introduced by the same instruction. Wording adoption does not change any decision status or external approval.
# Row: (description, release, priority, dependencies, acceptance, findings, verification, c21[, status override[, source suffix]])


def group(code, dec, eg, status, owner, rows):
    for n, row in enumerate(rows, 1):
        d, rl, pr, dp, ac, fd, vf, c = row[:8]
        st = row[8] if len(row) > 8 and row[8] else status
        sfx = row[9] if len(row) > 9 else ''
        new = c == 'N'
        src = f'{dec}; owner adoption v0.2.1' + ('' if new else f' (was candidate wording, {eg})') + sfx
        req(f'RTC-{code}-{n:02d}', code, d, src, rl, pr, dp, ac, st, owner, 'N', [dec], fd, vf, cw=not new, wst=ADOPTED, c21=c)


AC01, AC02, AC06, AC08, AC09, AC10, AC11 = (['RTC-AC-01'], ['RTC-AC-02'], ['RTC-AC-06'], ['RTC-AC-08'], ['RTC-AC-09'],
                                            ['RTC-AC-10'], ['RTC-AC-11'])
AC12, AC13, AC18, AC19, AC20 = ['RTC-AC-12'], ['RTC-AC-13'], ['RTC-AC-18'], ['RTC-AC-19'], ['RTC-AC-20']

group('DEV', 'RTC-DEC-10', 'EG-01', 'OAB', 'OWN', [
    ('Desktop **target** browser matrix: Windows — Chrome, Edge, Firefox; macOS — Safari, Chrome, Firefox; latest two stable versions available at verification time. A target compatibility matrix, not a claim of verified support', 'R1', 'M', 'Test matrix', AC01, [], 'MT', 'R'),
    ('Mobile and tablet **target** browser matrix: Android — Chrome; iOS and iPadOS — Safari; latest two stable versions available at verification time. A target compatibility matrix, not a claim of verified support', 'R1', 'M', 'Test matrix', AC01, [], 'MT', 'R'),
    ('Native applications and legacy browsers excluded from the first release; the actual supported-browser matrix is published after testing (RTC-DEV-01 and 02 are targets only)', 'R1', 'M', 'Test matrix', AC01, [], 'MT', 'R'),
    ('WebRTC capability detection before preflight, with a clear unsupported-browser message', 'R1', 'M', 'Test matrix', AC12, [], 'MT', '—'),
    ('Microphone/camera permission handling with understandable Arabic errors (denied, missing, in use)', 'R1', 'M', 'Test matrix', AC12, [], 'MT', '—'),
    ('Audio-only participation never requests camera permission', 'R1', 'M', 'Test matrix', AC12, ['RTC-F21'], 'MT', '—'),
    ('Unsupported in-app browsers detected, with guidance to open the system browser', 'R1', 'M', 'Test matrix', AC01, [], 'MT', '—'),
    ('Wi-Fi/cellular network switching and temporary network loss: behaviour defined and verified per supported platform, with understandable Arabic connection-state and recovery messages; uninterrupted communication is not promised where browser or operating-system restrictions prevent it', 'R1', 'M', 'Test matrix', AC06, [], 'MT', 'R'),
    ('Mobile screen locking, backgrounding and foregrounding: behaviour defined and verified per supported platform within browser and operating-system restrictions, with understandable Arabic connection-state and recovery messages; uninterrupted communication is not promised where those restrictions prevent it', 'R1', 'M', 'Test matrix', AC06, [], 'MT', 'R'),
    ('Reconnection behaviour defined and verified per supported platform, including browser and operating-system restrictions, with understandable Arabic connection-state and recovery messages (reconnection rules: RTC-FR-09)', 'R1', 'M', 'Test matrix', AC06, ['RTC-F11'], 'MT', 'R'),
    ('Arabic RTL layout for all RTC screens', 'R1', 'M', 'Test matrix', AC09, ['RTC-F30'], 'MT', '—'),
    ('Accessibility target WCAG 2.2 AA for all RTC screens and controls', 'R1', 'M', 'Test matrix', AC09, ['RTC-F30'], 'MT', '—'),
])

STUDY_DEP = 'RTC-03; legal review'
group('ENC', 'RTC-DEC-12', 'EG-02', 'OAB (baseline) / DEF (E2EE)', 'OWN/LEGAL', [
    ('HTTPS for all RTC pages and APIs', 'R1', 'M', '—', AC08, ['RTC-F06'], 'AT; DR', '—'),
    ('Encrypted audio and video transport is mandatory (WebRTC DTLS-SRTP; TURN over TLS where TURN is used); the actual provider capabilities, including transport encryption and TURN security, are verified; DTLS-SRTP or HTTPS is never presented as E2EE', 'R1', 'M', 'RTC-03 provider evaluation', AC08, ['RTC-F06'], 'AT; PE', 'R'),
    ('Documentation and UI distinguish transport encryption, encryption at rest and E2EE; users are never shown unsupported or misleading encryption claims (including "end-to-end")', 'R1', 'M', '—', AC08, ['RTC-F06'], 'DR (documentation); MT (UI text review)', 'R'),
    ('E2EE evaluation prioritized for both audio and video in non-recorded sessions; final adoption pending RTC-03 and applicable legal review', 'STUDY', 'S', STUDY_DEP, [], ['RTC-F06'], 'PE; DR; LR', 'R'),
    ('**Conditional on E2EE adoption** (mandatory within that condition): no silent downgrade; any loss of the E2EE state is visible to participants; behaviour follows an approved security policy; runtime verification required. The mandatory transport-encryption baseline (RTC-ENC-01, 02) is never weakened', 'COND', 'M', 'E2EE adoption (RTC-DEC-12; RTC-03; legal review)', AC08, ['RTC-F06'], 'DR; AT (runtime downgrade and failure tests, if E2EE is adopted)', 'RC'),
    ('Secure key management studied: rotation, separation of RTC and recording keys from `APP_KEY`, and the key-management responsibilities of the provider; no key-management implementation is selected now', 'STUDY', 'S', STUDY_DEP, [], ['RTC-F06'], 'PE; DR', 'R'),
    ('Future stored recordings encrypted at rest', 'FUT', 'COND', '—', AC11, ['RTC-F06'], 'AT; DR', '—'),
    ('No encryption keys, credentials or tokens in logs, errors, audit or analytics', 'R1', 'M', '—', AC08, ['RTC-F06'], 'AT; DR', '—'),
    ('Actual provider encryption capabilities verified (RTC-03)', 'STUDY', 'S', STUDY_DEP, [], ['RTC-F06'], 'PE; DR', '—'),
    ('Browser compatibility and performance of E2EE evaluated', 'STUDY', 'S', STUDY_DEP, [], ['RTC-F06'], 'PE; DR', '—'),
    ('Compatibility of E2EE with future recording evaluated', 'STUDY', 'S', STUDY_DEP, [], ['RTC-F06'], 'PE; DR', '—'),
    ('Metadata exposure documented, including that E2EE does not necessarily conceal metadata; reviewed in a pre-launch security review', 'R1', 'M', 'Pre-launch security review', AC08, ['RTC-F06'], 'DR; SR (pre-launch)', 'R'),
])

POL = 'Association policy'
group('ADM', 'RTC-DEC-13', 'EG-03', 'OPA+A', 'ASSOC', [
    ('Administrative session access denied by default', 'R1', 'M', '—', AC20, [], 'AT', '—'),
    ('No silent monitoring under any role', 'R1', 'M', '—', AC20, [], 'AT', '—'),
    ('Administrative joining disabled in the first release', 'R1', 'M', '—', AC20, ['RTC-F14'], 'AT', '—'),
    ('Future exceptional support access requires a dedicated permission', 'FUT', 'COND', POL, [], ['RTC-F14'], 'DR', '—'),
    ('Future support access requires a documented reason', 'FUT', 'COND', POL, [], [], 'DR', '—'),
    ('Future support access requires independent consent from both participants', 'FUT', 'COND', POL, [], ['RTC-F14'], 'DR', '—'),
    ('Support personnel appear with a visible identity', 'FUT', 'COND', POL, [], [], 'DR', '—'),
    ('Support authorization is temporary and session-scoped', 'FUT', 'COND', POL, [], [], 'DR', '—'),
    ('Support personnel cannot initiate recording', 'FUT', 'COND', POL, [], [], 'DR', '—'),
    ('Withdrawal of either consent terminates support access (verified disconnection)', 'FUT', 'COND', POL, [], [], 'DR', '—'),
    ('Audit of unauthorized access attempts, administrative access decisions and relevant operational actions; for future authorized support participation also consent, refusal, withdrawal, join, leave and revocation; audit records never contain session media content or sensitive credentials', 'R1 (+FUT events)', 'M', 'RTC-SEC-11', AC20, [], 'AT', 'R'),
    ('No administrative role or elevated privilege automatically grants access to session media or recordings', 'R1', 'M', '—', AC20, [], 'AT', 'R'),
    ('Authorized technical diagnostics available without access to media content; administrators cannot remotely control participant microphones or cameras', 'R1', 'M', '—', AC20, [], 'AT', 'R'),
    ('Support access is enabled only after an association-approved policy', 'GOV', 'COND', POL, [], [], 'DR', '—'),
])

DLG = 'SCOPE-PND-12/16'
group('CMP', 'RTC-DEC-14', 'EG-04', 'OPA+A', 'ASSOC', [
    ('First release: exactly two authorized participants (beneficiary owner and assigned provider) per session; no support participant exists in the first release (RTC-ADM-03), so the limit has no exception', 'R1', 'M', '—', AC02 + AC13, ['RTC-F14'], 'AT', '—'),
    ('Participant limit enforced server-side by the join policy and token issuance', 'R1', 'M', '—', AC02 + AC13, ['RTC-F19'], 'AT', '—'),
    ('The selected technology enforces the participant restriction provider-side (room maximum participants or grants) or through an equivalent enforceable media-server mechanism; in the first release only the authorized beneficiary and the assigned provider can participate; application-side token issuance alone is not sufficient proof of the limit (technology-selection criterion in RTC-03; verified in RTC-04)', 'R1', 'M', 'RTC-03 technology selection; RTC-04 verification', AC02 + AC13, [], 'PE; PoC; AT', 'R'),
    ('No companion delegation implemented now', 'R1', 'M', '—', AC02 + AC13, [], 'AT', '—'),
    ('Architecture designed now to remain extensible for companions, caregivers, interpreters and authorized legal representatives (current study and design requirement); none of these participation types is implemented in the first release', 'STUDY', 'M', 'RTC-03', [], [], 'DR; PE', 'RC'),
    ('Future additional participants require independent identities', 'FUT', 'COND', DLG, [], [], 'DR', '—'),
    ('Future additional participants require session-specific authorization', 'FUT', 'COND', DLG, [], [], 'DR', '—'),
    ('Future additional participants require approved consent procedures', 'FUT', 'COND', DLG, [], [], 'DR', '—'),
    ('Additional participants receive no automatic recording-access permissions', 'FUT', 'COND', DLG, [], [], 'DR', '—'),
    ('From the first release, privacy risks of persons physically present beside a participant are addressed: remote participation is enforced technically (RTC-CMP-01 to 03), whereas physical presence cannot be reliably enforced by the platform and is handled by notices (RTC-PRV-08) and association-approved policy', 'R1', 'M', 'Association policy; RTC-PRV-08', [], [], 'DR; AR', 'RC'),
    ('Recording consent and E2EE key management reassessed before supporting additional participants; future support access (RTC-ADM-04 to 10) counts as an additional, visible, consented identity', 'FUT', 'COND', DLG, [], ['RTC-F14'], 'DR', '—'),
    ('Association approval of the delegation policy (SCOPE-PND-12/16) required before any additional participant', 'GOV', 'COND', DLG, [], [], 'DR', '—'),
    ('Sharing of RTC access tokens and authentication credentials is prohibited: a token is bound to the authorized participant identity, room and generation, and use by another identity or session is refused and audited', 'R1', 'M', 'RTC-SEC-02; RTC-SEC-15', AC02 + AC13, ['RTC-F02'], 'AT', 'N'),
    ('Unauthorized duplicate or simultaneous participation from multiple devices or browser tabs is prevented; the exact legitimate device-switching and reconnection policy is finalized in the technical study (RTC-FR-20, OQ-RTC-04)', 'R1', 'M', 'RTC-FR-20; OQ-RTC-04', AC13, ['RTC-F19'], 'AT; PoC', 'N'),
])

group('OUT', 'RTC-DEC-15', 'EG-05', 'OAB (association confirmation pending)', 'OWN/ASSOC', [
    ('Connection state, booking state and session outcome kept separate', 'R1', 'M', '—', AC18, [], 'AT', '—'),
    ('Connection information is advisory only', 'R1', 'M', '—', AC18, [], 'AT', '—'),
    ('RTC connection events, missing telemetry and technical failures never automatically mark a session completed or failed, mark either participant absent, or trigger motivational, reassurance or no-show messages or other outcome-dependent business workflows; only an authorized session outcome recorded under the existing business rules (SR-1 to SR-9) may trigger such workflows; unrelated reminder and booking workflows are unaffected', 'R1', 'M', '—', AC18, [], 'AT', 'R', None, '; M-01 (SRS p. 16)'),
    ('Join, leave, interruption and reconnection events captured', 'R1', 'M', '—', AC18, [], 'AT', '—'),
    ('Shared connection duration calculated and shown, distinguished from the scheduled appointment duration and from each participant\'s individual connection duration, and labelled with its telemetry status (verified, incomplete, unknown); uncertain telemetry is never presented as an exact measurement; calculation method, accuracy and provider-event reliability are determined in the technical study', 'R1', 'M', 'RTC-03 provider events', AC18, [], 'AT; PE', 'RC'),
    ('Telemetry classified as verified, incomplete or unknown', 'R1', 'M', '—', AC18, [], 'AT', '—'),
    ('Duplicate, delayed and out-of-order provider events handled (with RTC-SEC-07)', 'R1', 'M', 'RTC-SEC-07', AC18, ['RTC-F25'], 'AT', '—'),
    ('Missing or incomplete telemetry never implies attendance, absence or completion and never triggers outcome-dependent workflows (RTC-OUT-03)', 'R1', 'M', '—', AC18, [], 'AT', 'R', None, '; M-01'),
    ('Authorized connection summaries displayed to the assigned provider', 'R1', 'M', '—', AC18, [], 'AT', '—'),
    ('Administrator connection summary in the first release, limited to authorized operational metadata: scheduled session time; provider and beneficiary join and leave times; shared connection duration; interruption and reconnection events; technical connection state; telemetry completeness. Explicit server-side authorization, booking scope, least privilege and data minimization. Grants no access to audio, video, session content or recordings, no silent joining and no automatic outcome determination', 'R1', 'M', 'RTC-SEC-01; association confirmation of the operational policy (AQ-RTC-09)', AC18 + AC20, [], 'AT', 'R', None, '; v0.1 RTC-FR-14; owner decision B (2026-12-06)'),
    ('Existing session-outcome rules (SR-1 to SR-9) preserved unchanged', 'R1', 'M', '—', AC18, [], 'AT', '—'),
    ('Provider event time and server receipt time recorded and kept distinct; duplicate, delayed and out-of-order events neither corrupt connection summaries nor trigger incorrect business outcomes', 'R1', 'M', 'RTC-SEC-07', AC18, [], 'AT', 'R'),
])

group('OPS', 'RTC-DEC-16', 'EG-06', 'OAB (association budget pending)', 'OWN/ASSOC', [
    ('No RTC financial commitment, purchase or subscription is permitted before the existing MVP is launched. After MVP launch, any financial commitment still requires explicit owner authorization and association budget approval', 'GOV', 'M', 'RTC-OPS-12', [], [], 'DR', 'R', None, '; X-01'),
    ('Managed, Self-Hosted and Hybrid models compared in RTC-03', 'STUDY', 'M', 'RTC-03', [], [], 'DR', '—'),
    ('Total cost of ownership calculated over 12 and 36 months', 'STUDY', 'M', 'RTC-03', [], [], 'DR', '—'),
    ('Cost model includes infrastructure, bandwidth, TURN, maintenance, monitoring, security, incident response and recovery; human operational and maintenance costs (staffing, on-call, provider and vendor management); and scaling costs across the approved usage scenarios (RTC-OPS-10)', 'STUDY', 'M', 'RTC-03', [], [], 'DR', 'R'),
    ('Usage monitoring and consumption limits (provider quotas, caps) studied for each candidate model, and configured before any paid usage', 'STUDY', 'M', 'RTC-03', [], [], 'DR', 'R'),
    ('Budget-overrun alerts studied, and configured before any paid usage', 'STUDY', 'M', 'RTC-03', [], [], 'DR', 'R'),
    ('Operational ownership identified before pilot launch', 'GOV', 'M', '—', [], [], 'DR', '—'),
    ('Monitoring in place from the pilot stage (rooms, connections, errors, outbox backlog, reconciliation, webhook failures)', 'R1', 'M', '—', AC19, [], 'MT', '—'),
    ('Incident response and runbooks (including manual fallback) in place from the pilot stage', 'R1', 'M', '—', AC19, [], 'MT', '—'),
    ('Usage scenarios studied: 50/100/250/500/1,000 beneficiaries = 9,000/18,000/45,000/90,000/180,000 participant-minutes per month; study assumptions, not measured demand or forecasts', 'STUDY', 'M', 'RTC-03', AC10, ['RTC-F23'], 'DR', 'R'),
    ('The RTC track does not block the existing MVP launch', 'GOV', 'M', '—', [], [], 'DR', '—'),
    ('Association budget approval required before any spending', 'GOV', 'M', 'Association budget', [], [], 'DR', '—'),
    ('Service-level agreement evaluation for each candidate provider or deployment model: availability, support and incident-response commitments; no SLA value is adopted', 'STUDY', 'M', 'RTC-03', [], [], 'DR; PE', 'N'),
    ('Business continuity and disaster recovery planning for the RTC service (provider or region outage, recovery of configuration and data), including the manual fallback to the external link', 'STUDY', 'M', 'RTC-03', [], [], 'DR', 'N'),
])

# ---------------- RTC-EXT (controlled session extension) ----------------
# Owner-approved rules of RTC-DEC-07 revision 2 («ANIS RTC PoC — Session Extension», 2026-12-06). The rule labels
# EXT-R01 to EXT-R14 of the Decision Matrix §3.2 map one-to-one to RTC-EXT-01 to RTC-EXT-14. The rule text is the owner's;
# nothing is added. Association operational approval is pending (AQ-RTC-04). «PoC» = verified in the isolated RTC-04
# proof of concept with synthetic identities and fixtures only; that is not verification of the ANIS booking engine.
# Row: (rule, dependencies, verification)
EXT_RULES = [
    ('**Who may extend:** only the assigned service provider of the booking may extend an active session; the beneficiary, administrators and every other user are refused server-side', 'RTC-SEC-01; RTC-BR-01', 'AT; PoC (EXT-08)'),
    ('**Extension window:** extension becomes available during the final five minutes before the effective session end, and not earlier', 'RTC-NFR-13', 'AT; PoC (EXT-01, EXT-02)'),
    ('**Durations:** the provider chooses 5, 10 or 15 minutes; no other value is accepted', '—', 'AT; PoC (EXT-02, EXT-03, EXT-04)'),
    ('**Maximum:** the cumulative extension of a session never exceeds 15 minutes', 'RTC-EXT-03', 'AT; PoC (EXT-04, EXT-09)'),
    ('**One extension:** at most one successful extension per session', '—', 'AT; PoC (EXT-09, EXT-10)'),
    ('**Beneficiary:** the beneficiary\'s approval is not required; the beneficiary is notified immediately and may leave at any time', 'RTC-FR-10', 'AT; MT; PoC (EXT-07)'),
    ('**No conflict:** an extension is refused when it would overlap a subsequent booking of the provider or exceed the applicable provider availability restrictions', 'Booking engine (conflict detection, availability, buffers); integration design not started', 'AT (booking-engine integration); PoC with synthetic fixtures only (EXT-11)'),
    ('**No automatic grace period:** no time is added without an explicit, valid extension request', 'RTC-BR-03', 'AT; PoC (EXT-12, EXT-14)'),
    ('**No late extension:** no extension after the session has expired, after administrative termination or after room closure', 'RTC-FR-12', 'AT; PoC (EXT-12, EXT-13, EXT-18)'),
    ('**No charge:** an extension creates no automatic additional charge', '—', 'DR; AT (the PoC contains no charging function)'),
    ('**Administrative termination** remains available during an extended session and overrides the extension', 'RTC-FR-11; RTC-FR-12', 'AT; PoC (EXT-16, WD-09)'),
    ('**Effective session end:** the original scheduled booking end is preserved unchanged; a separate effective session end is the single authoritative value for token issuance, reconnection, expiry checks, the countdown and termination', 'RTC-NFR-13; RTC-FR-10', 'AT; PoC (EXT-05, EXT-14, EXT-15, EXT-17, EXT-18)'),
    ('**Server-side, atomic application:** eligibility is validated server-side on the server clock; the extension is applied atomically; duplicate or simultaneous requests cannot both succeed; an extension and a termination cannot both succeed; the room, its generation and the media connections are kept', 'RTC-NFR-13; RTC-SEC-15', 'AT; PoC (EXT-06, EXT-10, WD-07); production database verification pending'),
    ('**Audit:** accepted and rejected extension attempts are audited with actor, time, requested duration and reason, without media, credentials or tokens', 'RTC-SEC-11', 'AT; PoC (EXT-19)'),
]
for _n, (_d, _dep, _ver) in enumerate(EXT_RULES, 1):
    req(f'RTC-EXT-{_n:02d}', 'EXT', _d, f'RTC-DEC-07 revision of {EXTENSION_DECISION_DATE} (rule EXT-R{_n:02d})', 'R1', 'M', _dep, ['RTC-AC-21'],
        'OPA+A', 'OWN/ASSOC', 'N', ['RTC-DEC-07'], ['RTC-F10'], _ver, wst=OWNER_RULE, c22='N')

# ---------------- RTC-AC ----------------
# (id, criterion, release, change vs 0.1, c21 vs 0.2.0[, c22 vs 0.2.1]). c21 'R' = owner-directed revision in v0.2.1.
AC = [
    ('RTC-AC-01', 'Audio session (and, in the video phase, video session) completed by owner and provider for the **actual booked service duration**, covering 30-, 45- and 60-minute cases, on every platform of the verified matrix; no fixed 30-minute rule is imposed on services', 'R1', 'U', 'R'),
    ('RTC-AC-02', 'Exactly two authorized participants: a third ANIS user (other beneficiary, unassigned provider, guest, administrator) cannot join or obtain a token, by UI or direct request; the limit is also enforced provider-side (verified independently of application token issuance); unauthorized duplicate participation is rejected; a token or credential cannot be reused by another identity or session', 'R1', 'R', 'R'),
    ('RTC-AC-03', 'Preflight allowed from `starts_at` − 10 min with no media to the other side; media from `starts_at`; 5- and 1-minute warnings shown; communication terminated at the effective session end (the scheduled `ends_at` unless validly extended); rejoin after the effective end refused; all by server time', 'R1', 'R', '—', 'R'),
    ('RTC-AC-04', 'Cancellation, rescheduling, reassignment, closure and eligibility loss during a live call lead to verified provider-side removal; time to removal measured (no fixed SLA); booking rollback leaves access unchanged', 'R1', 'R', '—'),
    ('RTC-AC-05', 'With the provider API or the queue unavailable, booking operations commit, revocations queue and later apply; no access is granted meanwhile; outage alerted', 'R1', 'R', '—'),
    ('RTC-AC-06', 'Network interruption and reconnection before the effective session end, Wi-Fi/cellular switching, and mobile backgrounding and screen locking tested per supported platform, with appropriate Arabic recovery and failure messages; a revoked user or stale generation cannot reconnect; recovery is not guaranteed in every network or browser condition', 'R1', 'R', 'R', 'R'),
    ('RTC-AC-07', 'Pilot enablement and mode switching leave exactly one active entry point; LNK acceptance (UAT-01 to UAT-10) unaffected; copied-URL limitation shown to administrators', 'R1', 'R', '—'),
    ('RTC-AC-08', 'Actual transport encryption verified (HTTPS; encrypted audio and video transport; TURN security where TURN is used); no keys, tokens, credentials, URLs, media or content in logs, errors, audit or analytics; encryption-related UI text and documentation contain no unsupported or misleading claims; metadata exposure reviewed in the pre-launch security review; if E2EE is later adopted, runtime downgrade and failure tests are required', 'R1', 'R', 'R'),
    ('RTC-AC-09', 'RTL layout and WCAG 2.2 AA checks pass on all RTC screens', 'R1', 'R', '—'),
    ('RTC-AC-10', 'Load tests across the usage scenarios, including TURN-relayed clients, multiple devices and reconnection; results reported against RTC-NFR-11; 2× bound is a scenario, not a pass criterion for capacity claims', 'STUDY', 'R', '—'),
    ('RTC-AC-11', '(Future, conditional) Recording only with both consents, visible status, verified termination on withdrawal, audited access, retention deletion incl. backups', 'FUT', 'R', '—'),
    ('RTC-AC-12', 'Audio-only booking: camera permission never requested; server refuses video publishing; beneficiary mode selection respected', 'R1', 'N', '—'),
    ('RTC-AC-13', 'Second device or tab for the same identity follows the single policy; the identity is never counted twice; unauthorized duplicate or simultaneous participation is refused; a third identity is refused, including by the provider-side or media-server limit; a token or credential presented from another identity or session is refused', 'R1', 'N', 'R'),
    ('RTC-AC-14', 'Duplicate, replayed, delayed, out-of-order and stale-generation webhooks are ignored or reconciled correctly; forged signatures rejected', 'R1', 'N', '—'),
    ('RTC-AC-15', 'Demo booking cannot reach Live rooms or credentials and vice versa; events routed by kind', 'R1', 'N', '—'),
    ('RTC-AC-16', 'Token, preflight and join rate limits enforced and audited', 'R1', 'N', '—'),
    ('RTC-AC-17', 'Quality statistics collected in the test matrix and compared with the proposed RTC-NFR-11 targets', 'R1', 'N', '—'),
    ('RTC-AC-18', 'Connection state, booking state and session outcome stay separate; shared connection duration and telemetry completeness (verified, incomplete, unknown) shown correctly; provider and administrator summaries shown only to authorized users and limited to permitted metadata; duplicate, delayed and out-of-order events handled; no automatic session-outcome change; no automatic outcome-dependent message from RTC events; SR rules unchanged', 'R1', 'N', 'R'),
    ('RTC-AC-19', 'Monitoring and alerts work; incident response exercised; outbox and reconciliation failures, provider outages and failed or unverified termination are detected and escalated; manual fallback activates only after verified termination, an unverified termination keeps it blocked and escalates; no automatic switch back; transitions audited; token expiry or denial of new access is never treated as disconnecting a connected participant', 'R1', 'N', 'R'),
    ('RTC-AC-20', 'Administrative authorization enforced; unauthorized media access refused; administrator cannot join (first release) or silently observe a session; no remote control of participant microphones or cameras; removal of an unauthorized participant works without joining; diagnostics expose no media; access decisions and attempts audited', 'R1', 'N', 'R'),
    ('RTC-AC-21', 'Controlled extension: only the assigned provider can extend, only in the final five minutes, by 5, 10 or 15 minutes, once, to at most 15 minutes in total; an extension that conflicts with a subsequent booking or the provider\'s availability is refused; no extension after expiry, administrative termination or room closure; the beneficiary is notified at once; both countdowns follow the updated end; the scheduled booking end is unchanged; the room, generation and media connections are kept; simultaneous requests yield one extension; the session terminates at the updated end and rejoining after it is refused; administrative termination still works; accepted and rejected attempts are audited; no charge is created', 'R1', 'N', '—', 'N'),
]

DECISIONS = [f'RTC-DEC-{n:02d}' for n in range(1, 17)]
FINDINGS = [f'RTC-F{n:02d}' for n in range(1, 33)]

# External approval dependencies (association, legal, financial), shown per requirement. AQ-RTC-01 (association
# approval of ANIS-CR-004) applies to every requirement and is stated once in the legend.
DEC_AQ = {'RTC-DEC-01': 'AQ-RTC-02', 'RTC-DEC-02': 'AQ-RTC-03', 'RTC-DEC-03': 'AQ-RTC-11', 'RTC-DEC-04': 'AQ-RTC-11',
          'RTC-DEC-05': 'AQ-RTC-11', 'RTC-DEC-06': 'AQ-RTC-12', 'RTC-DEC-07': 'AQ-RTC-04', 'RTC-DEC-08': 'AQ-RTC-06',
          'RTC-DEC-13': 'AQ-RTC-07', 'RTC-DEC-14': 'AQ-RTC-08', 'RTC-DEC-15': 'AQ-RTC-09', 'RTC-DEC-16': 'AQ-RTC-10'}
REQ_EXT = {'RTC-BR-05': ['ASSOC (CNF-DEV-03)'], 'RTC-BR-08': ['AQ-RTC-05'], 'RTC-PRV-01': ['LQ-RTC-05'],
           'RTC-PRV-02': ['LQ-RTC-01'], 'RTC-PRV-04': ['LQ-RTC-02'], 'RTC-PRV-06': ['LQ-RTC-03'],
           'RTC-PRV-08': ['LQ-RTC-04'], 'RTC-ENC-04': ['LQ-RTC-06'], 'RTC-ENC-05': ['LQ-RTC-06'],
           'RTC-ENC-10': ['LQ-RTC-06'], 'RTC-ENC-11': ['LQ-RTC-06'], 'RTC-ENC-12': ['LQ-RTC-06'],
           'RTC-PRV-07': ['LQ-RTC-05'], 'RTC-CMP-10': ['LQ-RTC-04'], 'RTC-FR-15': ['LQ-RTC-02'],
           'RTC-FR-16': ['LQ-RTC-03'], 'RTC-PRV-05': ['LQ-RTC-02']}

# Decision approval status as recorded in the RTC Decision Matrix (0.2.2: RTC-DEC-07 carries its revision of 2026-12-06).
DEC_STATUS = {
    'RTC-DEC-01': 'Provisionally approved', 'RTC-DEC-02': 'Provisionally approved', 'RTC-DEC-03': 'Provisionally approved',
    'RTC-DEC-04': 'Provisionally approved (future recording)', 'RTC-DEC-05': 'Provisionally approved',
    'RTC-DEC-06': 'Provisionally approved', 'RTC-DEC-07': 'Provisionally approved; controlled extension policy owner-approved (revision of 2026-12-06)', 'RTC-DEC-08': 'Provisionally approved',
    'RTC-DEC-09': 'Deferred (legal)', 'RTC-DEC-10': 'Owner approved', 'RTC-DEC-11': 'Partially deferred',
    'RTC-DEC-12': 'Security baseline approved; E2EE deferred', 'RTC-DEC-13': 'Provisionally approved',
    'RTC-DEC-14': 'Provisionally approved', 'RTC-DEC-15': 'Owner approved; association confirmation pending',
    'RTC-DEC-16': 'Owner approved; association budget pending',
}

# Addendum A (2026-12-07): owner decisions after the RTC-04 engineering acceptance report («ANIS RTC-04 — Owner Decisions & MVP
# Scope Finalization»). Appended by gen.py after the generated body, which is unchanged. Identifiers continue the existing series.
# Rows: (id, description, decision, design reference, release, priority, PoC evidence).
ADDENDUM_A_DATE = '2026-12-07'
ADDENDUM_A = [
    ('RTC-EXT-15', '**Final-seconds rule:** an extension request is refused in the final two seconds before the effective session end, by server time with sub-second precision; the provider interface closes the option at the same moment. The rule never ends a session early, does not affect an extension already granted, and is not a substitute for the concurrency controls of RTC-EXT-08', 'RTC-DEC-07 revision of 2026-12-07', 'SEC-F09', 'R1', 'Must', 'UI-03, DLA-09, WD-07, EXT-01 to EXT-19'),
    ('RTC-SEC-16', '**Media-server credentials:** one LiveKit API key pair; the key that signs deadline records is separate and is never a media-server API secret; access to both is limited to the components that need them; rotation and compromise procedures are kept and exercised; secure storage is verified on Linux before any production use. Does not close finding L-4', 'RTC-DEC-17', 'SEC-F13', 'R1', 'Must', 'KEY-01 to KEY-05, SPK-09; Linux storage not verified'),
    ('RTC-OPS-14', '**Media-server API unavailable:** no automatic media-server restart; termination is retried when access returns; operational alerts are raised; no new join credential is issued for an ended session; an actual end is recorded only after verification; the overrun duration and its cause are recorded; server clock synchronization is monitored; a documented manual intervention exists for the technical administrator; other sessions are not disrupted. A strategy for failures, not unconditional acceptance of a session running past its end', 'RTC-DEC-19', 'L-3', 'R1', 'Must', 'DLA-06, DLA-07, DLA-08, DLA-11, WD-05, EXT-18; Linux not verified'),
    ('RTC-FR-22', '**Screen sharing (limited):** the provider only may share a screen; start and stop; the beneficiary sees the shared content; audio continues during sharing; the permission is enforced on the server and at the media provider, not only in the interface; no recording; no remote control; no interactive tools; verified on the target browsers and devices. To be built in RTC-07; not built or tested in the PoC', 'RTC-DEC-22 revision of 2026-12-07 (final scope)', '—', 'R1', 'Must', 'None: not implemented in the PoC'),
]
ADDENDUM_A_SCOPE = [
    'In scope for the first release: LiveKit OSS self-hosted; audio and video; one-to-one sessions; camera and microphone controls; secure admission; booking-based authorization; session timer; automatic termination; session extension; reconnection; **limited screen sharing by the provider (RTC-FR-22, added by the final scope decision)**; basic operational monitoring; manual external-link fallback; integration with the ANIS booking engine.',
    'Deferred to separate development stages, each studied, priced and approved on its own: session recording and archiving; file sharing; text chat; interactive whiteboard; group sessions; additional participants (RTC-CMP); mobile applications; advanced analytics and reports; transcription; AI features; high availability and load balancing; multiple RTC providers; advanced operational automation.',
    'History: the first freeze of 2026-12-07 listed screen sharing among the deferred items; the final scope decision of the same day moved a limited form of it into the first release.',
    'Strategy (RTC-DEC-24): MVP first; minimum necessary complexity; extensible architecture; paid progressive development. No future feature is built in advance because the provider supports it. Fixing defects and meeting the basic security and contractual requirements are not paid extras by default.',
    'Earlier decisions on privacy, encryption and data residency are unchanged. Deferring an enhancement does not waive a mandatory requirement.',
    'The release and priority columns of the generated body are unchanged by this addendum; they are to be reclassified against this scope in the next generated revision.',
]

# Addendum B (2026-12-10): owner decisions D-01 to D-14 after the RTC Integration Readiness Review («ANIS — RTC-05 Architecture &
# Design Authorization»). Appended by gen.py after Addendum A; the generated body and Addendum A are unchanged. A revised row
# keeps its identifier and supersedes the body wording from the date shown; the body wording stays as history.
# Rows: (id, description, decision, design reference, release, priority, PoC evidence).
ADDENDUM_B_DATE = '2026-12-10'
ADDENDUM_B = [
    ('RTC-FR-21 (revised)', '**Automatic provisioning (supersedes the pilot-enablement wording of the body from 2026-12-10):** an independent technical switch (`RTC_ENABLED`, off by default) and a central setting in the administration panel, changed only by an authorized administrator and audited, select the default meeting channel; the panel never overrides the technical switch and never shows media-server secrets; when RTC is enabled and is the default at the moment a booking is confirmed, that eligible booking (confirmed, remote, assigned to an eligible provider, not ended) receives an integrated meeting automatically and keeps that channel for its life, with no administrator action and no link to copy or send; later setting changes never change the channel of an existing booking; bookings confirmed before activation, and bookings already holding an external link, are not converted and their links are kept; the room is created only when first needed, through an authorized server call; join credentials are issued automatically by eligibility and timing; in-person bookings are unaffected; the integrated meeting is invalidated on cancellation, rescheduling, provider change or closure and provisioned again when the booking becomes eligible again; a fallback to the external link is permanent for that booking', 'RTC-DEC-01 revision of 2026-12-10 (D-07; refined by N-01, N-02, N-04)', 'ANIS-RTC-005 §6, §11', 'R1', 'Must', 'None: provisioning is new; PoC rooms were created by a control call'),
    ('RTC-EXT-16', '**Capacity reservation during an extension:** the provider\'s actual availability is checked before an extension is accepted; an accepted extension reserves the provider\'s capacity up to the effective end plus the booking buffer; every booking path, including manual and exceptional administrative bookings, respects the reservation; booking and extension requests are serialized by the booking engine\'s lock order; the reservation is released only after a verified end of the meeting, and kept when the end cannot be verified; the original booking end is never changed', 'RTC-DEC-07; D-09 (Option B, conditions C01 to C10)', 'ANIS-RTC-005 §7; ANIS-RTC-005-DATABASE §6', 'R1', 'Must', 'None: the PoC used synthetic conflict fixtures (RTC-EXT-07)'),
    ('RTC-PRV-09', '**Technical identity separation:** identities, room names and metadata sent to the media server are random and carry no name, telephone number, e-mail address or health information; the media server sees roles only; names are shown inside ANIS under its existing permissions; administrators cannot join a meeting unseen; join credentials are never logged; no recording. Media content can still reveal personal information, so the service is not described as anonymous', 'D-08 (modified Option A)', 'ANIS-RTC-005-THREAT-MODEL T-16', 'R1', 'Must', 'Partly: PoC used synthetic role identities'),
]
ADDENDUM_B_NOTES = [
    'Integrated Demo scope (D-11, modified Option A): automatic provisioning; booking and assigned-provider binding; joining inside ANIS; audio and video; camera and microphone on/off; device selection; pre-session device check; remaining-time countdown; extension with capacity protection; automatic termination; credential revocation; reconnection; safe fallback to the external link; a real Internet connection test before the association demo (D-11 names Palestine and Saudi Arabia; by the owner\'s geographic clarification of the same day the mandatory test is Saudi Arabia to Saudi Arabia over independent Saudi networks, and Palestine to Saudi Arabia is a separate development, support and authorized-demo track).',
    'Geographic scope (owner clarification, 2026-12-10): the association, its administration, all beneficiaries, all providers and all services are inside Saudi Arabia, as are hosting, the database, RTC and TURN; the development team works from Palestine. Parties and servers being in Saudi Arabia do not by themselves prove that every network and data path stays inside it. Developers are not assumed to be authorized to access real beneficiary data.',
    'Owner decisions N-01 to N-07 (2026-12-10) refine D-07, D-09 and D-10: hybrid channel control (N-01), per-booking channel pinning at confirmation (N-02), the engine buffer after the extended end (N-03), a permanent external-link fallback (N-04), one LiveKit key pair per environment (N-05), one IPv4 with TURN/TLS on 5349 initially (N-06), and registration after acceptance (N-07).',
    'Deferred from the Integrated Demo to the RTC MVP, not removed from the MVP: provider-only screen sharing (RTC-FR-22); administrative connection summary (RTC-OUT-10); advanced operational monitoring; the full device and browser compatibility matrix. Security controls, basic operational tests and legal and administrative approvals are not deferred.',
    'Out of the approved scope: recording, group meetings, remote control.',
    'These are owner decisions. Association approval of ANIS-CR-004 and the legal review remain pending; owner approval does not replace them (D-03).',
]
