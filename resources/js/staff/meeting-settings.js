/**
 * The "وسيلة الاجتماع" card (FRONTEND 2.7; CONTRACTS R12, N-01, C-01). It reads R12 and saves the
 * default channel with the value it showed (expected_current) and a required reason. The technical
 * switch is shown only. R12 decides; the card renders text through textContent only.
 */
import { failureText, localDateTime, requestJson, validReason } from './json.js';

export const CHANNEL_TEXT = { rtc: 'جلسة أنيس', link: 'رابط خارجي' };
export const STALE_TEXT = 'غيّر مسؤول آخر الإعداد للتو. راجع القيمة الحالية ثم أعد المحاولة.';
export const UNAVAILABLE_TEXT = 'تعذّرت قراءة الإعداد؛ تُؤكَّد الحجوزات الجديدة برابط خارجي حتى تتم معالجته تقنيًا.';
export const REASON_TEXT = 'اكتب سبب التغيير، من ١٠ إلى ٥٠٠ حرف.';

/**
 * What the card shows for one R12 GET answer.
 *
 * @param {object} state
 * @param {string} timeZone
 */
export function settingsView(state, timeZone) {
    const switchOn = state?.technical_switch === 'on';
    const unavailable = state?.error === 'setting_unavailable' || state?.default_channel == null;
    const effective = state?.effective_default ?? 'link';
    let effectiveText = `الحجوزات الجديدة ستُنشأ عبر: ${CHANNEL_TEXT[effective] ?? effective}.`;
    if (unavailable) {
        effectiveText = 'الحجوزات الجديدة ستُنشأ برابط خارجي حتى تتم معالجة الإعداد.';
    } else if (!switchOn && effective === 'link') {
        effectiveText = 'الحجوزات الجديدة ستُنشأ برابط خارجي لأن التشغيل التقني معطّل.';
    }

    return {
        switchText: switchOn ? 'مُفعّل' : 'معطّل',
        switchTone: switchOn ? 'ok' : 'wait',
        current: unavailable ? null : state.default_channel,
        effectiveText,
        unavailable,
        message: unavailable ? UNAVAILABLE_TEXT : '',
        history: (Array.isArray(state?.history) ? state.history : []).map((entry) => ({
            at: localDateTime(entry.at, timeZone),
            actor: entry.actor ?? '—',
            from: CHANNEL_TEXT[entry.from] ?? entry.from ?? '—',
            to: CHANNEL_TEXT[entry.to] ?? entry.to ?? '—',
            reason: entry.reason ?? '',
        })),
    };
}

/** The text after a PUT, and whether the card reads R12 again. */
export function saveOutcome(result) {
    if (result.ok) {
        if (result.data.notice === 'unchanged') {
            return { text: 'لم يتغير شيء: الوسيلة المختارة هي الحالية.', reload: true };
        }
        if (result.data.notice === 'switch_off') {
            return { text: 'حُفظ الإعداد، لكن الحجوزات الجديدة تبقى برابط خارجي لأن التشغيل التقني معطّل.', reload: true };
        }

        return { text: 'حُفظ الإعداد. يسري على الحجوزات التي تُؤكَّد من الآن.', reload: true };
    }
    if (result.status === 409) {
        return { text: STALE_TEXT, reload: true };
    }
    if (result.status === 503) {
        return { text: UNAVAILABLE_TEXT, reload: true };
    }
    if (result.status === 403 || result.status === 404) {
        return { text: 'لم تعد لديك صلاحية تغيير هذا الإعداد.', reload: false };
    }

    return { text: failureText(result, 'تعذّر حفظ الإعداد.'), reload: false };
}

/** The card's calls, without the DOM. One save at a time. */
export class MeetingSettingsController {
    /** @param {{url: string, csrfToken: string, fetchImpl?: typeof fetch}} options */
    constructor({ url, csrfToken, fetchImpl }) {
        this.url = url;
        this.csrfToken = csrfToken;
        this.fetchImpl = fetchImpl;
        this.shown = null;
        this.busy = false;
    }

    /** R12 GET; remembers the value shown, which the next save sends as expected_current. */
    async load() {
        const result = await requestJson('GET', this.url, { fetchImpl: this.fetchImpl });
        this.shown = result.ok && typeof result.data.default_channel === 'string' ? result.data.default_channel : null;

        return result;
    }

    /**
     * R12 PUT.
     *
     * @returns {Promise<{outcome: 'busy'|'invalid'|'saved'|'failed', text: string, reload: boolean}>}
     */
    async save(channel, reason) {
        if (this.busy) {
            return { outcome: 'busy', text: '', reload: false };
        }
        if (this.shown === null) {
            return { outcome: 'invalid', text: UNAVAILABLE_TEXT, reload: true };
        }
        if (!(channel in CHANNEL_TEXT)) {
            return { outcome: 'invalid', text: 'اختر وسيلة الاجتماع.', reload: false };
        }
        if (!validReason(reason)) {
            return { outcome: 'invalid', text: REASON_TEXT, reload: false };
        }
        this.busy = true;
        try {
            const result = await requestJson('PUT', this.url, {
                body: { default_channel: channel, expected_current: this.shown, reason: reason.trim() },
                csrfToken: this.csrfToken,
                fetchImpl: this.fetchImpl,
            });
            const outcome = saveOutcome(result);

            return { outcome: result.ok ? 'saved' : 'failed', ...outcome };
        } finally {
            this.busy = false;
        }
    }
}

/**
 * @param {HTMLElement} root  [data-meeting-settings]
 * @param {{csrfToken: string}} options
 */
export function mountMeetingSettings(root, { csrfToken }) {
    const controller = new MeetingSettingsController({ url: root.dataset.url, csrfToken });
    const timeZone = root.dataset.timeZone;
    const field = (name) => root.querySelector(`[data-field="${name}"]`);
    const form = field('form');
    const say = (text) => { field('message').textContent = text; };
    const setEnabled = (enabled) => {
        field('choices').disabled = !enabled;
        form.elements.reason.disabled = !enabled;
        form.querySelector('button[type="submit"]').disabled = !enabled;
    };

    const render = (state) => {
        const view = settingsView(state, timeZone);
        const badge = field('switch');
        badge.textContent = view.switchText;
        badge.className = `pill ${view.switchTone}`;
        field('effective').textContent = view.effectiveText;
        form.querySelectorAll('input[name="default_channel"]').forEach((input) => { input.checked = input.value === view.current; });
        setEnabled(!view.unavailable);
        if (view.message !== '') {
            say(view.message);
        }
        const list = field('history');
        list.replaceChildren(...(view.history.length === 0
            ? [Object.assign(document.createElement('li'), { textContent: 'لا توجد تغييرات مسجّلة.' })]
            : view.history.map((entry) => Object.assign(document.createElement('li'), {
                textContent: `${entry.at} — ${entry.actor}: من ${entry.from} إلى ${entry.to}. السبب: ${entry.reason}`,
            }))));
    };

    const refresh = async () => {
        const result = await controller.load();
        if (result.ok || result.data?.error === 'setting_unavailable') {
            render(result.data);
        } else {
            setEnabled(false);
            say(failureText(result, 'تعذّرت قراءة الإعداد. حدّث الصفحة.'));
        }
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const choice = form.querySelector('input[name="default_channel"]:checked')?.value ?? '';
        setEnabled(false);
        const outcome = await controller.save(choice, form.elements.reason.value);
        setEnabled(true);
        if (outcome.text !== '') {
            say(outcome.text);
        }
        if (outcome.outcome === 'saved') {
            form.elements.reason.value = '';
        }
        if (outcome.reload) {
            const message = outcome.text;
            await refresh();
            if (message !== '') {
                say(message);
            }
        }
    });

    refresh();
}
