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
# id: (original issue, revised requirement/decision, extra documents, verification, dependencies, disposition, justification)
F = {
 'RTC-F01': ('Remote revocation inside booking transactions; unapproved 30 s target', 'Local state + transactional outbox; after-commit provider calls; verified removal; 30 s withdrawn (see F08)', 'Corrections §F01', 'AT; PoC', 'RTC-03 provider capability; queue worker in production', D, 'Requirements specify the boundary; behaviour can only be verified at implementation'),
 'RTC-F02': ('Provider tokens must not reuse OTP; expiry is not revocation', 'Provider-scoped, short-lived, generation- and kind-scoped tokens; expiry never treated as disconnection', 'Corrections §F02', 'AT; PE', 'RTC-03 provider token model', D, 'Token rules stated; provider capability unverified'),
 'RTC-F03': ('Concurrency of 10 is a theoretical booking bound', 'Capacity from load tests; usage scenarios recorded as assumptions', 'Corrections §F03; CR-004 §6', 'LT; PoC', 'RTC-03; RTC-04', D, 'Assumption separated from measured capacity'),
 'RTC-F04': ('Signaling infrastructure implied in Laravel', 'Provider signaling; no automatic Reverb/Pusher; DEC-010 preserved', 'Corrections §F04; CR-004 §5', 'DR; PE', 'RTC-03', D, 'Constraint documented'),
 'RTC-F05': ('SRS pages 11–18 not visually verified', 'No change; findings retained from text extraction', 'Corrections §F05', 'Visual check of original SRS pages 11–18', 'Access to a readable rendering of the SRS', P, 'Required by the owner to stay PARTIAL until visual verification'),
 'RTC-F06': ('Encryption terms conflated; E2EE vs recording', 'Security baseline ENC-01..12 approved; E2EE deferred', 'Corrections §F06; Decision Matrix DEC-12', 'DR; PE; LR', 'RTC-03 E2EE feasibility; legal review; EG-02 wording', D, 'Baseline adopted by owner; wording is candidate text'),
 'RTC-F07': ('Join policy must be independent of LNK', 'Preflight −10 min, media start→end, no grace, no rejoin; LNK unchanged', 'Corrections §F07; Decision Matrix DEC-07', 'AT; MT', 'Association confirmation of timing', D, 'Reconciled with DEC-07 B+'),
 'RTC-F08': ('Unapproved 30-second revocation SLA', 'Time to verified removal measured; target proposed from PoC, owner-approved', 'Corrections §F01', 'PoC; AT', 'RTC-04 measurements', D, 'Figure withdrawn; no SLA claimed'),
 'RTC-F09': ('Separate audio and video engines implied', 'One unified engine with audio/video modes behind a provider adapter (study principle)', 'CR-004 §5; Decision Matrix DEC-02, DEC-11', 'PE; DR', 'RTC-03', D, 'Architecture recorded as study only'),
 'RTC-F10': ('Automatic grace period and post-end rejoining', 'No grace; no rejoin after ends_at; extension deferred', 'Decision Matrix DEC-07', 'AT; MT', '—', D, 'Matches DEC-07 B+'),
 'RTC-F11': ('Reconnection and participant revocation capabilities assumed', 'Must be verified per provider; reconnection only before ends_at for non-revoked, current generation', 'CR-004 §8', 'PE; PoC', 'RTC-03; RTC-04', D, 'Requirement stated; capability unverified'),
 'RTC-F12': ('Recording treated as a first-release candidate', 'No recording in R1; optional future, disabled by default', 'Decision Matrix DEC-03; CR-004 §4', 'DR', 'Association and legal approval', D, 'All recording items marked FUT/COND'),
 'RTC-F13': ('Failure behaviour of provider and queue undefined', 'Provider/queue outage, retry exhaustion, dead-letter, reconciliation, alerting', 'Corrections §F01', 'AT; PoC', 'Production queue worker (EXT-WA-06)', D, 'Behaviour specified'),
 'RTC-F14': ('Two-participant limit vs future support access', 'Exactly 2 in R1; admin joining disabled; future support access is a consented, visible exception requiring policy', 'Decision Matrix DEC-13, DEC-14', 'DR; AT', 'Association policy; EG-03/EG-04 wording', D, 'Conflict removed by release separation'),
 'RTC-F15': ('Copied external URLs cannot be revoked by ANIS', 'Limitation documented; rotate/close at provider', 'Decision Matrix DEC-08', 'DR; MT', '—', D, 'Limitation made explicit'),
 'RTC-F16': ('Pseudonymous identifiers treated as non-personal', 'Treated as potentially personal data; minimized', 'Approvals Register (legal)', 'DR; LR', 'Legal review', D, 'Requirement stated'),
 'RTC-F17': ('Risk of inventing gender-matching policy', 'RTC preserves existing rules, creates none; association question AQ-RTC-05', 'Approvals Register AQ-RTC-05', 'DR; AR', 'Association answer', D, 'Verified at document level: no rule invented; matching is outside RTC'),
 'RTC-F18': ('Consent withdrawal without verified termination', 'Withdrawal ends recording with verification (future)', 'Decision Matrix DEC-04', 'AT (future); LR', 'Recording approval', D, 'Future capability only'),
 'RTC-F19': ('Concurrent devices and duplicate tabs undefined', 'Single policy per identity; identity counted once; third identity refused; newest-replaces-oldest proposal (OQ-RTC-04)', 'Approvals Register OQ-RTC-04', 'AT', 'Owner choice of device policy', D, 'Proposal pending owner decision'),
 'RTC-F20': ('Audio-only enforced only in the UI', 'Server-side grants prevent video publishing', 'Decision Matrix DEC-02', 'AT', 'RTC-03 provider grant model', D, 'Requirement stated'),
 'RTC-F21': ('Audio-only might request camera permission', 'No camera permission for audio-only', 'Decision Matrix DEC-10', 'MT; AT', '—', D, 'Requirement stated'),
 'RTC-F22': ('No measurable quality criteria', 'Proposed targets (join p95 ≤ 10 s, RTT ≤ 300 ms, loss ≤ 3%, jitter ≤ 30 ms, reconnect ≤ 15 s, ≥ 95% joins), unapproved', '—', 'MT; LT; PoC', 'Owner approval of targets after PoC', D, 'Targets proposed, not approved'),
 'RTC-F23': ('Concurrency assumptions unvalidated; 2× treated as capacity', 'Load tests required; 2× is a scenario only; usage table is assumptions', 'CR-004 §6', 'LT', 'RTC-03; RTC-04', D, 'Separated assumptions from capacity'),
 'RTC-F24': ('Token issuance not rate limited', 'Mandatory rate limiting for token, preflight and join; audited', '—', 'AT', '—', D, 'Requirement stated'),
 'RTC-F25': ('Webhook duplicates, replays, delays, ordering', 'Authenticated, idempotent, generation-checked, reconciled', '—', 'AT', 'RTC-03 provider webhook model', D, 'Requirement stated'),
 'RTC-F26': ('Retention, backup expiry and restore behaviour', 'Short uniform retention (duration not approved), automated deletion, backup expiry, no resurrection on restore (future)', 'Decision Matrix DEC-06', 'LR; AT (future)', 'Association/legal; SCOPE-PND-18', D, 'Future capability; duration open'),
 'RTC-F27': ('Incomplete traceability', 'Requirements Traceability Matrix generated from the same data as ANIS-RTC-001', 'Traceability Matrix (05)', 'DR (automated consistency checks in Validation Report)', 'Independent review', D, 'All requirements, AC, decisions and findings mapped'),
 'RTC-F28': ('Unresolved decisions and authorities not listed', 'Pending Association and Legal Approvals Register', 'Approvals Register (07)', 'DR', 'Association and legal responses', D, 'Register lists every pending item and authority'),
 'RTC-F29': ('RTC-02 vs RTC-03 references inconsistent', 'RTC-02 → ANIS-RTC-003 privacy; RTC-03 → ANIS-RTC-002 architecture/cost', 'Corrections §2; CR-004 §13', 'DR', '—', D, 'All 0.2.0 references follow the mapping'),
 'RTC-F30': ('Accessibility and Arabic RTL missing', 'RTL and WCAG 2.2 AA on all RTC screens', 'Decision Matrix DEC-10', 'MT; AT', 'EG-01 wording', D, 'Requirement stated'),
 'RTC-F31': ('Demo/Live isolation undefined', 'Separate rooms, credentials, events and data by kind; events routed by kind', '—', 'AT', 'RTC-03 provider project separation', D, 'Requirement stated'),
 'RTC-F32': ('Room lifecycle and stale tokens/events undefined', 'Room generation; stale tokens and events rejected', '—', 'AT', 'RTC-03', D, 'Requirement stated'),
}
assert len(F) == 32
L = ['# ANIS-RTC — Engineering Findings Disposition Register (Draft, Revision 0.2.0)\n',
     '| Field | Value |\n|---|---|',
     '| Status | Revised Draft — Pending Independent Review & Owner Acceptance |',
     '| Date | 2026-12-05 |',
     '| Scope | RTC-F01 to RTC-F07 (RTC-00 corrections, reconciled) and RTC-F08 to RTC-F32 (review findings) |',
     '| Important | **"Addressed in documentation" means the drafts were revised. No finding is verified at implementation level; nothing is implemented or tested.** |\n',
     '**Disposition values:** Addressed in documentation; Partial (work outstanding). Verification methods: DR document review; AT automated test; MT manual test; PoC proof of concept; LT load test; PE provider evaluation (RTC-03); LR legal review; AR association review.\n',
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
L.append('Verified at implementation level: **0**. RTC-F05 stays **PARTIAL** until the original SRS pages 11–18 are visually verified.')
open(f'{OUT}/06-Engineering-Findings-Disposition-Register.md', 'w', encoding='utf-8', newline='\n').write('\n'.join(L) + '\n')
print(cnt)
