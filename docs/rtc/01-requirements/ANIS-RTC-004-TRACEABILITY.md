# ANIS-RTC — Requirements Traceability Matrix (Draft, Revision 0.2.0)

| Field | Value |
|---|---|
| Status | Revised Draft — Pending Independent Review & Owner Acceptance |
| Verification status | **Every row: Not verified — documentation only.** The verification column states the intended method, not a result. |
| Generated from | the same structured data as ANIS-RTC-001 0.2.0, so identifiers and links cannot diverge |

Methods: DR document review; MT manual test matrix; AT automated test (at implementation); PoC proof of concept; LT load test; PE provider evaluation (RTC-03); LR legal review; AR association review.

## 1. Requirement → decision, finding, acceptance, verification

| Requirement | Release | Decisions | Findings | Acceptance | Verification method | Verification status |
|---|---|---|---|---|---|---|
| RTC-FR-01 | R1A | RTC-DEC-02 | RTC-F09 | RTC-AC-01 | MT; PoC | Not verified |
| RTC-FR-02 | R1V | RTC-DEC-02 | RTC-F09 | RTC-AC-01 | MT; PoC | Not verified |
| RTC-FR-04 | R1 | — | — | RTC-AC-01, RTC-AC-12 | MT | Not verified |
| RTC-FR-05 | R1 | RTC-DEC-07 | RTC-F10 | RTC-AC-03 | MT; AT | Not verified |
| RTC-FR-06 | R1 | RTC-DEC-02 | RTC-F20, RTC-F21 | RTC-AC-12 | MT; AT | Not verified |
| RTC-FR-07 | R1 | — | RTC-F01, RTC-F31, RTC-F32 | RTC-AC-04, RTC-AC-14, RTC-AC-15 | AT; PoC | Not verified |
| RTC-FR-08 | R1 | RTC-DEC-07 | — | RTC-AC-02, RTC-AC-03 | AT; MT | Not verified |
| RTC-FR-09 | R1 | RTC-DEC-07 | RTC-F10, RTC-F11 | RTC-AC-06 | PE; PoC; MT | Not verified |
| RTC-FR-10 | R1 | RTC-DEC-07 | RTC-F10 | RTC-AC-03 | AT; PoC | Not verified |
| RTC-FR-11 | R1 | RTC-DEC-07, RTC-DEC-08 | RTC-F01 | RTC-AC-04 | AT; PoC | Not verified |
| RTC-FR-12 | R1 | RTC-DEC-07, RTC-DEC-08 | RTC-F08, RTC-F11 | RTC-AC-04, RTC-AC-19 | PE; PoC; AT | Not verified |
| RTC-FR-13 | R1 | RTC-DEC-08 | RTC-F15 | RTC-AC-07, RTC-AC-19 | AT; MT | Not verified |
| RTC-FR-15 | FUT | RTC-DEC-03, RTC-DEC-04 | RTC-F12 | RTC-AC-11 | DR (extensibility only) | Not verified |
| RTC-FR-16 | FUT | RTC-DEC-05, RTC-DEC-06 | RTC-F12, RTC-F26 | RTC-AC-11 | DR | Not verified |
| RTC-FR-17 | R1 | — | RTC-F22 | RTC-AC-17 | MT; PoC | Not verified |
| RTC-FR-18 | R1 | RTC-DEC-02 | RTC-F20, RTC-F21 | RTC-AC-12 | AT; MT | Not verified |
| RTC-FR-19 | R1 | RTC-DEC-07 | — | RTC-AC-03 | MT; AT | Not verified |
| RTC-FR-20 | R1 | — | RTC-F19 | RTC-AC-13 | AT; PoC | Not verified |
| RTC-FR-21 | R1 | RTC-DEC-01 | — | RTC-AC-07 | AT; DR | Not verified |
| RTC-NFR-04 | R1 | RTC-DEC-11 | RTC-F04 | RTC-AC-08 | DR | Not verified |
| RTC-NFR-05 | R1 | — | RTC-F08 | RTC-AC-04 | PoC; LT | Not verified |
| RTC-NFR-06 | STUDY | RTC-DEC-16 | RTC-F03, RTC-F23 | RTC-AC-10 | LT; PE | Not verified |
| RTC-NFR-08 | R1 | RTC-DEC-08 | — | RTC-AC-19 | MT | Not verified |
| RTC-NFR-09 | R1 | — | RTC-F13 | RTC-AC-05 | AT; PoC | Not verified |
| RTC-NFR-10 | STUDY | RTC-DEC-11 | RTC-F09 | — | DR; PE | Not verified |
| RTC-NFR-11 | R1 | — | RTC-F22 | RTC-AC-17 | PoC; LT; MT | Not verified |
| RTC-NFR-12 | STUDY | RTC-DEC-16 | RTC-F23 | — | DR | Not verified |
| RTC-NFR-13 | R1 | RTC-DEC-07 | — | RTC-AC-03 | AT | Not verified |
| RTC-BR-01 | R1 | RTC-DEC-07 | RTC-F07, RTC-F10 | RTC-AC-02, RTC-AC-03 | AT | Not verified |
| RTC-BR-02 | R1 | RTC-DEC-07 | RTC-F10 | RTC-AC-03 | AT; MT | Not verified |
| RTC-BR-03 | R1 | RTC-DEC-07 | RTC-F10 | RTC-AC-03 | AT | Not verified |
| RTC-BR-04 | R1 | RTC-DEC-01, RTC-DEC-08 | — | RTC-AC-07 | AT | Not verified |
| RTC-BR-05 | R1 | — | — | RTC-AC-02 | AT | Not verified |
| RTC-BR-07 | R1 | RTC-DEC-08 | — | RTC-AC-19 | MT | Not verified |
| RTC-BR-08 | R1 | RTC-DEC-02 | RTC-F17 | — | DR; AR | Not verified |
| RTC-BR-09 | R1 | RTC-DEC-13 | — | RTC-AC-20 | AT; MT | Not verified |
| RTC-BR-10 | R1 | — | RTC-F07 | RTC-AC-04 | AT | Not verified |
| RTC-BR-11 | R1 | RTC-DEC-08 | RTC-F15 | RTC-AC-07 | DR | Not verified |
| RTC-SEC-01 | R1 | — | — | RTC-AC-02 | AT | Not verified |
| RTC-SEC-02 | R1 | — | RTC-F02, RTC-F20, RTC-F32 | RTC-AC-02, RTC-AC-12 | AT; PE | Not verified |
| RTC-SEC-03 | R1 | — | RTC-F02 | RTC-AC-06 | AT | Not verified |
| RTC-SEC-04 | R1 | — | RTC-F02, RTC-F11 | RTC-AC-04 | AT; PoC | Not verified |
| RTC-SEC-05 | R1 | — | RTC-F01, RTC-F13 | RTC-AC-04, RTC-AC-05 | AT; PoC | Not verified |
| RTC-SEC-06 | R1 | — | RTC-F01, RTC-F13 | RTC-AC-05 | AT | Not verified |
| RTC-SEC-07 | R1 | RTC-DEC-15 | RTC-F25, RTC-F32 | RTC-AC-14 | AT | Not verified |
| RTC-SEC-11 | R1 (+FUT events) | RTC-DEC-04, RTC-DEC-05, RTC-DEC-08, RTC-DEC-13 | — | RTC-AC-08 | AT | Not verified |
| RTC-SEC-12 | R1 | — | RTC-F24 | RTC-AC-16 | AT | Not verified |
| RTC-SEC-13 | R1 | — | RTC-F31 | RTC-AC-15 | AT; DR | Not verified |
| RTC-SEC-14 | R1 | RTC-DEC-02 | RTC-F20 | RTC-AC-12 | AT; PE | Not verified |
| RTC-SEC-15 | R1 | — | RTC-F32 | RTC-AC-14 | AT | Not verified |
| RTC-PRV-01 | R1 | — | RTC-F16 | RTC-AC-08 | DR; LR | Not verified |
| RTC-PRV-02 | STUDY | RTC-DEC-09 | — | — | LR; PE | Not verified |
| RTC-PRV-04 | FUT | RTC-DEC-04 | RTC-F18 | RTC-AC-11 | LR; AT (future) | Not verified |
| RTC-PRV-05 | FUT | RTC-DEC-05 | — | RTC-AC-11 | LR; AT (future) | Not verified |
| RTC-PRV-06 | FUT | RTC-DEC-06 | RTC-F26 | RTC-AC-11 | LR; AT (future) | Not verified |
| RTC-PRV-07 | R1 | RTC-DEC-15 | — | RTC-AC-18 | DR | Not verified |
| RTC-PRV-08 | R1 | — | — | — | LR | Not verified |
| RTC-DEV-01 | R1 | RTC-DEC-10 | — | RTC-AC-01 | MT | Not verified |
| RTC-DEV-02 | R1 | RTC-DEC-10 | — | RTC-AC-01 | MT | Not verified |
| RTC-DEV-03 | R1 | RTC-DEC-10 | — | RTC-AC-01 | MT | Not verified |
| RTC-DEV-04 | R1 | RTC-DEC-10 | — | RTC-AC-12 | MT | Not verified |
| RTC-DEV-05 | R1 | RTC-DEC-10 | — | RTC-AC-12 | MT | Not verified |
| RTC-DEV-06 | R1 | RTC-DEC-10 | RTC-F21 | RTC-AC-12 | MT | Not verified |
| RTC-DEV-07 | R1 | RTC-DEC-10 | — | RTC-AC-01 | MT | Not verified |
| RTC-DEV-08 | R1 | RTC-DEC-10 | — | RTC-AC-06 | MT | Not verified |
| RTC-DEV-09 | R1 | RTC-DEC-10 | — | RTC-AC-06 | MT | Not verified |
| RTC-DEV-10 | R1 | RTC-DEC-10 | RTC-F11 | RTC-AC-06 | MT | Not verified |
| RTC-DEV-11 | R1 | RTC-DEC-10 | RTC-F30 | RTC-AC-09 | MT | Not verified |
| RTC-DEV-12 | R1 | RTC-DEC-10 | RTC-F30 | RTC-AC-09 | MT | Not verified |
| RTC-ENC-01 | R1 | RTC-DEC-12 | RTC-F06 | RTC-AC-08 | AT; DR | Not verified |
| RTC-ENC-02 | R1 | RTC-DEC-12 | RTC-F06 | RTC-AC-08 | AT; DR | Not verified |
| RTC-ENC-03 | R1 | RTC-DEC-12 | RTC-F06 | — | DR | Not verified |
| RTC-ENC-04 | STUDY | RTC-DEC-12 | RTC-F06 | — | PE; DR | Not verified |
| RTC-ENC-05 | R1 | RTC-DEC-12 | RTC-F06 | — | DR (AT if E2EE is adopted after RTC-03) | Not verified |
| RTC-ENC-06 | STUDY | RTC-DEC-12 | RTC-F06 | — | PE; DR | Not verified |
| RTC-ENC-07 | FUT | RTC-DEC-12 | RTC-F06 | RTC-AC-11 | AT; DR | Not verified |
| RTC-ENC-08 | R1 | RTC-DEC-12 | RTC-F06 | RTC-AC-08 | AT; DR | Not verified |
| RTC-ENC-09 | STUDY | RTC-DEC-12 | RTC-F06 | — | PE; DR | Not verified |
| RTC-ENC-10 | STUDY | RTC-DEC-12 | RTC-F06 | — | PE; DR | Not verified |
| RTC-ENC-11 | STUDY | RTC-DEC-12 | RTC-F06 | — | PE; DR | Not verified |
| RTC-ENC-12 | R1 | RTC-DEC-12 | RTC-F06 | — | DR | Not verified |
| RTC-ADM-01 | R1 | RTC-DEC-13 | — | RTC-AC-20 | AT | Not verified |
| RTC-ADM-02 | R1 | RTC-DEC-13 | — | RTC-AC-20 | AT | Not verified |
| RTC-ADM-03 | R1 | RTC-DEC-13 | RTC-F14 | RTC-AC-20 | AT | Not verified |
| RTC-ADM-04 | FUT | RTC-DEC-13 | RTC-F14 | — | DR | Not verified |
| RTC-ADM-05 | FUT | RTC-DEC-13 | — | — | DR | Not verified |
| RTC-ADM-06 | FUT | RTC-DEC-13 | RTC-F14 | — | DR | Not verified |
| RTC-ADM-07 | FUT | RTC-DEC-13 | — | — | DR | Not verified |
| RTC-ADM-08 | FUT | RTC-DEC-13 | — | — | DR | Not verified |
| RTC-ADM-09 | FUT | RTC-DEC-13 | — | — | DR | Not verified |
| RTC-ADM-10 | FUT | RTC-DEC-13 | — | — | DR | Not verified |
| RTC-ADM-11 | R1 | RTC-DEC-13 | — | RTC-AC-20 | AT | Not verified |
| RTC-ADM-12 | R1 | RTC-DEC-13 | — | RTC-AC-20 | AT | Not verified |
| RTC-ADM-13 | R1 | RTC-DEC-13 | — | RTC-AC-20 | AT | Not verified |
| RTC-ADM-14 | GOV | RTC-DEC-13 | — | — | DR | Not verified |
| RTC-CMP-01 | R1 | RTC-DEC-14 | RTC-F14 | RTC-AC-02, RTC-AC-13 | AT | Not verified |
| RTC-CMP-02 | R1 | RTC-DEC-14 | RTC-F19 | RTC-AC-02, RTC-AC-13 | AT | Not verified |
| RTC-CMP-03 | R1 | RTC-DEC-14 | — | RTC-AC-02, RTC-AC-13 | AT | Not verified |
| RTC-CMP-04 | R1 | RTC-DEC-14 | — | RTC-AC-02, RTC-AC-13 | AT | Not verified |
| RTC-CMP-05 | FUT | RTC-DEC-14 | — | — | DR | Not verified |
| RTC-CMP-06 | FUT | RTC-DEC-14 | — | — | DR | Not verified |
| RTC-CMP-07 | FUT | RTC-DEC-14 | — | — | DR | Not verified |
| RTC-CMP-08 | FUT | RTC-DEC-14 | — | — | DR | Not verified |
| RTC-CMP-09 | FUT | RTC-DEC-14 | — | — | DR | Not verified |
| RTC-CMP-10 | FUT | RTC-DEC-14 | — | — | DR | Not verified |
| RTC-CMP-11 | FUT | RTC-DEC-14 | RTC-F14 | — | DR | Not verified |
| RTC-CMP-12 | GOV | RTC-DEC-14 | — | — | DR | Not verified |
| RTC-OUT-01 | R1 | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OUT-02 | R1 | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OUT-03 | R1 | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OUT-04 | R1 | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OUT-05 | STUDY | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OUT-06 | R1 | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OUT-07 | R1 | RTC-DEC-15 | RTC-F25 | RTC-AC-18 | AT | Not verified |
| RTC-OUT-08 | R1 | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OUT-09 | R1 | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OUT-10 | R1 | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OUT-11 | R1 | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OUT-12 | R1 | RTC-DEC-15 | — | RTC-AC-18 | AT | Not verified |
| RTC-OPS-01 | GOV | RTC-DEC-16 | — | — | DR | Not verified |
| RTC-OPS-02 | STUDY | RTC-DEC-16 | — | — | DR | Not verified |
| RTC-OPS-03 | STUDY | RTC-DEC-16 | — | — | DR | Not verified |
| RTC-OPS-04 | STUDY | RTC-DEC-16 | — | — | DR | Not verified |
| RTC-OPS-05 | STUDY | RTC-DEC-16 | — | — | DR | Not verified |
| RTC-OPS-06 | STUDY | RTC-DEC-16 | — | — | DR | Not verified |
| RTC-OPS-07 | GOV | RTC-DEC-16 | — | — | DR | Not verified |
| RTC-OPS-08 | R1 | RTC-DEC-16 | — | RTC-AC-19 | MT | Not verified |
| RTC-OPS-09 | R1 | RTC-DEC-16 | — | RTC-AC-19 | MT | Not verified |
| RTC-OPS-10 | STUDY | RTC-DEC-16 | RTC-F23 | RTC-AC-10 | DR | Not verified |
| RTC-OPS-11 | GOV | RTC-DEC-16 | — | — | DR | Not verified |
| RTC-OPS-12 | GOV | RTC-DEC-16 | — | — | DR | Not verified |

## 2. Acceptance criterion → requirements

| Acceptance | Release | Requirements |
|---|---|---|
| RTC-AC-01 | R1 | RTC-FR-01, RTC-FR-02, RTC-FR-04, RTC-DEV-01, RTC-DEV-02, RTC-DEV-03, RTC-DEV-07 |
| RTC-AC-02 | R1 | RTC-FR-08, RTC-BR-01, RTC-BR-05, RTC-SEC-01, RTC-SEC-02, RTC-CMP-01, RTC-CMP-02, RTC-CMP-03, RTC-CMP-04 |
| RTC-AC-03 | R1 | RTC-FR-05, RTC-FR-08, RTC-FR-10, RTC-FR-19, RTC-NFR-13, RTC-BR-01, RTC-BR-02, RTC-BR-03 |
| RTC-AC-04 | R1 | RTC-FR-07, RTC-FR-11, RTC-FR-12, RTC-NFR-05, RTC-BR-10, RTC-SEC-04, RTC-SEC-05 |
| RTC-AC-05 | R1 | RTC-NFR-09, RTC-SEC-05, RTC-SEC-06 |
| RTC-AC-06 | R1 | RTC-FR-09, RTC-SEC-03, RTC-DEV-08, RTC-DEV-09, RTC-DEV-10 |
| RTC-AC-07 | R1 | RTC-FR-13, RTC-FR-21, RTC-BR-04, RTC-BR-11 |
| RTC-AC-08 | R1 | RTC-NFR-04, RTC-SEC-11, RTC-PRV-01, RTC-ENC-01, RTC-ENC-02, RTC-ENC-08 |
| RTC-AC-09 | R1 | RTC-DEV-11, RTC-DEV-12 |
| RTC-AC-10 | STUDY | RTC-NFR-06, RTC-OPS-10 |
| RTC-AC-11 | FUT | RTC-FR-15, RTC-FR-16, RTC-PRV-04, RTC-PRV-05, RTC-PRV-06, RTC-ENC-07 |
| RTC-AC-12 | R1 | RTC-FR-04, RTC-FR-06, RTC-FR-18, RTC-SEC-02, RTC-SEC-14, RTC-DEV-04, RTC-DEV-05, RTC-DEV-06 |
| RTC-AC-13 | R1 | RTC-FR-20, RTC-CMP-01, RTC-CMP-02, RTC-CMP-03, RTC-CMP-04 |
| RTC-AC-14 | R1 | RTC-FR-07, RTC-SEC-07, RTC-SEC-15 |
| RTC-AC-15 | R1 | RTC-FR-07, RTC-SEC-13 |
| RTC-AC-16 | R1 | RTC-SEC-12 |
| RTC-AC-17 | R1 | RTC-FR-17, RTC-NFR-11 |
| RTC-AC-18 | R1 | RTC-PRV-07, RTC-OUT-01, RTC-OUT-02, RTC-OUT-03, RTC-OUT-04, RTC-OUT-05, RTC-OUT-06, RTC-OUT-07, RTC-OUT-08, RTC-OUT-09, RTC-OUT-10, RTC-OUT-11, RTC-OUT-12 |
| RTC-AC-19 | R1 | RTC-FR-12, RTC-FR-13, RTC-NFR-08, RTC-BR-07, RTC-OPS-08, RTC-OPS-09 |
| RTC-AC-20 | R1 | RTC-BR-09, RTC-ADM-01, RTC-ADM-02, RTC-ADM-03, RTC-ADM-11, RTC-ADM-12, RTC-ADM-13 |

## 3. Owner decision → requirements

| Decision | Requirements |
|---|---|
| RTC-DEC-01 | RTC-FR-21, RTC-BR-04 |
| RTC-DEC-02 | RTC-FR-01, RTC-FR-02, RTC-FR-06, RTC-FR-18, RTC-BR-08, RTC-SEC-14 |
| RTC-DEC-03 | RTC-FR-15 |
| RTC-DEC-04 | RTC-FR-15, RTC-SEC-11, RTC-PRV-04 |
| RTC-DEC-05 | RTC-FR-16, RTC-SEC-11, RTC-PRV-05 |
| RTC-DEC-06 | RTC-FR-16, RTC-PRV-06 |
| RTC-DEC-07 | RTC-FR-05, RTC-FR-08, RTC-FR-09, RTC-FR-10, RTC-FR-11, RTC-FR-12, RTC-FR-19, RTC-NFR-13, RTC-BR-01, RTC-BR-02, RTC-BR-03 |
| RTC-DEC-08 | RTC-FR-11, RTC-FR-12, RTC-FR-13, RTC-NFR-08, RTC-BR-04, RTC-BR-07, RTC-BR-11, RTC-SEC-11 |
| RTC-DEC-09 | RTC-PRV-02 |
| RTC-DEC-10 | RTC-NFR-01 (superseded), RTC-NFR-02 (superseded), RTC-NFR-03 (superseded), RTC-DEV-01, RTC-DEV-02, RTC-DEV-03, RTC-DEV-04, RTC-DEV-05, RTC-DEV-06, RTC-DEV-07, RTC-DEV-08, RTC-DEV-09, RTC-DEV-10, RTC-DEV-11, RTC-DEV-12 |
| RTC-DEC-11 | RTC-NFR-04, RTC-NFR-10 |
| RTC-DEC-12 | RTC-SEC-08 (superseded), RTC-SEC-09 (superseded), RTC-SEC-10 (superseded), RTC-ENC-01, RTC-ENC-02, RTC-ENC-03, RTC-ENC-04, RTC-ENC-05, RTC-ENC-06, RTC-ENC-07, RTC-ENC-08, RTC-ENC-09, RTC-ENC-10, RTC-ENC-11, RTC-ENC-12 |
| RTC-DEC-13 | RTC-BR-09, RTC-SEC-11, RTC-PRV-03 (superseded), RTC-ADM-01, RTC-ADM-02, RTC-ADM-03, RTC-ADM-04, RTC-ADM-05, RTC-ADM-06, RTC-ADM-07, RTC-ADM-08, RTC-ADM-09, RTC-ADM-10, RTC-ADM-11, RTC-ADM-12, RTC-ADM-13, RTC-ADM-14 |
| RTC-DEC-14 | RTC-FR-03 (superseded), RTC-CMP-01, RTC-CMP-02, RTC-CMP-03, RTC-CMP-04, RTC-CMP-05, RTC-CMP-06, RTC-CMP-07, RTC-CMP-08, RTC-CMP-09, RTC-CMP-10, RTC-CMP-11, RTC-CMP-12 |
| RTC-DEC-15 | RTC-FR-14 (superseded), RTC-BR-06 (superseded), RTC-SEC-07, RTC-PRV-07, RTC-OUT-01, RTC-OUT-02, RTC-OUT-03, RTC-OUT-04, RTC-OUT-05, RTC-OUT-06, RTC-OUT-07, RTC-OUT-08, RTC-OUT-09, RTC-OUT-10, RTC-OUT-11, RTC-OUT-12 |
| RTC-DEC-16 | RTC-NFR-06, RTC-NFR-07 (superseded), RTC-NFR-12, RTC-OPS-01, RTC-OPS-02, RTC-OPS-03, RTC-OPS-04, RTC-OPS-05, RTC-OPS-06, RTC-OPS-07, RTC-OPS-08, RTC-OPS-09, RTC-OPS-10, RTC-OPS-11, RTC-OPS-12 |

## 4. Engineering finding → requirements

| Finding | Requirements | Note |
|---|---|---|
| RTC-F01 | RTC-FR-07, RTC-FR-11, RTC-SEC-05, RTC-SEC-06 |  |
| RTC-F02 | RTC-SEC-02, RTC-SEC-03, RTC-SEC-04 |  |
| RTC-F03 | RTC-NFR-06 |  |
| RTC-F04 | RTC-NFR-04 |  |
| RTC-F05 | — | Source verification (Corrections Report §F05); PARTIAL |
| RTC-F06 | RTC-SEC-08 (superseded), RTC-SEC-09 (superseded), RTC-SEC-10 (superseded), RTC-ENC-01, RTC-ENC-02, RTC-ENC-03, RTC-ENC-04, RTC-ENC-05, RTC-ENC-06, RTC-ENC-07, RTC-ENC-08, RTC-ENC-09, RTC-ENC-10, RTC-ENC-11, RTC-ENC-12 |  |
| RTC-F07 | RTC-BR-01, RTC-BR-10 |  |
| RTC-F08 | RTC-FR-12, RTC-NFR-05 |  |
| RTC-F09 | RTC-FR-01, RTC-FR-02, RTC-NFR-10 |  |
| RTC-F10 | RTC-FR-05, RTC-FR-09, RTC-FR-10, RTC-BR-01, RTC-BR-02, RTC-BR-03 |  |
| RTC-F11 | RTC-FR-09, RTC-FR-12, RTC-SEC-04, RTC-DEV-10 |  |
| RTC-F12 | RTC-FR-15, RTC-FR-16 |  |
| RTC-F13 | RTC-NFR-09, RTC-SEC-05, RTC-SEC-06 |  |
| RTC-F14 | RTC-FR-03 (superseded), RTC-ADM-03, RTC-ADM-04, RTC-ADM-06, RTC-CMP-01, RTC-CMP-11 |  |
| RTC-F15 | RTC-FR-13, RTC-BR-11 |  |
| RTC-F16 | RTC-PRV-01 |  |
| RTC-F17 | RTC-BR-08 |  |
| RTC-F18 | RTC-PRV-04 |  |
| RTC-F19 | RTC-FR-20, RTC-CMP-02 |  |
| RTC-F20 | RTC-FR-06, RTC-FR-18, RTC-SEC-02, RTC-SEC-14 |  |
| RTC-F21 | RTC-FR-06, RTC-FR-18, RTC-DEV-06 |  |
| RTC-F22 | RTC-FR-17, RTC-NFR-11 |  |
| RTC-F23 | RTC-NFR-06, RTC-NFR-12, RTC-OPS-10 |  |
| RTC-F24 | RTC-SEC-12 |  |
| RTC-F25 | RTC-SEC-07, RTC-OUT-07 |  |
| RTC-F26 | RTC-FR-16, RTC-PRV-06 |  |
| RTC-F27 | — | This matrix |
| RTC-F28 | — | Approvals Register (07) |
| RTC-F29 | — | Corrections Report §2 and CR-004 §13 (work-package mapping) |
| RTC-F30 | RTC-NFR-03 (superseded), RTC-DEV-11, RTC-DEV-12 |  |
| RTC-F31 | RTC-FR-07, RTC-SEC-13 |  |
| RTC-F32 | RTC-FR-07, RTC-SEC-02, RTC-SEC-07, RTC-SEC-15 |  |
