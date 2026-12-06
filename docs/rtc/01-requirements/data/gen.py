import json
import sys
from collections import Counter, defaultdict

sys.stdout.reconfigure(encoding='utf-8')
sys.path.insert(0, sys.argv[1])
from reqdata import AC, ACCEPTANCE_DATE, ADOPTED, ADOPTION_DATE, DEC_AQ, DEC_STATUS, DECISIONS, DRAFT, FINDINGS, R, REQ_EXT, STUDY_BASELINE_STATUS  # noqa: E402

OUT = sys.argv[2]
VERSION = '0.2.1'
DATE = ADOPTION_DATE
GROUPS = [('FR', 'Functional requirements (RTC-FR)'), ('NFR', 'Non-functional requirements (RTC-NFR)'),
          ('BR', 'Business rules (RTC-BR)'), ('SEC', 'Security requirements (RTC-SEC)'),
          ('PRV', 'Privacy requirements (RTC-PRV)'), ('DEV', 'Browser and device requirements (RTC-DEV), RTC-DEC-10'),
          ('ENC', 'Encryption requirements (RTC-ENC), RTC-DEC-12'), ('ADM', 'Administrative session access (RTC-ADM), RTC-DEC-13'),
          ('CMP', 'Companions and additional participants (RTC-CMP), RTC-DEC-14'),
          ('OUT', 'Connection status and session outcome (RTC-OUT), RTC-DEC-15'),
          ('OPS', 'Budget and operations (RTC-OPS), RTC-DEC-16')]
ADOPTED_GROUPS = ['DEV', 'ENC', 'ADM', 'CMP', 'OUT', 'OPS']
EG = {'DEV': 'EG-01', 'ENC': 'EG-02', 'ADM': 'EG-03', 'CMP': 'EG-04', 'OUT': 'EG-05', 'OPS': 'EG-06'}
GROUP_DEC = {'DEV': 'RTC-DEC-10', 'ENC': 'RTC-DEC-12', 'ADM': 'RTC-DEC-13', 'CMP': 'RTC-DEC-14', 'OUT': 'RTC-DEC-15', 'OPS': 'RTC-DEC-16'}
AC_REV = f'Owner-directed revision v0.2.1 ({ADOPTION_DATE})'


def cell(s):
    return str(s).replace('|', '\\|').replace('\n', ' ')


ACCEPT = (f'**{STUDY_BASELINE_STATUS}** ({ACCEPTANCE_DATE}): the owner accepted RTC-01 v{VERSION} as the common baseline for the RTC-02 and RTC-03 studies. '
          'Not implementation acceptance, association approval, legal approval or production readiness')
REL_ORDER = ['R1', 'R1A', 'R1V', 'R1 (+FUT events)', 'COND', 'FUT', 'STUDY', 'GOV']
PRIO_ORDER = ['M', 'S', 'COND']


def classification(rows, title_rows):
    """Complete release x priority table; every release and priority value in the source appears and totals reconcile."""
    rels = REL_ORDER + sorted({r['rel'] for r in rows} - set(REL_ORDER))
    prios = PRIO_ORDER + sorted({r['prio'] for r in rows} - set(PRIO_ORDER))
    t = Counter((r['rel'], r['prio']) for r in rows)
    out = ['| Release | ' + ' | '.join(prios) + ' | Total |', '|---|' + '---:|' * (len(prios) + 1)]
    for rel in rels:
        n = sum(t[(rel, p)] for p in prios)
        if n:
            out.append(f'| {rel} | ' + ' | '.join(str(t[(rel, p)]) for p in prios) + f' | {n} |')
    total = sum(t.values())
    assert total == len(rows), 'classification does not reconcile'
    out.append('| **Total** | ' + ' | '.join(f"**{sum(t[(x, p)] for x in rels)}**" for p in prios) + f' | **{total}** ({title_rows}) |')
    return out


def wst_short(r):
    return 'Adopted 0.2.1' if r['wst'] == ADOPTED else 'Draft'


def ext(r):
    items = []
    for d in r['decs']:
        aq = DEC_AQ.get(d)
        if aq and aq not in items:
            items.append(aq)
    for e in REQ_EXT.get(r['id'], []):
        if e not in items:
            items.append(e)
    return ', '.join(items) or '—'


active = [r for r in R if not r['change'].startswith('S:')]
superseded = [r for r in R if r['change'].startswith('S:')]
ac_ids = [a[0] for a in AC]
ac_map = defaultdict(list)
for r in active:
    for a in r['acs']:
        ac_map[a].append(r['id'])

LEGEND = [
    '- **Release:** R1A = first RTC release, audio phase; R1V = first release, video phase (same unified engine, audio-first sequence); R1 = first release, both phases; **FUT = future capability, not a first-release requirement**; STUDY = study or RTC-03 activity (a current study or design obligation, not a product feature); GOV = governance constraint; **COND = conditional on a pending decision** (for example E2EE adoption); the priority applies within the condition.',
    '- **Priority:** M must; S should; C could; COND conditional on association/legal approval.',
    '- **Decision status** (approval status of the owner decision behind the row; unchanged in 0.2.1): OPA = owner provisionally approved (study), association approval pending; OAB = owner-approved study baseline; POR = proposed, pending owner review (engineering requirement not covered by a decision); DEF = deferred; EXS = existing approved decision; P-ASSOC / P-LEGAL = pending association / legal; suffix +A association, +L legal.',
    f'- **Wording status** (approval status of the requirement text, separate from the decision): **Adopted 0.2.1** = {ADOPTED}: the owner adopted this text on {ADOPTION_DATE} as **new** wording. It is not the earlier, unavailable wording (evidence gaps EG-01 to EG-06, now resolved by adoption) and is not backdated. **Draft** = {DRAFT}.',
    '- **External approvals:** association (AQ-RTC), legal (LQ-RTC) and financial approvals that still gate the row (register 07). **AQ-RTC-01 (association approval of ANIS-CR-004) gates every row** and is not repeated. Adopting wording does not grant any external approval.',
    '- **Verification:** DR document review; MT manual test matrix; AT automated test (at implementation); PoC proof of concept; LT load test; PE provider evaluation (RTC-03); LR legal review; AR association review; SR pre-launch security review.',
    '- **Change (0.1):** U unchanged from 0.1; R revised; N new; superseded items are listed in §1. **0.2.1:** — unchanged from 0.2.0; R revised wording; C reclassified (release or priority); RC revised and reclassified; N new in 0.2.1.',
    '- All rows depend on ANIS-CR-004 (scope) and are verified at documentation level only: **nothing is implemented or tested.**',
]

# ---------- ANIS-RTC-001 requirements (package file 02) ----------
L = []
L.append(f'# ANIS-RTC-001 — Requirements (Revision {VERSION})\n')
L.append('| Field | Value |\n|---|---|')
L.append(f'| Version | {VERSION} (revises 0.2.0, committed in the development checkpoint `8d5bc7f`; 0.1 archived in `archive/v0.1/`) |')
L.append(f'| Status | **Revision {VERSION} — owner-adopted documentation baseline ({ADOPTION_DATE}).** The owner adopted the wording of the RTC-DEV, ENC, ADM, CMP, OUT and OPS groups (78 rows). **No requirement is approved for implementation.** The RTC scope needs association approval (ANIS-CR-004); legal review and financial authorization remain pending. Rows outside those groups keep draft wording, pending owner acceptance. Not independently reviewed. |')
L.append(f'| Study baseline | {ACCEPT} |')
L.append(f'| Date | {DATE} |')
L.append('| Basis | «ANIS — RTC-01 Consolidated Revision & Owner Decisions» (RTC-DEC-01 to 16, RTC-F01 to F32); «ANIS — RTC-01 v0.2.1 Final Documentation Revision» (owner decisions A and B, corrections C-01 to C-05, X-01, M-01) |')
L.append('| Owner baseline | [ANIS-RTC-Owner-Requirements-Baseline-v1.0.md](ANIS-RTC-Owner-Requirements-Baseline-v1.0.md), generated from the same source |')
L.append('| Language | English draft for review; official version to follow the project Arabic convention after approval |')
L.append('| Generated | From `data/reqdata.py` by `data/gen.py`. Do not edit by hand (DOC-POL-08) |\n')
L.append('## 0. Legend\n')
L.extend(LEGEND)
L.append('')
L.append('### Classification summary (complete, from the source)\n')
L.append(f"Active requirements: **{len(active)}** = {sum(1 for r in active if r['wst'] == ADOPTED)} owner-adopted wordings + {sum(1 for r in active if r['wst'] == DRAFT)} draft wordings. Acceptance criteria: {len(AC)} (separate from requirements). Retired identifiers: {len(superseded)} (not counted as active, not reused).\n")
L.extend(classification(active, 'all active requirements'))
L.append('')
L.append('## 1. Identifier changes (old → new)\n')
L.append('No identifier was renumbered. Eleven 0.1 identifiers are superseded by more specific groups; the old IDs are retired, not reused. Revision 0.2.1 adds RTC-CMP-13, RTC-CMP-14, RTC-OPS-13 and RTC-OPS-14 as new identifiers; no retired identifier is reused.\n')
L.append('| 0.1 ID | Disposition | Replaced by |\n|---|---|---|')
for r in superseded:
    L.append(f"| {r['id']} | Superseded | {r['change'][2:].replace(',', ', ')} |")
L.append('')
for g, title in GROUPS:
    rows = [r for r in active if r['group'] == g]
    L.append(f'## {title}\n')
    L.append('| ID | Description | Source | Release | Prio | Dependencies | Acceptance | Verification | Decision status | Wording status | External approvals | Decision owner | Change (0.1) | 0.2.1 |')
    L.append('|---|---|---|---|---|---|---|---|---|---|---|---|---|---|')
    for r in rows:
        L.append(f"| {r['id']} | {cell(r['desc'])} | {cell(r['src'])} | {r['rel']} | {r['prio']} | {cell(r['deps'])} | {', '.join(r['acs']) or '—'} | {cell(r['verify'])} | {r['status']} | {wst_short(r)} | {ext(r)} | {r['owner']} | {r['change']} | {r['c21']} |")
    L.append('')
L.append('## Acceptance criteria (RTC-AC)\n')
L.append('Acceptance criteria were updated in place; none was renumbered. Quantitative quality, latency, reconnection and revocation targets stay pending measurements (RTC-NFR-05, RTC-NFR-11); no SLA value is adopted.\n')
L.append('| ID | Criterion | Release | Change (0.1) | 0.2.1 | Wording status |\n|---|---|---|---|---|---|')
for a in AC:
    L.append(f"| {a[0]} | {cell(a[1])} | {a[2]} | {a[3]} | {a[4]} | {AC_REV if a[4] == 'R' else 'Draft'} |")
open(f'{OUT}/02-ANIS-RTC-001-Requirements-Draft.md', 'w', encoding='utf-8', newline='\n').write('\n'.join(L) + '\n')

# ---------- ANIS-RTC-004 traceability (package file 05) ----------
T = []
T.append(f'# ANIS-RTC-004 — Requirements Traceability Matrix (Revision {VERSION})\n')
T.append('| Field | Value |\n|---|---|')
T.append(f'| Version | {VERSION} ({DATE}) |')
T.append(f'| Status | Revision {VERSION}, generated with ANIS-RTC-001 {VERSION}. Registering or generating the matrix approves nothing |')
T.append(f'| Study baseline | {ACCEPT} |')
T.append('| Verification status | **Every row: Not verified — documentation only.** The verification column states the intended method, not a result. |')
T.append(f'| Generated from | `data/reqdata.py` by `data/gen.py`, the same source as ANIS-RTC-001 {VERSION} and the Owner Requirements Baseline v1.0, so identifiers and links cannot diverge |\n')
T.append('Methods: DR document review; MT manual test matrix; AT automated test (at implementation); PoC proof of concept; LT load test; PE provider evaluation (RTC-03); LR legal review; AR association review; SR pre-launch security review. External approvals: see the ANIS-RTC-001 legend (AQ-RTC-01 gates every row).\n')
T.append('## 1. Requirement → decision, finding, acceptance, verification\n')
T.append('| Requirement | Release | Prio | Decisions | Findings | Acceptance | Verification method | Wording status | External approvals | Verification status |\n|---|---|---|---|---|---|---|---|---|---|')
for r in active:
    T.append(f"| {r['id']} | {r['rel']} | {r['prio']} | {', '.join(r['decs']) or '—'} | {', '.join(r['finds']) or '—'} | {', '.join(r['acs']) or '—'} | {cell(r['verify'])} | {wst_short(r)} | {ext(r)} | Not verified |")
T.append('\n## 2. Acceptance criterion → requirements\n')
T.append('| Acceptance | Release | 0.2.1 | Requirements |\n|---|---|---|---|')
for a in AC:
    T.append(f"| {a[0]} | {a[2]} | {a[4]} | {', '.join(ac_map[a[0]])} |")
T.append('\n## 3. Owner decision → requirements\n')
T.append('| Decision | Status (Decision Matrix) | Requirements |\n|---|---|---|')
dec_map = defaultdict(list)
for r in R:
    for d in r['decs']:
        dec_map[d].append(r['id'] + (' (superseded)' if r['change'].startswith('S:') else ''))
for d in DECISIONS:
    T.append(f"| {d} | {DEC_STATUS[d]} | {', '.join(dec_map[d]) or '— (see Decision Matrix)'} |")
T.append('\n## 4. Engineering finding → requirements\n')
T.append('| Finding | Requirements | Note |\n|---|---|---|')
f_map = defaultdict(list)
for r in R:
    for f in r['finds']:
        f_map[f].append(r['id'] + (' (superseded)' if r['change'].startswith('S:') else ''))
DOC_ONLY = {'RTC-F05': 'Source verification: visual verification completed — owner accepted (register 06, v0.2.1)',
            'RTC-F27': 'This matrix', 'RTC-F28': 'Pending Approvals Register (07)',
            'RTC-F29': 'RTC-00 Corrections Report §2 and ANIS-CR-004 §13 (work-package mapping)'}
for f in FINDINGS:
    T.append(f"| {f} | {', '.join(f_map[f]) or '—'} | {DOC_ONLY.get(f, '')} |")
open(f'{OUT}/05-Requirements-Traceability-Matrix.md', 'w', encoding='utf-8', newline='\n').write('\n'.join(T) + '\n')

# ---------- ANIS-RTC Owner Requirements Baseline v1.0 ----------
adopted = [r for r in active if r['wst'] == ADOPTED]
B = []
B.append('# ANIS-RTC — Owner Requirements Baseline v1.0\n')
B.append('| Field | Value |\n|---|---|')
B.append('| Document | ANIS-RTC Owner Requirements Baseline v1.0 |')
B.append('| Version | 1.0 |')
B.append(f'| Date | {ADOPTION_DATE} (actual owner adoption date; not backdated) |')
B.append(f'| Status | **Owner-adopted requirements wording — documentation baseline.** Adopted by the owner on {ADOPTION_DATE} in «ANIS — RTC-01 v0.2.1 Final Documentation Revision» (Decision A). **Not approved for implementation.** Not association approval, legal approval, financial authorization or implementation acceptance |')
B.append(f'| Study baseline | {ACCEPT} |')
B.append(f'| Scope | The {len(adopted)} requirements of the groups RTC-DEV, ENC, ADM, CMP, OUT and OPS: the 74 rows adopted by the owner through RTC-DEC-10 and 12 to 16, with the v0.2.1 corrections, and 4 new rows introduced by the same instruction |')
B.append(f'| Companion | [ANIS-RTC-001.md](ANIS-RTC-001.md) {VERSION} (all requirements) and [ANIS-RTC-004-TRACEABILITY.md](ANIS-RTC-004-TRACEABILITY.md) {VERSION} |')
B.append('| Generated | From `data/reqdata.py` by `data/gen.py`, the single requirements source. **Not an independently maintained copy; do not edit by hand** (DOC-POL-08) |\n')
B.append('## 1. What this baseline is\n')
B.append('- The owner adopted the groups RTC-DEV, ENC, ADM, CMP, OUT and OPS by ID range (RTC-DEC-10, 12 to 16). The wording discussed at that time was never available in the project workspace (evidence gaps EG-01 to EG-06).')
B.append(f'- On {ADOPTION_DATE} the owner adopted the 0.2.0 candidate wording, with the corrections listed in ANIS-RTC-001 {VERSION} (column "0.2.1"), as **new** wording. **This is not recovered historical wording, and it is not labelled as previously approved.**')
B.append('- Adopting wording does not change any decision status. The statuses of RTC-DEC-01 to 16 are those of the RTC Decision Matrix and are repeated below for traceability.')
B.append('- Association, legal, technical and financial dependencies stay visible per row and are not resolved by this baseline.\n')
B.append('## 2. Resolution of evidence gaps EG-01 to EG-06\n')
B.append('| Gap | Group | Decision | Rows | Resolution |\n|---|---|---|---:|---|')
for g in ADOPTED_GROUPS:
    rows = [r for r in adopted if r['group'] == g]
    new = [r['id'] for r in rows if r['c21'] == 'N']
    extra = f"; new rows {', '.join(new)}" if new else ''
    B.append(f"| {EG[g]} | RTC-{g} | {GROUP_DEC[g]} | {len(rows)} | Resolved by owner adoption of new v0.2.1 wording on {ADOPTION_DATE}{extra}. Historical wording not recovered and not reconstructed |")
B.append('')
B.append('## 3. Adopted requirements\n')
for g, title in GROUPS:
    if g not in ADOPTED_GROUPS:
        continue
    rows = [r for r in adopted if r['group'] == g]
    d = GROUP_DEC[g]
    B.append(f'### {title}\n')
    B.append(f'Owner decision: **{d}** — {DEC_STATUS[d]}.\n')
    B.append('| ID | Adopted wording | Release | Prio | Acceptance | Verification | External approvals | Dependencies | 0.2.1 |\n|---|---|---|---|---|---|---|---|---|')
    for r in rows:
        B.append(f"| {r['id']} | {cell(r['desc'])} | {r['rel']} | {r['prio']} | {', '.join(r['acs']) or '—'} | {cell(r['verify'])} | {ext(r)} | {cell(r['deps'])} | {r['c21']} |")
    B.append('')
B.append('## 4. Acceptance criteria referenced by the adopted requirements\n')
B.append('| ID | Criterion | Release | Wording status | Adopted requirements |\n|---|---|---|---|---|')
for a in AC:
    refs = [x for x in ac_map[a[0]] if any(x == r['id'] for r in adopted)]
    if refs:
        B.append(f"| {a[0]} | {cell(a[1])} | {a[2]} | {AC_REV if a[4] == 'R' else 'Draft'} | {', '.join(refs)} |")
B.append('')
B.append('## 5. Counts\n')
cc = Counter(r['c21'] for r in adopted)
B.append('| Item | Count |\n|---|---:|')
B.append(f'| Adopted rows (74 earlier candidate rows + 4 new) | {len(adopted)} |')
for k, label in [('—', 'Adopted unchanged from the 0.2.0 candidate wording'), ('R', 'Adopted with revised wording'), ('C', 'Reclassified'),
                 ('RC', 'Revised and reclassified'), ('N', 'New in v0.2.1')]:
    B.append(f'| {label} | {cc.get(k, 0)} |')
B.append('\n**Classification of the adopted rows** (every release and priority value present; replaces the earlier single "R1 rows" count, which omitted the other classes):\n')
B.extend(classification(adopted, 'adopted rows'))
B.append('\n**Classification of all active requirements** (adopted and draft wording):\n')
B.extend(classification(active, 'all active requirements'))
B.append(f"\nReconciliation: {len(adopted)} owner-adopted + {sum(1 for r in active if r['wst'] == DRAFT)} draft = {len(active)} active requirements; {len(AC)} acceptance criteria and {len(superseded)} retired identifiers are counted separately.")
B.append('\nDecision → requirement mapping for all requirements: ANIS-RTC-004 §3.')
open(f'{OUT}/ANIS-RTC-Owner-Requirements-Baseline-v1.0.md', 'w', encoding='utf-8', newline='\n').write('\n'.join(B) + '\n')

# ---------- stats for validation ----------
stats = {
    'active_by_group': Counter(r['group'] for r in active),
    'active_by_release': Counter(r['rel'] for r in active),
    'active_by_priority': Counter(r['prio'] for r in active),
    'adopted_by_release': Counter(r['rel'] for r in adopted),
    'change': Counter(('S' if r['change'].startswith('S:') else r['change']) for r in R),
    'c21_active': Counter(r['c21'] for r in active),
    'c21_ids': {k: [r['id'] for r in active if r['c21'] == k] for k in ('R', 'C', 'RC', 'N')},
    'ac_c21_revised': [a[0] for a in AC if a[4] == 'R'],
    'active_total': len(active), 'superseded': len(superseded), 'ac_total': len(AC),
    'wording_adopted': len(adopted), 'wording_draft': sum(1 for r in active if r['wst'] == DRAFT),
    'candidate_wording_remaining': sum(1 for r in active if r['cw'] and r['wst'] != ADOPTED),
    'ac_unreferenced': [a for a in ac_ids if not ac_map[a]],
    'ac_unknown_refs': sorted({a for r in active for a in r['acs'] if a not in ac_ids}),
    'decisions_without_req': [d for d in DECISIONS if not dec_map[d]],
    'unknown_decision_refs': sorted({d for r in R for d in r['decs'] if d not in DECISIONS}),
    'unknown_finding_refs': sorted({f for r in R for f in r['finds'] if f not in FINDINGS}),
    'findings_without_req': [f for f in FINDINGS if not f_map[f] and f not in DOC_ONLY],
    'fut_with_M_prio': [r['id'] for r in active if r['rel'] == 'FUT' and r['prio'] == 'M'],
    'por_in_r1_M': [r['id'] for r in active if r['rel'].startswith('R1') and r['prio'] == 'M' and r['status'] == 'POR' and r['group'] in ADOPTED_GROUPS],
    'r1_without_ac': [r['id'] for r in active if r['rel'].startswith('R1') and not r['acs']],
    'r1_M_without_verification': [r['id'] for r in active if r['rel'].startswith('R1') and r['prio'] == 'M' and not r['acs'] and r['verify'] in ('', '—')],
    'r1_without_ac_needing_test': [r['id'] for r in active if r['rel'].startswith('R1') and not r['acs'] and any(m in r['verify'].split('(')[0] for m in ('AT', 'MT', 'PoC', 'LT'))],
    'ids_unique': len({r['id'] for r in R}) == len(R),
    'adopted_without_decision': [r['id'] for r in adopted if not r['decs']],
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
