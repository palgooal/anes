/**
 * The administrator's "جلسة أنيس" card on a booking page (FRONTEND 2.6; CONTRACTS R9, R10, R11).
 * It reads R11 and acts through R9 (end) and R10 (permanent switch to the external link). The
 * server decides every action under lock: the card only asks, shows, and never sends twice at once.
 * State only: roles, never identities, media or tokens.
 */
import { failureText, localDateTime, requestJson, validReason } from './json.js';

export const CHANNEL_TEXT = { rtc: 'جلسة أنيس', rtc_unavailable: 'جلسة أنيس (غير متاحة مؤقتًا)', link: 'رابط خارجي', none: 'لا توجد جلسة عن بُعد حاليًا' };
export const STATUS_TEXT = { none: 'لم تُجهَّز بعد', provisioned: 'جاهزة', live: 'جارية', ending: 'جارٍ الإنهاء', ended: 'انتهت' };
export const END_REASON_TEXT = {
    deadline: 'انتهاء الوقت', admin: 'إنهاء إداري', booking_cancelled: 'إلغاء الحجز', rescheduled: 'إعادة الجدولة',
    reassigned: 'إعادة الإسناد', closed: 'إغلاق الحجز', provider_ineligible: 'عدم أهلية المرشد',
    switched_to_link: 'التحويل إلى الرابط الخارجي', rtc_disabled: 'إيقاف التشغيل التقني',
};
export const ROLE_TEXT = { provider: 'المرشد', beneficiary: 'المستفيد' };

export const REASON_TEXT = 'اكتب السبب، من ١٠ إلى ٥٠٠ حرف.';
export const PERMANENT_TEXT = 'التحويل نهائي لهذا الحجز ولا يمكن العودة إلى جلسة أنيس.';
export const END_CONFIRM_TEXT = 'إنهاء جلسة أنيس لهذا الحجز؟ يُفصل الطرفان، ولا يمكن الدخول إليها بعد ذلك.';

/** After R10 answers 202, R11 is read again at most FOLLOW_LIMIT times, FOLLOW_INTERVAL_MS apart. */
export const FOLLOW_INTERVAL_MS = 2000;
export const FOLLOW_LIMIT = 15;

/** "5 دقائق" or "15 دقيقة". */
export function minutesText(minutes) {
    return `${minutes} ${minutes >= 3 && minutes <= 10 ? 'دقائق' : 'دقيقة'}`;
}

/**
 * What the card shows for one R11 answer.
 *
 * @param {object} state  R11 body
 * @param {string} timeZone
 */
export function adminView(state, timeZone) {
    const meeting = state?.meeting ?? null;
    const fallback = state?.fallback ?? {};
    const status = meeting?.status ?? null;
    const extended = Number(meeting?.extended_seconds ?? 0);
    const roles = Array.isArray(meeting?.connected_roles) ? meeting.connected_roles : [];

    return {
        badge: status === null ? { text: CHANNEL_TEXT[state?.channel] ?? '—', tone: 'wait' }
            : { text: STATUS_TEXT[status] ?? status, tone: status === 'live' ? 'ok' : status === 'ended' ? '' : 'wait' },
        channel: CHANNEL_TEXT[state?.channel] ?? '—',
        status: status === null ? 'لم تُجهَّز بعد' : (STATUS_TEXT[status] ?? status),
        ends: meeting ? localDateTime(meeting.effective_ends_at, timeZone) : '—',
        extension: extended > 0 ? minutesText(Math.round(extended / 60)) : 'لا يوجد',
        connected: roles.length > 0 ? roles.map((role) => ROLE_TEXT[role] ?? role).join('، ') : 'لا أحد',
        reason: meeting?.end_reason ? (END_REASON_TEXT[meeting.end_reason] ?? meeting.end_reason) : '—',
        note: meeting?.end_unverified ? 'لم يُتحقق بعد من إنهاء الاجتماع، والنظام يعيد المحاولة.' : '',
        canEnd: status === 'provisioned' || status === 'live',
        canSwitch: fallback.available === true,
        switched: fallback.link_form_enabled === true,
    };
}

/**
 * Read until done() or the limit: one read at a time, the next only after the answer.
 *
 * @param {() => Promise<object>} read
 * @param {(value: object) => boolean} done
 * @param {{interval?: number, limit?: number, wait?: (ms: number) => Promise<void>}} [options]
 * @returns {Promise<{done: boolean, value: object|null}>}
 */
export async function followUntil(read, done, { interval = FOLLOW_INTERVAL_MS, limit = FOLLOW_LIMIT, wait = sleep } = {}) {
    let value = null;
    for (let attempt = 0; attempt < limit; attempt += 1) {
        await wait(interval);
        value = await read();
        if (done(value)) {
            return { done: true, value };
        }
    }

    return { done: false, value };
}

/** The card's calls, without the DOM. One action at a time. */
export class MeetingCardController {
    /**
     * @param {{urls: {state: string, end: string, switch: string}, csrfToken: string, fetchImpl?: typeof fetch,
     *   confirm?: (text: string) => boolean, wait?: (ms: number) => Promise<void>}} options
     */
    constructor({ urls, csrfToken, fetchImpl, confirm = (text) => globalThis.confirm(text), wait = sleep }) {
        this.urls = urls;
        this.csrfToken = csrfToken;
        this.fetchImpl = fetchImpl;
        this.confirm = confirm;
        this.wait = wait;
        this.busy = false;
    }

    /** R11. */
    load() {
        return requestJson('GET', this.urls.state, { fetchImpl: this.fetchImpl });
    }

    /**
     * R9.
     *
     * @returns {Promise<{outcome: 'busy'|'invalid'|'cancelled'|'failed'|'done', text: string}>}
     */
    async end(reason) {
        return this.#once(async () => {
            if (!validReason(reason)) {
                return { outcome: 'invalid', text: REASON_TEXT };
            }
            if (!this.confirm(END_CONFIRM_TEXT)) {
                return { outcome: 'cancelled', text: '' };
            }
            const result = await this.#post(this.urls.end, { reason: reason.trim() });
            if (!result.ok) {
                return { outcome: 'failed', text: failureText(result, 'تعذّر إنهاء الجلسة.') };
            }

            return { outcome: 'done', text: result.data.verified ? 'أُنهيت الجلسة.' : 'طُلب إنهاء الجلسة، وجارٍ التحقق منه.' };
        });
    }

    /**
     * R10 (N-04): the reason and the explicit permanent confirmation are both required. On 202 the
     * card follows R11 until the switch is verified, then the page reloads to open the LNK form.
     *
     * @returns {Promise<{outcome: 'busy'|'invalid'|'cancelled'|'failed'|'verified'|'unverified', text: string}>}
     */
    async switchToLink(reason, confirmed, onPending = () => {}) {
        return this.#once(async () => {
            if (!validReason(reason)) {
                return { outcome: 'invalid', text: REASON_TEXT };
            }
            if (confirmed !== true) {
                return { outcome: 'invalid', text: 'أكّد أن التحويل نهائي قبل المتابعة.' };
            }
            if (!this.confirm(PERMANENT_TEXT)) {
                return { outcome: 'cancelled', text: '' };
            }
            const result = await this.#post(this.urls.switch, { reason: reason.trim(), confirm_permanent: true });
            if (!result.ok) {
                return { outcome: 'failed', text: failureText(result, 'تعذّر التحويل إلى الرابط الخارجي.') };
            }
            if (result.status === 200 && result.data.verified === true) {
                return { outcome: 'verified', text: 'تم التحويل. يمكنك الآن إضافة الرابط الخارجي.' };
            }
            onPending('جارٍ التحقق من إنهاء الجلسة قبل فتح نموذج الرابط…');
            const followed = await followUntil(
                async () => (await this.load()).data,
                (state) => state?.fallback?.link_form_enabled === true,
                { wait: this.wait },
            );

            return followed.done
                ? { outcome: 'verified', text: 'تم التحويل. يمكنك الآن إضافة الرابط الخارجي.' }
                : { outcome: 'unverified', text: 'لم يكتمل التحقق من الإنهاء بعد، فيبقى نموذج الرابط مغلقًا. حدّث الصفحة لاحقًا أو أعد المحاولة.' };
        });
    }

    async #once(action) {
        if (this.busy) {
            return { outcome: 'busy', text: '' };
        }
        this.busy = true;
        try {
            return await action();
        } finally {
            this.busy = false;
        }
    }

    #post(url, body) {
        return requestJson('POST', url, { body, csrfToken: this.csrfToken, fetchImpl: this.fetchImpl });
    }
}

/**
 * Wire the card in the page. Text goes in through textContent only.
 *
 * @param {HTMLElement} root  [data-rtc-admin]
 * @param {{csrfToken: string, reload?: () => void}} options
 */
export function mountMeetingCard(root, { csrfToken, reload = () => globalThis.location.reload() }) {
    const controller = new MeetingCardController({
        urls: { state: root.dataset.stateUrl, end: root.dataset.endUrl, switch: root.dataset.switchUrl },
        csrfToken,
    });
    const timeZone = root.dataset.timeZone;
    const field = (name) => root.querySelector(`[data-field="${name}"]`);
    const forms = { end: root.querySelector('form[data-action="end"]'), switch: root.querySelector('form[data-action="switch"]') };
    const say = (text) => { field('message').textContent = text; };
    const setBusy = (busy) => Object.values(forms).forEach((form) => form.querySelectorAll('button, textarea, input').forEach((input) => { input.disabled = busy; }));

    const render = (state) => {
        const view = adminView(state, timeZone);
        const badge = field('badge');
        badge.textContent = view.badge.text;
        badge.className = `pill ${view.badge.tone}`.trim();
        for (const name of ['channel', 'status', 'ends', 'extension', 'connected', 'reason']) {
            field(name).textContent = view[name];
        }
        if (view.note !== '') {
            say(view.note);
        }
        forms.end.hidden = !view.canEnd;
        forms.switch.hidden = !view.canSwitch;
    };

    const refresh = async () => {
        const result = await controller.load();
        if (result.ok) {
            render(result.data);
        } else {
            say(failureText(result, 'تعذّرت قراءة حالة الجلسة. حدّث الصفحة.'));
        }
    };

    forms.end.addEventListener('submit', async (event) => {
        event.preventDefault();
        setBusy(true);
        const outcome = await controller.end(forms.end.elements.reason.value);
        setBusy(false);
        if (outcome.text !== '') {
            say(outcome.text);
        }
        if (outcome.outcome === 'done') {
            forms.end.reset();
            await refresh();
        }
    });

    forms.switch.addEventListener('submit', async (event) => {
        event.preventDefault();
        setBusy(true);
        const outcome = await controller.switchToLink(forms.switch.elements.reason.value, forms.switch.elements.confirm_permanent.checked, say);
        if (outcome.text !== '') {
            say(outcome.text);
        }
        if (outcome.outcome === 'verified') {
            reload();

            return;
        }
        setBusy(false);
        await refresh();
    });

    refresh();
}

function sleep(ms) {
    return new Promise((resolve) => { setTimeout(resolve, ms); });
}
