# ANIS-RTC-004 — Requirements Traceability Matrix (Revision 0.2.2)

| Field | Value |
|---|---|
| Version | 0.2.2 (2026-12-07) |
| Status | Revision 0.2.2, generated with ANIS-RTC-001 0.2.2. Registering or generating the matrix approves nothing |
| Study baseline | **Owner Accepted — Study Baseline** (2026-12-06): the owner accepted RTC-01 v0.2.1 as the common baseline for the RTC-02 and RTC-03 studies. Revision 0.2.2 (2026-12-07) synchronizes that baseline with the owner decision RTC-DEC-07 revision of 2026-12-06 (controlled session extension) and changes nothing else; the owner has not separately accepted the regenerated documents. Not implementation acceptance, association approval, legal approval or production readiness |
| Verification status | **Every row: Not verified — documentation only.** The verification column states the intended method, not a result. Evidence from the isolated RTC-04 proof of concept is experiment evidence with synthetic data; it does not change this column (see `../04-proof-of-concept/RTC-04-TEST-MATRIX.md`) |
| Generated from | `data/reqdata.py` by `data/gen.py`, the same source as ANIS-RTC-001 0.2.2 and the Owner Requirements Baseline v1.1, so identifiers and links cannot diverge |

Methods: DR document review; MT manual test matrix; AT automated test (at implementation); PoC proof of concept; LT load test; PE provider evaluation (RTC-03); LR legal review; AR association review; SR pre-launch security review. External approvals: see the ANIS-RTC-001 legend (AQ-RTC-01 gates every row).

## 1. Requirement → decision, finding, acceptance, verification

| Requirement | Release | Prio | Decisions | Findings | Acceptance | Verification method | Wording status | External approvals | Verification status |
|---|---|---|---|---|---|---|---|---|---|
| RTC-FR-01 | R1A | M | RTC-DEC-02 | RTC-F09 | RTC-AC-01 | MT; PoC | Draft | AQ-RTC-03 | Not verified |
| RTC-FR-02 | R1V | M | RTC-DEC-02 | RTC-F09 | RTC-AC-01 | MT; PoC | Draft | AQ-RTC-03 | Not verified |
| RTC-FR-04 | R1 | M | — | — | RTC-AC-01, RTC-AC-12 | MT | Draft | — | Not verified |
| RTC-FR-05 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-03 | MT; AT | Draft | AQ-RTC-04 | Not verified |
| RTC-FR-06 | R1 | M | RTC-DEC-02 | RTC-F20, RTC-F21 | RTC-AC-12 | MT; AT | Draft | AQ-RTC-03 | Not verified |
| RTC-FR-07 | R1 | M | — | RTC-F01, RTC-F31, RTC-F32 | RTC-AC-04, RTC-AC-14, RTC-AC-15 | AT; PoC | Draft | — | Not verified |
| RTC-FR-08 | R1 | M | RTC-DEC-07 | — | RTC-AC-02, RTC-AC-03 | AT; MT | Draft | AQ-RTC-04 | Not verified |
| RTC-FR-09 | R1 | M | RTC-DEC-07 | RTC-F10, RTC-F11 | RTC-AC-06 | PE; PoC; MT | Draft | AQ-RTC-04 | Not verified |
| RTC-FR-10 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-03, RTC-AC-21 | AT; PoC | Draft | AQ-RTC-04 | Not verified |
| RTC-FR-11 | R1 | M | RTC-DEC-07, RTC-DEC-08 | RTC-F01 | RTC-AC-04 | AT; PoC | Draft | AQ-RTC-04, AQ-RTC-06 | Not verified |
| RTC-FR-12 | R1 | M | RTC-DEC-07, RTC-DEC-08 | RTC-F08, RTC-F11 | RTC-AC-04, RTC-AC-19 | PE; PoC; AT | Draft | AQ-RTC-04, AQ-RTC-06 | Not verified |
| RTC-FR-13 | R1 | M | RTC-DEC-08 | RTC-F15 | RTC-AC-07, RTC-AC-19 | AT; MT | Draft | AQ-RTC-06 | Not verified |
| RTC-FR-15 | FUT | COND | RTC-DEC-03, RTC-DEC-04 | RTC-F12 | RTC-AC-11 | DR (extensibility only) | Draft | AQ-RTC-11, LQ-RTC-02 | Not verified |
| RTC-FR-16 | FUT | COND | RTC-DEC-05, RTC-DEC-06 | RTC-F12, RTC-F26 | RTC-AC-11 | DR | Draft | AQ-RTC-11, AQ-RTC-12, LQ-RTC-03 | Not verified |
| RTC-FR-17 | R1 | S | — | RTC-F22 | RTC-AC-17 | MT; PoC | Draft | — | Not verified |
| RTC-FR-18 | R1 | M | RTC-DEC-02 | RTC-F20, RTC-F21 | RTC-AC-12 | AT; MT | Draft | AQ-RTC-03 | Not verified |
| RTC-FR-19 | R1 | M | RTC-DEC-07 | — | RTC-AC-03, RTC-AC-21 | MT; AT | Draft | AQ-RTC-04 | Not verified |
| RTC-FR-20 | R1 | M | — | RTC-F19 | RTC-AC-13 | AT; PoC | Draft | — | Not verified |
| RTC-FR-21 | R1 | M | RTC-DEC-01 | — | RTC-AC-07 | AT; DR | Draft | AQ-RTC-02 | Not verified |
| RTC-NFR-04 | R1 | M | RTC-DEC-11 | RTC-F04 | RTC-AC-08 | DR | Draft | — | Not verified |
| RTC-NFR-05 | R1 | M | — | RTC-F08 | RTC-AC-04 | PoC; LT | Draft | — | Not verified |
| RTC-NFR-06 | STUDY | M | RTC-DEC-16 | RTC-F03, RTC-F23 | RTC-AC-10 | LT; PE | Draft | AQ-RTC-10 | Not verified |
| RTC-NFR-08 | R1 | M | RTC-DEC-08 | — | RTC-AC-19 | MT | Draft | AQ-RTC-06 | Not verified |
| RTC-NFR-09 | R1 | M | — | RTC-F13 | RTC-AC-05 | AT; PoC | Draft | — | Not verified |
| RTC-NFR-10 | STUDY | S | RTC-DEC-11 | RTC-F09 | — | DR; PE | Draft | — | Not verified |
| RTC-NFR-11 | R1 | M | — | RTC-F22 | RTC-AC-17 | PoC; LT; MT | Draft | — | Not verified |
| RTC-NFR-12 | STUDY | S | RTC-DEC-16 | RTC-F23 | — | DR | Draft | AQ-RTC-10 | Not verified |
| RTC-NFR-13 | R1 | M | RTC-DEC-07 | — | RTC-AC-03, RTC-AC-21 | AT | Draft | AQ-RTC-04 | Not verified |
| RTC-BR-01 | R1 | M | RTC-DEC-07 | RTC-F07, RTC-F10 | RTC-AC-02, RTC-AC-03 | AT | Draft | AQ-RTC-04 | Not verified |
| RTC-BR-02 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-03 | AT; MT | Draft | AQ-RTC-04 | Not verified |
| RTC-BR-03 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-03, RTC-AC-21 | AT | Draft | AQ-RTC-04 | Not verified |
| RTC-BR-04 | R1 | M | RTC-DEC-01, RTC-DEC-08 | — | RTC-AC-07 | AT | Draft | AQ-RTC-02, AQ-RTC-06 | Not verified |
| RTC-BR-05 | R1 | M | — | — | RTC-AC-02 | AT | Draft | ASSOC (CNF-DEV-03) | Not verified |
| RTC-BR-07 | R1 | M | RTC-DEC-08 | — | RTC-AC-19 | MT | Draft | AQ-RTC-06 | Not verified |
| RTC-BR-08 | R1 | S | RTC-DEC-02 | RTC-F17 | — | DR; AR | Draft | AQ-RTC-03, AQ-RTC-05 | Not verified |
| RTC-BR-09 | R1 | M | RTC-DEC-13 | — | RTC-AC-20 | AT; MT | Draft | AQ-RTC-07 | Not verified |
| RTC-BR-10 | R1 | M | — | RTC-F07 | RTC-AC-04 | AT | Draft | — | Not verified |
| RTC-BR-11 | R1 | M | RTC-DEC-08 | RTC-F15 | RTC-AC-07 | DR | Draft | AQ-RTC-06 | Not verified |
| RTC-SEC-01 | R1 | M | — | — | RTC-AC-02 | AT | Draft | — | Not verified |
| RTC-SEC-02 | R1 | M | — | RTC-F02, RTC-F20, RTC-F32 | RTC-AC-02, RTC-AC-12 | AT; PE | Draft | — | Not verified |
| RTC-SEC-03 | R1 | M | — | RTC-F02 | RTC-AC-06 | AT | Draft | — | Not verified |
| RTC-SEC-04 | R1 | M | — | RTC-F02, RTC-F11 | RTC-AC-04 | AT; PoC | Draft | — | Not verified |
| RTC-SEC-05 | R1 | M | — | RTC-F01, RTC-F13 | RTC-AC-04, RTC-AC-05 | AT; PoC | Draft | — | Not verified |
| RTC-SEC-06 | R1 | M | — | RTC-F01, RTC-F13 | RTC-AC-05 | AT | Draft | — | Not verified |
| RTC-SEC-07 | R1 | M | RTC-DEC-15 | RTC-F25, RTC-F32 | RTC-AC-14 | AT | Draft | AQ-RTC-09 | Not verified |
| RTC-SEC-11 | R1 (+FUT events) | M | RTC-DEC-04, RTC-DEC-05, RTC-DEC-08, RTC-DEC-13 | — | RTC-AC-08 | AT | Draft | AQ-RTC-11, AQ-RTC-06, AQ-RTC-07 | Not verified |
| RTC-SEC-12 | R1 | M | — | RTC-F24 | RTC-AC-16 | AT | Draft | — | Not verified |
| RTC-SEC-13 | R1 | M | — | RTC-F31 | RTC-AC-15 | AT; DR | Draft | — | Not verified |
| RTC-SEC-14 | R1 | M | RTC-DEC-02 | RTC-F20 | RTC-AC-12 | AT; PE | Draft | AQ-RTC-03 | Not verified |
| RTC-SEC-15 | R1 | M | — | RTC-F32 | RTC-AC-14 | AT | Draft | — | Not verified |
| RTC-PRV-01 | R1 | M | — | RTC-F16 | RTC-AC-08 | DR; LR | Draft | LQ-RTC-05 | Not verified |
| RTC-PRV-02 | STUDY | M | RTC-DEC-09 | — | — | LR; PE | Draft | LQ-RTC-01 | Not verified |
| RTC-PRV-04 | FUT | COND | RTC-DEC-04 | RTC-F18 | RTC-AC-11 | LR; AT (future) | Draft | AQ-RTC-11, LQ-RTC-02 | Not verified |
| RTC-PRV-05 | FUT | COND | RTC-DEC-05 | — | RTC-AC-11 | LR; AT (future) | Draft | AQ-RTC-11, LQ-RTC-02 | Not verified |
| RTC-PRV-06 | FUT | COND | RTC-DEC-06 | RTC-F26 | RTC-AC-11 | LR; AT (future) | Draft | AQ-RTC-12, LQ-RTC-03 | Not verified |
| RTC-PRV-07 | R1 | S | RTC-DEC-15 | — | RTC-AC-18 | DR | Draft | AQ-RTC-09, LQ-RTC-05 | Not verified |
| RTC-PRV-08 | R1 | M | — | — | — | LR | Draft | LQ-RTC-04 | Not verified |
| RTC-DEV-01 | R1 | M | RTC-DEC-10 | — | RTC-AC-01 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-02 | R1 | M | RTC-DEC-10 | — | RTC-AC-01 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-03 | R1 | M | RTC-DEC-10 | — | RTC-AC-01 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-04 | R1 | M | RTC-DEC-10 | — | RTC-AC-12 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-05 | R1 | M | RTC-DEC-10 | — | RTC-AC-12 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-06 | R1 | M | RTC-DEC-10 | RTC-F21 | RTC-AC-12 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-07 | R1 | M | RTC-DEC-10 | — | RTC-AC-01 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-08 | R1 | M | RTC-DEC-10 | — | RTC-AC-06 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-09 | R1 | M | RTC-DEC-10 | — | RTC-AC-06 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-10 | R1 | M | RTC-DEC-10 | RTC-F11 | RTC-AC-06 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-11 | R1 | M | RTC-DEC-10 | RTC-F30 | RTC-AC-09 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-DEV-12 | R1 | M | RTC-DEC-10 | RTC-F30 | RTC-AC-09 | MT | Adopted 0.2.1 | — | Not verified |
| RTC-ENC-01 | R1 | M | RTC-DEC-12 | RTC-F06 | RTC-AC-08 | AT; DR | Adopted 0.2.1 | — | Not verified |
| RTC-ENC-02 | R1 | M | RTC-DEC-12 | RTC-F06 | RTC-AC-08 | AT; PE | Adopted 0.2.1 | — | Not verified |
| RTC-ENC-03 | R1 | M | RTC-DEC-12 | RTC-F06 | RTC-AC-08 | DR (documentation); MT (UI text review) | Adopted 0.2.1 | — | Not verified |
| RTC-ENC-04 | STUDY | S | RTC-DEC-12 | RTC-F06 | — | PE; DR; LR | Adopted 0.2.1 | LQ-RTC-06 | Not verified |
| RTC-ENC-05 | COND | M | RTC-DEC-12 | RTC-F06 | RTC-AC-08 | DR; AT (runtime downgrade and failure tests, if E2EE is adopted) | Adopted 0.2.1 | LQ-RTC-06 | Not verified |
| RTC-ENC-06 | STUDY | S | RTC-DEC-12 | RTC-F06 | — | PE; DR | Adopted 0.2.1 | — | Not verified |
| RTC-ENC-07 | FUT | COND | RTC-DEC-12 | RTC-F06 | RTC-AC-11 | AT; DR | Adopted 0.2.1 | — | Not verified |
| RTC-ENC-08 | R1 | M | RTC-DEC-12 | RTC-F06 | RTC-AC-08 | AT; DR | Adopted 0.2.1 | — | Not verified |
| RTC-ENC-09 | STUDY | S | RTC-DEC-12 | RTC-F06 | — | PE; DR | Adopted 0.2.1 | — | Not verified |
| RTC-ENC-10 | STUDY | S | RTC-DEC-12 | RTC-F06 | — | PE; DR | Adopted 0.2.1 | LQ-RTC-06 | Not verified |
| RTC-ENC-11 | STUDY | S | RTC-DEC-12 | RTC-F06 | — | PE; DR | Adopted 0.2.1 | LQ-RTC-06 | Not verified |
| RTC-ENC-12 | R1 | M | RTC-DEC-12 | RTC-F06 | RTC-AC-08 | DR; SR (pre-launch) | Adopted 0.2.1 | LQ-RTC-06 | Not verified |
| RTC-ADM-01 | R1 | M | RTC-DEC-13 | — | RTC-AC-20 | AT | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-02 | R1 | M | RTC-DEC-13 | — | RTC-AC-20 | AT | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-03 | R1 | M | RTC-DEC-13 | RTC-F14 | RTC-AC-20 | AT | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-04 | FUT | COND | RTC-DEC-13 | RTC-F14 | — | DR | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-05 | FUT | COND | RTC-DEC-13 | — | — | DR | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-06 | FUT | COND | RTC-DEC-13 | RTC-F14 | — | DR | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-07 | FUT | COND | RTC-DEC-13 | — | — | DR | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-08 | FUT | COND | RTC-DEC-13 | — | — | DR | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-09 | FUT | COND | RTC-DEC-13 | — | — | DR | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-10 | FUT | COND | RTC-DEC-13 | — | — | DR | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-11 | R1 (+FUT events) | M | RTC-DEC-13 | — | RTC-AC-20 | AT | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-12 | R1 | M | RTC-DEC-13 | — | RTC-AC-20 | AT | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-13 | R1 | M | RTC-DEC-13 | — | RTC-AC-20 | AT | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-ADM-14 | GOV | COND | RTC-DEC-13 | — | — | DR | Adopted 0.2.1 | AQ-RTC-07 | Not verified |
| RTC-CMP-01 | R1 | M | RTC-DEC-14 | RTC-F14 | RTC-AC-02, RTC-AC-13 | AT | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-02 | R1 | M | RTC-DEC-14 | RTC-F19 | RTC-AC-02, RTC-AC-13 | AT | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-03 | R1 | M | RTC-DEC-14 | — | RTC-AC-02, RTC-AC-13 | PE; PoC; AT | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-04 | R1 | M | RTC-DEC-14 | — | RTC-AC-02, RTC-AC-13 | AT | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-05 | STUDY | M | RTC-DEC-14 | — | — | DR; PE | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-06 | FUT | COND | RTC-DEC-14 | — | — | DR | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-07 | FUT | COND | RTC-DEC-14 | — | — | DR | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-08 | FUT | COND | RTC-DEC-14 | — | — | DR | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-09 | FUT | COND | RTC-DEC-14 | — | — | DR | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-10 | R1 | M | RTC-DEC-14 | — | — | DR; AR | Adopted 0.2.1 | AQ-RTC-08, LQ-RTC-04 | Not verified |
| RTC-CMP-11 | FUT | COND | RTC-DEC-14 | RTC-F14 | — | DR | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-12 | GOV | COND | RTC-DEC-14 | — | — | DR | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-13 | R1 | M | RTC-DEC-14 | RTC-F02 | RTC-AC-02, RTC-AC-13 | AT | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-CMP-14 | R1 | M | RTC-DEC-14 | RTC-F19 | RTC-AC-13 | AT; PoC | Adopted 0.2.1 | AQ-RTC-08 | Not verified |
| RTC-OUT-01 | R1 | M | RTC-DEC-15 | — | RTC-AC-18 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-02 | R1 | M | RTC-DEC-15 | — | RTC-AC-18 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-03 | R1 | M | RTC-DEC-15 | — | RTC-AC-18 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-04 | R1 | M | RTC-DEC-15 | — | RTC-AC-18 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-05 | R1 | M | RTC-DEC-15 | — | RTC-AC-18 | AT; PE | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-06 | R1 | M | RTC-DEC-15 | — | RTC-AC-18 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-07 | R1 | M | RTC-DEC-15 | RTC-F25 | RTC-AC-18 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-08 | R1 | M | RTC-DEC-15 | — | RTC-AC-18 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-09 | R1 | M | RTC-DEC-15 | — | RTC-AC-18 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-10 | R1 | M | RTC-DEC-15 | — | RTC-AC-18, RTC-AC-20 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-11 | R1 | M | RTC-DEC-15 | — | RTC-AC-18 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OUT-12 | R1 | M | RTC-DEC-15 | — | RTC-AC-18 | AT | Adopted 0.2.1 | AQ-RTC-09 | Not verified |
| RTC-OPS-01 | GOV | M | RTC-DEC-16 | — | — | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-02 | STUDY | M | RTC-DEC-16 | — | — | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-03 | STUDY | M | RTC-DEC-16 | — | — | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-04 | STUDY | M | RTC-DEC-16 | — | — | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-05 | STUDY | M | RTC-DEC-16 | — | — | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-06 | STUDY | M | RTC-DEC-16 | — | — | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-07 | GOV | M | RTC-DEC-16 | — | — | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-08 | R1 | M | RTC-DEC-16 | — | RTC-AC-19 | MT | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-09 | R1 | M | RTC-DEC-16 | — | RTC-AC-19 | MT | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-10 | STUDY | M | RTC-DEC-16 | RTC-F23 | RTC-AC-10 | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-11 | GOV | M | RTC-DEC-16 | — | — | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-12 | GOV | M | RTC-DEC-16 | — | — | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-13 | STUDY | M | RTC-DEC-16 | — | — | DR; PE | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-OPS-14 | STUDY | M | RTC-DEC-16 | — | — | DR | Adopted 0.2.1 | AQ-RTC-10 | Not verified |
| RTC-EXT-01 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-08) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-02 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-01, EXT-02) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-03 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-02, EXT-03, EXT-04) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-04 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-04, EXT-09) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-05 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-09, EXT-10) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-06 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; MT; PoC (EXT-07) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-07 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT (booking-engine integration); PoC with synthetic fixtures only (EXT-11) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-08 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-12, EXT-14) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-09 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-12, EXT-13, EXT-18) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-10 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | DR; AT (the PoC contains no charging function) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-11 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-16, WD-09) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-12 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-05, EXT-14, EXT-15, EXT-17, EXT-18) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-13 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-06, EXT-10, WD-07); production database verification pending | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |
| RTC-EXT-14 | R1 | M | RTC-DEC-07 | RTC-F10 | RTC-AC-21 | AT; PoC (EXT-19) | Owner rule (DEC-07 rev.) | AQ-RTC-04 | Not verified |

## 2. Acceptance criterion → requirements

| Acceptance | Release | 0.2.1 | 0.2.2 | Requirements |
|---|---|---|---|---|
| RTC-AC-01 | R1 | R | — | RTC-FR-01, RTC-FR-02, RTC-FR-04, RTC-DEV-01, RTC-DEV-02, RTC-DEV-03, RTC-DEV-07 |
| RTC-AC-02 | R1 | R | — | RTC-FR-08, RTC-BR-01, RTC-BR-05, RTC-SEC-01, RTC-SEC-02, RTC-CMP-01, RTC-CMP-02, RTC-CMP-03, RTC-CMP-04, RTC-CMP-13 |
| RTC-AC-03 | R1 | — | R | RTC-FR-05, RTC-FR-08, RTC-FR-10, RTC-FR-19, RTC-NFR-13, RTC-BR-01, RTC-BR-02, RTC-BR-03 |
| RTC-AC-04 | R1 | — | — | RTC-FR-07, RTC-FR-11, RTC-FR-12, RTC-NFR-05, RTC-BR-10, RTC-SEC-04, RTC-SEC-05 |
| RTC-AC-05 | R1 | — | — | RTC-NFR-09, RTC-SEC-05, RTC-SEC-06 |
| RTC-AC-06 | R1 | R | R | RTC-FR-09, RTC-SEC-03, RTC-DEV-08, RTC-DEV-09, RTC-DEV-10 |
| RTC-AC-07 | R1 | — | — | RTC-FR-13, RTC-FR-21, RTC-BR-04, RTC-BR-11 |
| RTC-AC-08 | R1 | R | — | RTC-NFR-04, RTC-SEC-11, RTC-PRV-01, RTC-ENC-01, RTC-ENC-02, RTC-ENC-03, RTC-ENC-05, RTC-ENC-08, RTC-ENC-12 |
| RTC-AC-09 | R1 | — | — | RTC-DEV-11, RTC-DEV-12 |
| RTC-AC-10 | STUDY | — | — | RTC-NFR-06, RTC-OPS-10 |
| RTC-AC-11 | FUT | — | — | RTC-FR-15, RTC-FR-16, RTC-PRV-04, RTC-PRV-05, RTC-PRV-06, RTC-ENC-07 |
| RTC-AC-12 | R1 | — | — | RTC-FR-04, RTC-FR-06, RTC-FR-18, RTC-SEC-02, RTC-SEC-14, RTC-DEV-04, RTC-DEV-05, RTC-DEV-06 |
| RTC-AC-13 | R1 | R | — | RTC-FR-20, RTC-CMP-01, RTC-CMP-02, RTC-CMP-03, RTC-CMP-04, RTC-CMP-13, RTC-CMP-14 |
| RTC-AC-14 | R1 | — | — | RTC-FR-07, RTC-SEC-07, RTC-SEC-15 |
| RTC-AC-15 | R1 | — | — | RTC-FR-07, RTC-SEC-13 |
| RTC-AC-16 | R1 | — | — | RTC-SEC-12 |
| RTC-AC-17 | R1 | — | — | RTC-FR-17, RTC-NFR-11 |
| RTC-AC-18 | R1 | R | — | RTC-PRV-07, RTC-OUT-01, RTC-OUT-02, RTC-OUT-03, RTC-OUT-04, RTC-OUT-05, RTC-OUT-06, RTC-OUT-07, RTC-OUT-08, RTC-OUT-09, RTC-OUT-10, RTC-OUT-11, RTC-OUT-12 |
| RTC-AC-19 | R1 | R | — | RTC-FR-12, RTC-FR-13, RTC-NFR-08, RTC-BR-07, RTC-OPS-08, RTC-OPS-09 |
| RTC-AC-20 | R1 | R | — | RTC-BR-09, RTC-ADM-01, RTC-ADM-02, RTC-ADM-03, RTC-ADM-11, RTC-ADM-12, RTC-ADM-13, RTC-OUT-10 |
| RTC-AC-21 | R1 | — | N | RTC-FR-10, RTC-FR-19, RTC-NFR-13, RTC-BR-03, RTC-EXT-01, RTC-EXT-02, RTC-EXT-03, RTC-EXT-04, RTC-EXT-05, RTC-EXT-06, RTC-EXT-07, RTC-EXT-08, RTC-EXT-09, RTC-EXT-10, RTC-EXT-11, RTC-EXT-12, RTC-EXT-13, RTC-EXT-14 |

## 3. Owner decision → requirements

| Decision | Status (Decision Matrix) | Requirements |
|---|---|---|
| RTC-DEC-01 | Provisionally approved | RTC-FR-21, RTC-BR-04 |
| RTC-DEC-02 | Provisionally approved | RTC-FR-01, RTC-FR-02, RTC-FR-06, RTC-FR-18, RTC-BR-08, RTC-SEC-14 |
| RTC-DEC-03 | Provisionally approved | RTC-FR-15 |
| RTC-DEC-04 | Provisionally approved (future recording) | RTC-FR-15, RTC-SEC-11, RTC-PRV-04 |
| RTC-DEC-05 | Provisionally approved | RTC-FR-16, RTC-SEC-11, RTC-PRV-05 |
| RTC-DEC-06 | Provisionally approved | RTC-FR-16, RTC-PRV-06 |
| RTC-DEC-07 | Provisionally approved; controlled extension policy owner-approved (revision of 2026-12-06) | RTC-FR-05, RTC-FR-08, RTC-FR-09, RTC-FR-10, RTC-FR-11, RTC-FR-12, RTC-FR-19, RTC-NFR-13, RTC-BR-01, RTC-BR-02, RTC-BR-03, RTC-EXT-01, RTC-EXT-02, RTC-EXT-03, RTC-EXT-04, RTC-EXT-05, RTC-EXT-06, RTC-EXT-07, RTC-EXT-08, RTC-EXT-09, RTC-EXT-10, RTC-EXT-11, RTC-EXT-12, RTC-EXT-13, RTC-EXT-14 |
| RTC-DEC-08 | Provisionally approved | RTC-FR-11, RTC-FR-12, RTC-FR-13, RTC-NFR-08, RTC-BR-04, RTC-BR-07, RTC-BR-11, RTC-SEC-11 |
| RTC-DEC-09 | Deferred (legal) | RTC-PRV-02 |
| RTC-DEC-10 | Owner approved | RTC-NFR-01 (superseded), RTC-NFR-02 (superseded), RTC-NFR-03 (superseded), RTC-DEV-01, RTC-DEV-02, RTC-DEV-03, RTC-DEV-04, RTC-DEV-05, RTC-DEV-06, RTC-DEV-07, RTC-DEV-08, RTC-DEV-09, RTC-DEV-10, RTC-DEV-11, RTC-DEV-12 |
| RTC-DEC-11 | Partially deferred | RTC-NFR-04, RTC-NFR-10 |
| RTC-DEC-12 | Security baseline approved; E2EE deferred | RTC-SEC-08 (superseded), RTC-SEC-09 (superseded), RTC-SEC-10 (superseded), RTC-ENC-01, RTC-ENC-02, RTC-ENC-03, RTC-ENC-04, RTC-ENC-05, RTC-ENC-06, RTC-ENC-07, RTC-ENC-08, RTC-ENC-09, RTC-ENC-10, RTC-ENC-11, RTC-ENC-12 |
| RTC-DEC-13 | Provisionally approved | RTC-BR-09, RTC-SEC-11, RTC-PRV-03 (superseded), RTC-ADM-01, RTC-ADM-02, RTC-ADM-03, RTC-ADM-04, RTC-ADM-05, RTC-ADM-06, RTC-ADM-07, RTC-ADM-08, RTC-ADM-09, RTC-ADM-10, RTC-ADM-11, RTC-ADM-12, RTC-ADM-13, RTC-ADM-14 |
| RTC-DEC-14 | Provisionally approved | RTC-FR-03 (superseded), RTC-CMP-01, RTC-CMP-02, RTC-CMP-03, RTC-CMP-04, RTC-CMP-05, RTC-CMP-06, RTC-CMP-07, RTC-CMP-08, RTC-CMP-09, RTC-CMP-10, RTC-CMP-11, RTC-CMP-12, RTC-CMP-13, RTC-CMP-14 |
| RTC-DEC-15 | Owner approved; association confirmation pending | RTC-FR-14 (superseded), RTC-BR-06 (superseded), RTC-SEC-07, RTC-PRV-07, RTC-OUT-01, RTC-OUT-02, RTC-OUT-03, RTC-OUT-04, RTC-OUT-05, RTC-OUT-06, RTC-OUT-07, RTC-OUT-08, RTC-OUT-09, RTC-OUT-10, RTC-OUT-11, RTC-OUT-12 |
| RTC-DEC-16 | Owner approved; association budget pending | RTC-NFR-06, RTC-NFR-07 (superseded), RTC-NFR-12, RTC-OPS-01, RTC-OPS-02, RTC-OPS-03, RTC-OPS-04, RTC-OPS-05, RTC-OPS-06, RTC-OPS-07, RTC-OPS-08, RTC-OPS-09, RTC-OPS-10, RTC-OPS-11, RTC-OPS-12, RTC-OPS-13, RTC-OPS-14 |

## 4. Engineering finding → requirements

| Finding | Requirements | Note |
|---|---|---|
| RTC-F01 | RTC-FR-07, RTC-FR-11, RTC-SEC-05, RTC-SEC-06 |  |
| RTC-F02 | RTC-SEC-02, RTC-SEC-03, RTC-SEC-04, RTC-CMP-13 |  |
| RTC-F03 | RTC-NFR-06 |  |
| RTC-F04 | RTC-NFR-04 |  |
| RTC-F05 | — | Source verification: visual verification completed — owner accepted (register 06, v0.2.1) |
| RTC-F06 | RTC-SEC-08 (superseded), RTC-SEC-09 (superseded), RTC-SEC-10 (superseded), RTC-ENC-01, RTC-ENC-02, RTC-ENC-03, RTC-ENC-04, RTC-ENC-05, RTC-ENC-06, RTC-ENC-07, RTC-ENC-08, RTC-ENC-09, RTC-ENC-10, RTC-ENC-11, RTC-ENC-12 |  |
| RTC-F07 | RTC-BR-01, RTC-BR-10 |  |
| RTC-F08 | RTC-FR-12, RTC-NFR-05 |  |
| RTC-F09 | RTC-FR-01, RTC-FR-02, RTC-NFR-10 |  |
| RTC-F10 | RTC-FR-05, RTC-FR-09, RTC-FR-10, RTC-BR-01, RTC-BR-02, RTC-BR-03, RTC-EXT-01, RTC-EXT-02, RTC-EXT-03, RTC-EXT-04, RTC-EXT-05, RTC-EXT-06, RTC-EXT-07, RTC-EXT-08, RTC-EXT-09, RTC-EXT-10, RTC-EXT-11, RTC-EXT-12, RTC-EXT-13, RTC-EXT-14 |  |
| RTC-F11 | RTC-FR-09, RTC-FR-12, RTC-SEC-04, RTC-DEV-10 |  |
| RTC-F12 | RTC-FR-15, RTC-FR-16 |  |
| RTC-F13 | RTC-NFR-09, RTC-SEC-05, RTC-SEC-06 |  |
| RTC-F14 | RTC-FR-03 (superseded), RTC-ADM-03, RTC-ADM-04, RTC-ADM-06, RTC-CMP-01, RTC-CMP-11 |  |
| RTC-F15 | RTC-FR-13, RTC-BR-11 |  |
| RTC-F16 | RTC-PRV-01 |  |
| RTC-F17 | RTC-BR-08 |  |
| RTC-F18 | RTC-PRV-04 |  |
| RTC-F19 | RTC-FR-20, RTC-CMP-02, RTC-CMP-14 |  |
| RTC-F20 | RTC-FR-06, RTC-FR-18, RTC-SEC-02, RTC-SEC-14 |  |
| RTC-F21 | RTC-FR-06, RTC-FR-18, RTC-DEV-06 |  |
| RTC-F22 | RTC-FR-17, RTC-NFR-11 |  |
| RTC-F23 | RTC-NFR-06, RTC-NFR-12, RTC-OPS-10 |  |
| RTC-F24 | RTC-SEC-12 |  |
| RTC-F25 | RTC-SEC-07, RTC-OUT-07 |  |
| RTC-F26 | RTC-FR-16, RTC-PRV-06 |  |
| RTC-F27 | — | This matrix |
| RTC-F28 | — | Pending Approvals Register (07) |
| RTC-F29 | — | RTC-00 Corrections Report §2 and ANIS-CR-004 §13 (work-package mapping) |
| RTC-F30 | RTC-NFR-03 (superseded), RTC-DEV-11, RTC-DEV-12 |  |
| RTC-F31 | RTC-FR-07, RTC-SEC-13 |  |
| RTC-F32 | RTC-FR-07, RTC-SEC-02, RTC-SEC-07, RTC-SEC-15 |  |

## 5. Addendum A — Owner decisions of 2026-12-07 after RTC-04

| Requirement | Owner decision | Finding or design reference | PoC evidence | Verification status |
|---|---|---|---|---|
| RTC-EXT-15 | RTC-DEC-07 revision of 2026-12-07 | SEC-F09 | UI-03, DLA-09, WD-07, EXT-01 to EXT-19 | Not verified in ANIS; PoC evidence only |
| RTC-SEC-16 | RTC-DEC-17 | SEC-F13 | KEY-01 to KEY-05, SPK-09; Linux storage not verified | Not verified in ANIS; PoC evidence only |
| RTC-OPS-14 | RTC-DEC-19 | L-3 | DLA-06, DLA-07, DLA-08, DLA-11, WD-05, EXT-18; Linux not verified | Not verified in ANIS; PoC evidence only |
| RTC-FR-22 | RTC-DEC-22 revision of 2026-12-07 (final scope) | — | None: not implemented in the PoC | Not verified in ANIS; PoC evidence only |

Related decisions without a new requirement: RTC-DEC-18 (finding classification), RTC-DEC-20 (extension consistency, DLA-14), RTC-DEC-21 (Linux operational verification, planning only), RTC-DEC-22 (first-release scope freeze). See the RTC-04 Engineering Acceptance Report, sections 11 to 16.

## 6. Addendum B — Owner decisions of 2026-12-10 for RTC-05

| Requirement | Owner decision | Design reference | PoC evidence | Verification status |
|---|---|---|---|---|
| RTC-FR-21 (revised) | RTC-DEC-01 revision of 2026-12-10 (D-07; refined by N-01, N-02, N-04) | ANIS-RTC-005 §6, §11 | None: provisioning is new; PoC rooms were created by a control call | Not verified; design only (RTC-05) |
| RTC-EXT-16 | RTC-DEC-07; D-09 (Option B, conditions C01 to C10) | ANIS-RTC-005 §7; ANIS-RTC-005-DATABASE §6 | None: the PoC used synthetic conflict fixtures (RTC-EXT-07) | Not verified; design only (RTC-05) |
| RTC-PRV-09 | D-08 (modified Option A) | ANIS-RTC-005-THREAT-MODEL T-16 | Partly: PoC used synthetic role identities | Not verified; design only (RTC-05) |

RTC-DEC-01 is revised by D-07 (2026-12-10); its earlier wording and status are kept in the RTC Decision Matrix §9. RTC-BR-04 (one active channel) and RTC-FR-13 (manual fallback) are unchanged and apply to the revised RTC-FR-21. Full traceability of D-01 to D-14, LB-01 to LB-10 and the new tests: `../05-integration/ANIS-RTC-005-SCOPE-TRACEABILITY.md`.
