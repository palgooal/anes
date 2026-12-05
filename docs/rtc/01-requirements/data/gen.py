import json
import sys
from collections import Counter, defaultdict

sys.stdout.reconfigure(encoding='utf-8')
sys.path.insert(0, sys.argv[1])
from reqdata import AC, DECISIONS, FINDINGS, R  # noqa: E402

OUT = sys.argv[2]
GROUPS = [('FR', 'Functional requirements (RTC-FR)'), ('NFR', 'Non-functional requirements (RTC-NFR)'),
          ('BR', 'Business rules (RTC-BR)'), ('SEC', 'Security requirements (RTC-SEC)'),
          ('PRV', 'Privacy requirements (RTC-PRV)'), ('DEV', 'Browser and device requirements (RTC-DEV), RTC-DEC-10'),
          ('ENC', 'Encryption requirements (RTC-ENC), RTC-DEC-12'), ('ADM', 'Administrative session access (RTC-ADM), RTC-DEC-13'),
          ('CMP', 'Companions and additional participants (RTC-CMP), RTC-DEC-14'),
          ('OUT', 'Connection status and session outcome (RTC-OUT), RTC-DEC-15'),
          ('OPS', 'Budget and operations (RTC-OPS), RTC-DEC-16')]


def cell(s):
    return str(s).replace('|', '\\|').replace('\n', ' ')


active = [r for r in R if not r['change'].startswith('S:')]
superseded = [r for r in R if r['change'].startswith('S:')]
ac_ids = [a[0] for a in AC]

# ---------- 02 requirements ----------
L = []
L.append('# ANIS-RTC-001 — Requirements (Draft, Revision 0.2.0)\n')
L.append('| Field | Value |\n|---|---|')
L.append('| Version | 0.2.0 (revises 0.1, `02-ANIS-RTC-001-Requirements-Draft.md` in ANIS-RTC-01-Review-Pack.zip) |')
L.append('| Status | **Revised Draft — Pending Independent Review & Owner Acceptance.** No requirement is approved for implementation. The RTC scope needs association approval (ANIS-CR-004). |')
L.append('| Date | 2026-12-05 |')
L.append('| Basis | «ANIS — RTC-01 Consolidated Revision & Owner Decisions» (RTC-DEC-01 to 16, RTC-F01 to F32) |')
L.append('| Language | English draft for review; official version to follow the project Arabic convention after approval |\n')
L.append('## 0. Legend\n')
L.append('- **Release:** R1A = first RTC release, audio phase; R1V = first release, video phase (same unified engine, audio-first sequence); R1 = first release, both phases; **FUT = future capability, not a first-release requirement**; STUDY = study or RTC-03 activity, not a product requirement; GOV = governance constraint.')
L.append('- **Priority:** M must; S should; C could; COND conditional on association/legal approval.')
L.append('- **Status:** OPA = owner provisionally approved (study), association approval pending; OAB = owner-approved study baseline; POR = proposed, pending owner review (engineering requirement not covered by a decision); DEF = deferred; EXS = existing approved decision; P-ASSOC / P-LEGAL = pending association / legal; suffix +A association, +L legal.')
L.append('- **Change:** U unchanged from 0.1; R revised; N new; superseded items are listed in §1 with their replacements.')
L.append('- **Candidate wording (EG):** the owner adopted the groups RTC-DEV, ENC, ADM, CMP, OUT and OPS by ID range, but their previously discussed wording is **not available** in this workspace. The items below are drafted from the decision bullets of the consolidated revision. They are **candidate wording, not the approved text** (evidence gaps EG-01 to EG-06, see the Validation Report).')
L.append('- All rows depend on ANIS-CR-004 (scope) and are verified at documentation level only: **nothing is implemented or tested.**\n')
L.append('## 1. Identifier changes (old → new)\n')
L.append('No identifier was renumbered. Eleven 0.1 identifiers are superseded by more specific groups; the old IDs are retired, not reused.\n')
L.append('| 0.1 ID | Disposition | Replaced by |\n|---|---|---|')
for r in superseded:
    L.append(f"| {r['id']} | Superseded | {r['change'][2:].replace(',', ', ')} |")
L.append('')
for g, title in GROUPS:
    rows = [r for r in active if r['group'] == g]
    L.append(f'## {title}\n')
    L.append('| ID | Description | Source | Release | Prio | Dependencies | Acceptance | Status | Decision owner | Change |\n|---|---|---|---|---|---|---|---|---|---|')
    for r in rows:
        L.append(f"| {r['id']} | {cell(r['desc'])} | {cell(r['src'])} | {r['rel']} | {r['prio']} | {cell(r['deps'])} | {', '.join(r['acs']) or '— (DR)'} | {r['status']} | {r['owner']} | {r['change']} |")
    L.append('')
L.append('## Acceptance criteria (RTC-AC)\n')
L.append('| ID | Criterion | Release | Change |\n|---|---|---|---|')
for a in AC:
    L.append(f'| {a[0]} | {cell(a[1])} | {a[2]} | {a[3]} |')
open(f'{OUT}/02-ANIS-RTC-001-Requirements-Draft.md', 'w', encoding='utf-8', newline='\n').write('\n'.join(L) + '\n')

# ---------- 05 RTM ----------
T = []
T.append('# ANIS-RTC — Requirements Traceability Matrix (Draft, Revision 0.2.0)\n')
T.append('| Field | Value |\n|---|---|')
T.append('| Status | Revised Draft — Pending Independent Review & Owner Acceptance |')
T.append('| Verification status | **Every row: Not verified — documentation only.** The verification column states the intended method, not a result. |')
T.append('| Generated from | the same structured data as ANIS-RTC-001 0.2.0, so identifiers and links cannot diverge |\n')
T.append('Methods: DR document review; MT manual test matrix; AT automated test (at implementation); PoC proof of concept; LT load test; PE provider evaluation (RTC-03); LR legal review; AR association review.\n')
T.append('## 1. Requirement → decision, finding, acceptance, verification\n')
T.append('| Requirement | Release | Decisions | Findings | Acceptance | Verification method | Verification status |\n|---|---|---|---|---|---|---|')
for r in active:
    T.append(f"| {r['id']} | {r['rel']} | {', '.join(r['decs']) or '—'} | {', '.join(r['finds']) or '—'} | {', '.join(r['acs']) or '—'} | {r['verify']} | Not verified |")
T.append('\n## 2. Acceptance criterion → requirements\n')
T.append('| Acceptance | Release | Requirements |\n|---|---|---|')
ac_map = defaultdict(list)
for r in active:
    for a in r['acs']:
        ac_map[a].append(r['id'])
for a in AC:
    T.append(f"| {a[0]} | {a[2]} | {', '.join(ac_map[a[0]])} |")
T.append('\n## 3. Owner decision → requirements\n')
T.append('| Decision | Requirements |\n|---|---|')
dec_map = defaultdict(list)
for r in R:
    for d in r['decs']:
        dec_map[d].append(r['id'] + (' (superseded)' if r['change'].startswith('S:') else ''))
for d in DECISIONS:
    T.append(f"| {d} | {', '.join(dec_map[d]) or '— (see Decision Matrix)'} |")
T.append('\n## 4. Engineering finding → requirements\n')
T.append('| Finding | Requirements | Note |\n|---|---|---|')
f_map = defaultdict(list)
for r in R:
    for f in r['finds']:
        f_map[f].append(r['id'] + (' (superseded)' if r['change'].startswith('S:') else ''))
DOC_ONLY = {'RTC-F05': 'Source verification (Corrections Report §F05); PARTIAL', 'RTC-F27': 'This matrix', 'RTC-F28': 'Approvals Register (07)',
            'RTC-F29': 'Corrections Report §2 and CR-004 §13 (work-package mapping)'}
for f in FINDINGS:
    T.append(f"| {f} | {', '.join(f_map[f]) or '—'} | {DOC_ONLY.get(f, '')} |")
open(f'{OUT}/05-Requirements-Traceability-Matrix.md', 'w', encoding='utf-8', newline='\n').write('\n'.join(T) + '\n')

# ---------- stats for validation ----------
stats = {
    'active_by_group': Counter(r['group'] for r in active),
    'active_by_release': Counter(r['rel'] for r in active),
    'change': Counter(('S' if r['change'].startswith('S:') else r['change']) for r in R),
    'active_total': len(active), 'superseded': len(superseded), 'ac_total': len(AC),
    'candidate_wording': sum(1 for r in active if r['cw']),
    'ac_unreferenced': [a for a in ac_ids if not ac_map[a]],
    'ac_unknown_refs': sorted({a for r in active for a in r['acs'] if a not in ac_ids}),
    'decisions_without_req': [d for d in DECISIONS if not dec_map[d]],
    'findings_without_req': [f for f in FINDINGS if not f_map[f] and f not in DOC_ONLY],
    'fut_with_M_prio': [r['id'] for r in active if r['rel'] == 'FUT' and r['prio'] == 'M'],
    'r1_without_ac': [r['id'] for r in active if r['rel'].startswith('R1') and not r['acs']],
    'r1_without_ac_needing_test': [r['id'] for r in active if r['rel'].startswith('R1') and not r['acs'] and any(m in r['verify'].split('(')[0] for m in ('AT', 'MT', 'PoC', 'LT'))],
    'ids_unique': len({r['id'] for r in R}) == len(R),
}
known = {r['id'] for r in R}
dangling = []
for r in R:
    if r['change'].startswith('S:'):
        for t in r['change'][2:].split(','):
            t = t.strip()
            if '..' in t:
                continue
            if t not in known:
                dangling.append((r['id'], t))
stats['superseded_dangling'] = dangling
json.dump(stats, open(sys.argv[3], 'w', encoding='utf-8'), indent=1, default=dict)
print(json.dumps(stats, indent=1, default=dict))
