# ANIS-RTC-005 — Frontend Design (RTC-05)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/ANIS-RTC-005-FRONTEND.md` |
| Version | 0.2.2 |
| Date | 2026-12-10 |
| Basis | D-11 (demo scope), D-12-C08 (design without implementation), D-05 / ANIS-DEV-DEC-010, N-01, N-02, N-04; [Contracts](ANIS-RTC-005-CONTRACTS.md); RTC-04 participant pages (PoC-verified behaviour) |
| Status | **Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered in DOCUMENT-REGISTER as DR-29, N-07). Accepted content: 0.2.1; this version only records the acceptance. No view, CSS or JavaScript is written. RTC-07 starts only after RTC-06 is accepted (D-12-C02) |

## 1. Constraints
- **Stack:** Blade, Tailwind CSS v4, Vite and Vanilla JavaScript with Fetch. `livekit-client` 2.26.2 is the only new package. No Livewire, Alpine, Vue, React or other framework (ANIS-DEV-DEC-010).
- **Visual identity:** the existing ANIS visual identity is kept. Use the existing tokens (`resources/css/theme.css`: `--color-ink`, `--color-surface`, `--color-accent`, `--color-ok`, `--color-danger`, `--color-muted`, role accent `--role`) and the existing classes (`btn btn-p btn-s`, `small muted`), and the existing layouts (`staff-layout`, dashboard). No redesign of the platform (owner instruction).
- **Language and direction:** Arabic, `dir="rtl"`, as in the current layouts. Times are shown in the business time zone, which is how ANIS already displays booking times.
- **No URL or token is ever displayed** to participants.

## 2. Screens

### 2.1 Beneficiary dashboard: upcoming session card (existing panel)
| Channel | Card content |
|---|---|
| `rtc` | Session time, provider label (existing), and a status line: "جلسة عبر أنيس". Primary button "الدخول إلى الجلسة" → meeting page (R1). The button is shown as "فحص الأجهزة" from 10 minutes before the start |
| `link` | Unchanged (`_join` partial). After a permanent switch with an accepted extension, the card and its link stay visible until the effective end (F-02) |
| `rtc_unavailable` | Status line: "الجلسة المدمجة غير متاحة مؤقتًا، وستتواصل معك الجمعية". No button |
| Before 10 minutes | Status line only: "يمكنك فحص الأجهزة قبل الموعد بعشر دقائق" |

### 2.2 Provider dashboard (existing `assigned` panel)
- Same card rules as the beneficiary.
- The provider label is replaced by the service name.
- The join button follows M-1 eligibility; there is no button when the provider is ineligible.
- The "current" list uses the effective end, so an extended session stays listed until it ends (F-02).

### 2.3 Meeting page (R1): one page with four states
| State | Content |
|---|---|
| A. Pre-session device check | Camera preview (mirrored), microphone level meter, speaker test sound, device pickers (camera, microphone, speaker where the browser supports it), mode choice for the beneficiary on first entry ("صوت وصورة" / "صوت فقط"), permission help, a "الدخول" button enabled from `joinable_from` |
| B. In session | Remote video (large); self view (small, draggable corner on desktop, top corner on mobile); role labels "المرشد" / "المستفيد" (names from ANIS under existing permissions, D-08); control bar; countdown; connection indicator |
| C. Reconnecting | Overlay over the frozen video: "جارٍ إعادة الاتصال…" with a spinner; controls disabled; after the client gives up: "تعذر الاتصال" + "إعادة الدخول" button |
| D. Ended / unavailable | Clear final message by reason (§4); link back to the dashboard; no rejoin |

### 2.4 Control bar (state B)
| Control | Beneficiary | Provider | Notes |
|---|---|---|---|
| Microphone on/off | ✓ | ✓ | `aria-pressed`; icon and text |
| Camera on/off | ✓ (hidden in audio mode) | ✓ | |
| Device switch (in-call) | ✓ | ✓ | Menu with the same pickers as state A |
| Extend | — | ✓ (visible from `opens_at`) | §2.5 |
| Leave | ✓ | ✓ | Confirmation: "مغادرة الجلسة؟ يمكنك العودة قبل انتهاء الوقت." |
| Screen share | — | **MVP only** (deferred by D-11) | Reserved slot; not built for the demo |

### 2.5 Countdown and extension
- **Countdown** (top bar):
  - shows `hh:mm:ss` remaining until `effective_ends_at`, computed from `server_time` (no client clock);
  - colour changes at 5 minutes (`--color-sun`) and at 1 minute (`--color-danger`);
  - an `aria-live="polite"` announcement at 5 and 1 minutes.
- **Extension (provider):**
  - in the final 5 minutes a button "تمديد الجلسة" opens a small panel with 5, 10 and 15 minutes;
  - a single confirmation, then a pending state ("جارٍ التمديد…");
  - on success, the new end is shown;
  - on refusal, the Arabic message for the error code ([Contracts](ANIS-RTC-005-CONTRACTS.md) §3.4);
  - the option disappears in the final 2 seconds and after one extension.
- **Beneficiary notice:** a non-blocking banner "مدّد المرشد الجلسة X دقائق. الوقت الجديد للانتهاء: …". No approval is needed (RTC-EXT-06).

### 2.6 Administration (existing booking page, `staff/bookings`)
- **"جلسة أنيس" card** beside the LNK card.
- **Card content** (state only; no media, no identities, no hidden join, D-08):
  - channel;
  - meeting status;
  - effective end;
  - extension, if any;
  - who is connected now, as role names;
  - the last ending reason.
- **Actions:**
  - **"إنهاء الجلسة"**, with a required reason (R9).
  - **"التحويل الدائم إلى الرابط الخارجي"**, with a required reason and a confirmation that states: "التحويل نهائي لهذا الحجز ولا يمكن العودة إلى جلسة أنيس" (R10, N-04). The card shows the "verifying the end" progress. The LNK form is enabled only after verification. If verification fails, the card says why and the form stays disabled. While verifying, neither the join nor the link is available (N-04-C04).
- **LNK card while the channel is `rtc`:** shows "الجلسة عبر أنيس — لا حاجة إلى رابط" instead of the form.

### 2.7 Central setting: "وسيلة الاجتماع" card (N-01, R12)
- **Where:** a card in the staff administration area, beside the existing settings pages. It uses the existing `staff-layout`. Visible to active administrators only.
- **Content:**
  - "مفتاح التشغيل التقني": read-only, "مُفعّل" or "معطّل", with the note "يُدار تقنيًا ولا يمكن تغييره من هنا" (N-01-C07);
  - "الوسيلة الافتراضية للحجوزات الجديدة": a choice between "جلسة أنيس" and "رابط خارجي", with a required reason;
  - the effective default, stated plainly: for example "الحجوزات الجديدة ستُنشأ برابط خارجي لأن التشغيل التقني معطّل";
  - the change history: time, administrator, from, to and reason.
- **Fixed text under the control:** "يسري التغيير على الحجوزات التي تُؤكَّد بعد الحفظ فقط، ولا يغيّر وسيلة أي حجز قائم" (N-01-C06, N-02-C06).
- **Never shown:** keys, secrets, server addresses or any LiveKit setting (N-01-C08).
- **Storage:** the `rtc_settings` row (C-01). The history list is read from `audit_logs` for display only.
- **Concurrency:** the form sends the value it showed (`expected_current`). On `409 stale` the card reloads and shows "غيّر مسؤول آخر الإعداد للتو. راجع القيمة الحالية ثم أعد المحاولة".
- **Unreadable setting** (`503 setting_unavailable`): the control is disabled and the card shows "تعذّرت قراءة الإعداد؛ تُؤكَّد الحجوزات الجديدة برابط خارجي حتى تتم معالجته تقنيًا" (C-01-C11).

## 3. Connection states (client)
| Client event | UI |
|---|---|
| Connecting | "جارٍ الاتصال…" |
| Connected + activated | State B |
| `Reconnecting` | State C overlay |
| `Reconnected` | Overlay removed; R2 re-sync |
| `Disconnected` (room deleted, deadline) | State D "انتهى وقت الجلسة" |
| `Disconnected` (room deleted, admin / booking change) | State D with the reason message |
| `Disconnected` (network, client gave up) | State C with "إعادة الدخول" |
| Remote participant left | Placeholder "غادر المرشد الجلسة" / "غادر المستفيد الجلسة"; the session continues until the end |
| Remote track muted | Avatar placeholder with role label |

## 4. Error and fallback messages (examples; final wording in RTC-07)
| Code | Message |
|---|---|
| `too_early` | "لم يحن موعد الجلسة بعد. يمكنك الدخول عند بدء الموعد." |
| `ended` | "انتهت الجلسة." |
| `switched_to_link` | "نُقلت الجلسة إلى رابط خارجي. افتح لوحة التحكم لعرض الرابط." |
| `rtc_unavailable` | "الجلسة المدمجة غير متاحة مؤقتًا. ستتواصل معك الجمعية." |
| `ineligible` | "لا يمكن الدخول إلى هذه الجلسة حاليًا. تواصل مع الإدارة." |
| `media_unavailable` | "خدمة الاتصال غير متاحة الآن. حاول بعد قليل، وإن استمر ذلك فتواصل مع الإدارة." |
| Permission denied (camera or microphone) | Browser-specific help with steps; audio-only remains possible |
| Unsupported browser | "متصفحك لا يدعم الاتصال المرئي. استخدم أحدث إصدار من Chrome أو Edge أو Safari أو Firefox." |

## 5. Responsive layout
| Width | Layout |
|---|---|
| < 640 px (phones) | Remote video full width; self view as a small top corner; control bar fixed at the bottom with large targets (≥ 44 px); countdown in the top bar |
| 640 to 1024 px | Same, with a wider self view |
| > 1024 px | Remote video centred, max 16:9; self view in a corner; controls bottom-centre |

**Mobile behaviour:**
- The screen is kept awake (Wake Lock API, where available).
- Background or lock-screen behaviour follows the browser; the reconnection state covers it.
- In-app browsers get a warning to open the page in the system browser (RTC-DEC-10).

## 6. Accessibility (WCAG 2.2 AA target, RTC-DEC-10)
- **Controls:** every control is a `<button>` with an Arabic label; toggles use `aria-pressed`; focus is visible; the order is logical in RTL.
- **Status changes** are announced through a polite live region: connecting, reconnecting, extension, 5 and 1 minute, ended.
- **Colour** is never the only signal: the countdown thresholds also change the text.
- **Contrast** uses the existing theme tokens; no new colours.
- **Keyboard:** M for microphone and V for camera, only when the focus is not in an input. Shortcuts are listed in the help.
- **Motion:** `prefers-reduced-motion` disables the pulse animations.

## 7. Frontend module plan (for RTC-07; not written now)
| Module | Role |
|---|---|
| `resources/js/rtc/api.js` | Fetch wrappers for R2 to R6 with error-code mapping |
| `resources/js/rtc/clock.js` | Server-time offset and countdown |
| `resources/js/rtc/devices.js` | Enumeration, preview, level meter, persistence of choices (localStorage: device ids only) |
| `resources/js/rtc/room.js` | `livekit-client` connection, activation, reconnection, events |
| `resources/js/rtc/ui.js` | State machine A to D and the control bar |
| `resources/views/rtc/meeting.blade.php` | Page shell on the existing layout |
| Vite entry | `resources/js/rtc.js`, loaded only on the meeting page |

## 8. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version (RTC-05) |
| 0.2.0 | 2026-12-10 | Central setting card (N-01); `rtc_unavailable` state and message (N-02); permanent-switch wording and both-channels rule (N-04); effective end in the panels (F-02); no-framework rule restated |
| 0.2.1 | 2026-12-10 | C-01: storage in `rtc_settings`; stale-form and unreadable-setting states of the settings card |
| 0.2.2 | 2026-12-10 | Registration (N-07) after the owner's final acceptance: status set to «Completed — Owner Accepted (Architecture & Design)»; no design change |
