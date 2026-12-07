import sys
from collections import defaultdict

sys.stdout.reconfigure(encoding='utf-8')
sys.path.insert(0, sys.argv[1])
from reqdata import R  # noqa: E402

OUT = sys.argv[2]
fmap = defaultdict(list)
for r in R:
    for f in r['finds']:
        fmap[f].append(r['id'] + (' (superseded)' if r['change'].startswith('S:') else ''))

D = 'Addressed in documentation'
P = 'Partial'
V = 'Visual verification completed — Owner accepted'
# id: (original issue, revised requirement/decision, extra documents, verification, dependencies, disposition, justification)
F = {
 'RTC-F01': ('Remote revocation inside booking transactions; unapproved 30 s target', 'Local state + transactional outbox; after-commit provider calls; verified removal; 30 s withdrawn (see F08)', 'Corrections §F01', 'AT; PoC', 'RTC-03 provider capability; queue worker in production', D, 'Requirements specify the boundary; behaviour can only be verified at implementation'),
 'RTC-F02': ('Provider tokens must not reuse OTP; expiry is not revocation', 'Provider-scoped, short-lived, generation- and kind-scoped tokens; expiry never treated as disconnection', 'Corrections §F02', 'AT; PE', 'RTC-03 provider token model', D, 'Token rules stated; provider capability unverified'),
 'RTC-F03': ('Concurrency of 10 is a theoretical booking bound', 'Capacity from load tests; usage scenarios recorded as assumptions', 'Corrections §F03; CR-004 §6', 'LT; PoC', 'RTC-03; RTC-04', D, 'Assumption separated from measured capacity'),
 'RTC-F04': ('Signaling infrastructure implied in Laravel', 'Provider signaling; no automatic Reverb/Pusher; DEC-010 preserved', 'Corrections §F04; CR-004 §5', 'DR; PE', 'RTC-03', D, 'Constraint documented'),
 'RTC-F05': ('SRS pages 11–18 not visually verified', 'Pages 11–18 of `docs/sources/Anis_System_Requirements_Final.pdf` rendered and read visually (2026-12-06). Recorded: Zoom named as the remote meeting means (pp. 13, 18; historical, not a mandatory selection of Zoom); historical gender-display rule (pp. 13, 18; not activated without association approval, AQ-RTC-05); service-agreement consent at registration (p. 14; not recording consent); motivational messages triggered by absence, postponement or incomplete sessions (p. 16; addressed by RTC-OUT-03 and OUT-08, M-01); historical fixed 30-minute duration (p. 11; RTC-AC-01 uses the booked service duration). No internal RTC, recording-consent, encryption or data-residency requirement on these pages', 'RTC-00 Corrections Report §F05; ANIS-RTC-001 0.2.1: RTC-OUT-03, RTC-OUT-08, RTC-BR-08, RTC-AC-01', 'Visual check of original SRS pages 11–18 (performed)', 'None for the verification; association questions (AQ-RTC-05) stay pending', V, 'The visual-verification limitation is closed; the pending association policy questions are not'),
 'RTC-F06': ('Encryption terms conflated; E2EE vs recording', 'Security baseline ENC-01..12 approved; E2EE deferred', 'Corrections §F06; Decision Matrix DEC-12', 'DR; PE; LR', 'RTC-03 E2EE feasibility; legal review', D, 'Baseline adopted by owner; wording owner-adopted in v0.2.1 (EG-02 resolved)'),
 'RTC-F07': ('Join policy must be independent of LNK', 'Preflight −10 min, media start→end, no grace, no rejoin; LNK unchanged', 'Corrections §F07; Decision Matrix DEC-07', 'AT; MT', 'Association confirmation of timing', D, 'Reconciled with DEC-07 B+'),
 'RTC-F08': ('Unapproved 30-second revocation SLA', 'Time to verified removal measured; target proposed from PoC, owner-approved', 'Corrections §F01', 'PoC; AT', 'RTC-04 measurements', D, 'Figure withdrawn; no SLA claimed'),
 'RTC-F09': ('Separate audio and video engines implied', 'One unified engine with audio/video modes behind a provider adapter (study principle)', 'CR-004 §5; Decision Matrix DEC-02, DEC-11', 'PE; DR', 'RTC-03', D, 'Architecture recorded as study only'),
 'RTC-F10': ('Automatic grace period and post-end rejoining', 'No automatic grace; no rejoin after the effective session end; one controlled extension by the assigned provider (RTC-EXT-01 to 14), which is an explicit, validated, audited request and not a grace period', 'Decision Matrix DEC-07 and §3 (revision of 2026-12-06)', 'AT; MT; PoC', 'Association confirmation (AQ-RTC-04)', D, 'Matches DEC-07 B+ as revised on 2026-12-06'),
 'RTC-F11': ('Reconnection and participant revocation capabilities assumed', 'Must be verified per provider; reconnection only before ends_at for non-revoked, current generation', 'CR-004 §8', 'PE; PoC', 'RTC-03; RTC-04', D, 'Requirement stated; capability unverified'),
 'RTC-F12': ('Recording treated as a first-release candidate', 'No recording in R1; optional future, disabled by default', 'Decision Matrix DEC-03; CR-004 §4', 'DR', 'Association and legal approval', D, 'All recording items marked FUT/COND'),
 'RTC-F13': ('Failure behaviour of provider and queue undefined', 'Provider/queue outage, retry exhaustion, dead-letter, reconciliation, alerting', 'Corrections §F01', 'AT; PoC', 'Production queue worker (EXT-WA-06)', D, 'Behaviour specified'),
 'RTC-F14': ('Two-participant limit vs future support access', 'Exactly 2 in R1; admin joining disabled; future support access is a consented, visible exception requiring policy', 'Decision Matrix DEC-13, DEC-14', 'DR; AT', 'Association policy', D, 'Conflict removed by release separation; wording owner-adopted in v0.2.1 (EG-03, EG-04 resolved)'),
 'RTC-F15': ('Copied external URLs cannot be revoked by ANIS', 'Limitation documented; rotate/close at provider', 'Decision Matrix DEC-08', 'DR; MT', '—', D, 'Limitation made explicit'),
 'RTC-F16': ('Pseudonymous identifiers treated as non-personal', 'Treated as potentially personal data; minimized', 'Approvals Register (legal)', 'DR; LR', 'Legal review', D, 'Requirement stated'),
 'RTC-F17': ('Risk of inventing gender-matching policy', 'RTC preserves existing rules, creates none; association question AQ-RTC-05', 'Approvals Register AQ-RTC-05', 'DR; AR', 'Association answer', D, 'Verified at document level: no rule invented; matching is outside RTC'),
 'RTC-F18': ('Consent withdrawal without verified termination', 'Withdrawal ends recording with verification (future)', 'Decision Matrix DEC-04', 'AT (future); LR', 'Recording approval', D, 'Future capability only'),
 'RTC-F19': ('Concurrent devices and duplicate tabs undefined', 'Single policy per identity; identity counted once; third identity refused; unauthorized duplicate participation and token sharing prevented (RTC-CMP-13, CMP-14); newest-replaces-oldest proposal (OQ-RTC-04)', 'Approvals Register OQ-RTC-04', 'AT', 'Legitimate device-switching policy finalized in the technical study (OQ-RTC-04)', D, 'Prevention is mandatory; the legitimate switching policy stays open'),
 'RTC-F20': ('Audio-only enforced only in the UI', 'Server-side grants prevent video publishing', 'Decision Matrix DEC-02', 'AT', 'RTC-03 provider grant model', D, 'Requirement stated'),
 'RTC-F21': ('Audio-only might request camera permission', 'No camera permission for audio-only', 'Decision Matrix DEC-10', 'MT; AT', '—', D, 'Requirement stated'),
 'RTC-F22': ('No measurable quality criteria', 'Proposed targets (join p95 ≤ 10 s, RTT ≤ 300 ms, loss ≤ 3%, jitter ≤ 30 ms, reconnect ≤ 15 s, ≥ 95% joins), unapproved', '—', 'MT; LT; PoC', 'Owner approval of targets after PoC', D, 'Targets proposed, not approved'),
 'RTC-F23': ('Concurrency assumptions unvalidated; 2× treated as capacity', 'Load tests required; 2× is a scenario only; usage table is assumptions', 'CR-004 §6', 'LT', 'RTC-03; RTC-04', D, 'Separated assumptions from capacity'),
 'RTC-F24': ('Token issuance not rate limited', 'Mandatory rate limiting for token, preflight and join; audited', '—', 'AT', '—', D, 'Requirement stated'),
 'RTC-F25': ('Webhook duplicates, replays, delays, ordering', 'Authenticated, idempotent, generation-checked, reconciled', '—', 'AT', 'RTC-03 provider webhook model', D, 'Requirement stated'),
 'RTC-F26': ('Retention, backup expiry and restore behaviour', 'Short uniform retention (duration not approved), automated deletion, backup expiry, no resurrection on restore (future)', 'Decision Matrix DEC-06', 'LR; AT (future)', 'Association/legal; SCOPE-PND-18', D, 'Future capability; duration open'),
 'RTC-F27': ('Incomplete traceability', 'Requirements Traceability Matrix generated from the same data as ANIS-RTC-001', 'ANIS-RTC-004 Traceability Matrix', 'DR (automated consistency checks in Validation Report)', 'Independent review', D, 'All requirements, AC, decisions and findings mapped'),
 'RTC-F28': ('Unresolved decisions and authorities not listed', 'Pending Association and Legal Approvals Register', 'Approvals Register (07)', 'DR', 'Association and legal responses', D, 'Register lists every pending item and authority'),
 'RTC-F29': ('RTC-02 vs RTC-03 references inconsistent', 'RTC-02 → ANIS-RTC-003 privacy; RTC-03 → ANIS-RTC-002 architecture/cost', 'Corrections §2; CR-004 §13', 'DR', '—', D, 'All 0.2.0 and 0.2.1 references follow the mapping'),
 'RTC-F30': ('Accessibility and Arabic RTL missing', 'RTL and WCAG 2.2 AA on all RTC screens', 'Decision Matrix DEC-10', 'MT; AT', '—', D, 'Requirement stated; wording owner-adopted in v0.2.1 (EG-01 resolved)'),
 'RTC-F31': ('Demo/Live isolation undefined', 'Separate rooms, credentials, events and data by kind; events routed by kind', '—', 'AT', 'RTC-03 provider project separation', D, 'Requirement stated'),
 'RTC-F32': ('Room lifecycle and stale tokens/events undefined', 'Room generation; stale tokens and events rejected', '—', 'AT', 'RTC-03', D, 'Requirement stated'),
}
assert len(F) == 32
assert F['RTC-F05'][5] == V
L = ['# ANIS-RTC — Engineering Findings Disposition Register (Revision 0.2.2)\n',
     '| Field | Value |\n|---|---|',
     '| Status | Revision 0.2.2, generated with ANIS-RTC-001 0.2.2 (documentation baseline synchronized with RTC-DEC-07 revision of 2026-12-06). Only RTC-F10 changed against 0.2.1. Not independently reviewed |',
     '| Date | 2026-12-07 |',
     '| Generated | From `data/reqdata.py` and `data/gen06.py`. Do not edit by hand (DOC-POL-08). The 0.2.0 and 0.2.1 registers are preserved in `reviews/v0.2.0/` and `reviews/v0.2.1/` |',
     '| Scope | RTC-F01 to RTC-F07 (RTC-00 corrections, reconciled) and RTC-F08 to RTC-F32 (review findings) |',
     '| Important | **"Addressed in documentation" means the drafts were revised. No finding is verified at implementation level; nothing is implemented or tested.** |\n',
     '**Disposition values:** Addressed in documentation; Visual verification completed — Owner accepted (RTC-F05); Partial (work outstanding). Verification methods: DR document review; AT automated test; MT manual test; PoC proof of concept; LT load test; PE provider evaluation (RTC-03); LR legal review; AR association review.\n',
     '| Finding | Original issue | Revised requirement or decision | Affected documents and identifiers | Verification method | Remaining dependencies | Disposition | Justification |',
     '|---|---|---|---|---|---|---|---|']
for k in sorted(F):
    o, rv, docs, ver, dep, disp, j = F[k]
    reqs = ', '.join(fmap[k]) or '—'
    affected = f'ANIS-RTC-001: {reqs}' + (f'; {docs}' if docs != '—' else '')
    L.append(f'| {k} | {o} | {rv} | {affected} | {ver} | {dep} | **{disp}** | {j} |')
cnt = {}
for v in F.values():
    cnt[v[5]] = cnt.get(v[5], 0) + 1
L.append('\n## Summary\n')
L.append('| Disposition | Count |\n|---|---:|')
for k, v in cnt.items():
    L.append(f'| {k} | {v} |')
L.append('| **Total** | **32** |\n')
L.append('Verified at implementation level: **0**. RTC-F05: visual verification of SRS pages 11–18 completed and accepted by the owner (2026-12-06); this closes the verification limitation only, not the pending association questions.')
L.append('\n## Relation to the RTC-04 proof of concept\n')
L.append('The isolated RTC-04 proof of concept produced experiment evidence that bears on RTC-F01, F02, F08, F10, F11, F13, F19, F20, F25 and F32 (token replay, verified removal, revocation time, termination at the effective end, reconnection, fail-closed behaviour, duplicate identity, audio-only enforcement, webhook handling, room generations). That evidence, its classifications and its remaining limitations are recorded in `../../04-proof-of-concept/RTC-04-TECHNICAL-REPORT.md` and `RTC-04-TEST-MATRIX.md`. It was obtained with synthetic identities on one workstation outside the ANIS codebase, so **no disposition in this register changes because of it** and the count of findings verified at implementation level stays 0.')
open(f'{OUT}/06-Engineering-Findings-Disposition-Register.md', 'w', encoding='utf-8', newline='\n').write('\n'.join(L) + '\n')
print(cnt)
