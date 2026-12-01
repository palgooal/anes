/*
 * The booking journey in the site's booking modal: slot, beneficiary data, WhatsApp
 * code, confirmation. Display only: every rule and every check is on the server.
 */

const $ = (id) => document.getElementById(id);
const FIELDS = ['name', 'email', 'phone', 'city', 'hospital', 'age', 'gender'];
const toArabic = (value) => String(value).replace(/\d/g, (d) => '٠١٢٣٤٥٦٧٨٩'[d]);
const toLatin = (value) => String(value)
    .replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 1632)
    .replace(/[۰-۹]/g, (d) => d.charCodeAt(0) - 1776);
const clock = (seconds) => toArabic(`${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`);

export const config = JSON.parse($('booking-config')?.textContent || '{"open":false,"demo":false,"services":[]}');

/** @param {{dayLabel: (d: Date) => string, hijri: (d: Date) => string}} format */
export function initBooking({ dayLabel, hijri }) {
    const STEPS = ['m-slot-form', 'm-form', 'm-code-form'];
    let slots = [];
    let slotRequest = 0;
    let busy = false;
    let step = 0;
    let deadline = 0;
    let resendAt = 0;
    let timer = null;

    const day = (local) => new Date(`${local.slice(0, 10)}T12:00:00`);
    const time = (local) => {
        const [hour, minute] = local.slice(11).split(':').map(Number);
        return toArabic(`${hour % 12 || 12}:${String(minute).padStart(2, '0')}`) + (hour < 12 ? ' ص' : ' م');
    };
    const when = (local) => `${dayLabel(day(local))} (${hijri(day(local))}) الساعة ${time(local)}`;
    const selected = () => slots.find((slot) => slot.starts_at === $('m-time').value);

    async function send(url, body) {
        let response;
        try {
            response = await fetch(url, {
                method: body ? 'POST' : 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    ...(body ? { 'Content-Type': 'application/json' } : {}),
                },
                body: body ? JSON.stringify(body) : undefined,
            });
        } catch {
            throw { reason: 'network', message: 'تعذّر الاتصال. تحقق من الإنترنت ثم حاول مجددًا.' };
        }
        const data = await response.json().catch(() => ({}));
        if (response.ok) {
            return data;
        }
        if (response.status === 419) {
            throw { reason: 'session', message: 'انتهت الجلسة. حدّث الصفحة ثم ابدأ الحجز من جديد.' };
        }
        if (response.status === 429 && !data.reason) {
            throw { reason: 'throttle', message: 'محاولات كثيرة خلال وقت قصير. انتظر ثم حاول مجددًا.' };
        }
        throw { reason: data.reason, errors: data.errors, message: data.reason ? data.message : (data.errors ? '' : 'تعذّر إكمال الطلب الآن. حاول مجددًا بعد قليل.') };
    }

    /** One request at a time: a double click can never send twice. */
    async function exclusively(button, task) {
        if (busy) {
            return;
        }
        busy = true;
        button.disabled = true;
        try {
            await task();
        } finally {
            busy = false;
            button.disabled = false;
            tick();
        }
    }

    const alertText = (text = '') => {
        $('m-alert').textContent = text;
        $('m-alert').hidden = !text;
        if (text) {
            $('m-alert').scrollIntoView({ block: 'nearest' });
        }
    };

    function showStep(index) {
        step = index;
        STEPS.forEach((id, i) => { $(id).hidden = i !== index; });
        $('m-ok').hidden = true;
        $('m-steps').hidden = false;
        [...$('m-steps').children].forEach((el, i) => { el.className = i < index ? 'done' : (i === index ? 'on' : ''); });
        $('m-picked').hidden = index === 0;
        $('modal').firstElementChild.scrollTop = 0;
    }

    /* ---------- slot ---------- */

    function fillTimes() {
        const list = slots.filter((slot) => slot.local_start.slice(0, 10) === $('m-day').value);
        $('m-time').replaceChildren(...list.map((slot) => new Option(time(slot.local_start), slot.starts_at)));
    }

    async function loadSlots() {
        const request = ++slotRequest;
        const keep = $('m-time').value;
        slots = [];
        $('m-day').replaceChildren(new Option('جارٍ التحميل…', ''));
        $('m-time').replaceChildren();
        $('m-day').disabled = $('m-time').disabled = $('m-next').disabled = true;
        $('m-none').hidden = true;
        try {
            const data = await send(`${config.slotsUrl}?service=${encodeURIComponent($('m-service').value)}`);
            if (request !== slotRequest) {
                return;
            }
            slots = data.slots;
        } catch (error) {
            if (request === slotRequest) {
                $('m-day').replaceChildren();
                alertText(error.message);
            }
            return;
        }
        const days = [...new Set(slots.map((slot) => slot.local_start.slice(0, 10)))];
        $('m-day').replaceChildren(...days.map((date) => new Option(`${dayLabel(day(date))} (${hijri(day(date))})`, date)));
        const kept = slots.find((slot) => slot.starts_at === keep);
        if (kept) {
            $('m-day').value = kept.local_start.slice(0, 10);
        }
        fillTimes();
        if (kept) {
            $('m-time').value = keep;
        }
        $('m-none').hidden = slots.length > 0;
        $('m-day').disabled = $('m-time').disabled = $('m-next').disabled = slots.length === 0;
    }

    function backToSlots(message) {
        stopTimer();
        showStep(0);
        alertText(message);
        return loadSlots();
    }

    /* ---------- code ---------- */

    function stopTimer() {
        clearInterval(timer);
        timer = null;
        deadline = 0;
    }

    function tick() {
        if (!timer || step !== 2) {
            return;
        }
        const left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        const wait = Math.max(0, Math.ceil((resendAt - Date.now()) / 1000));
        $('m-left').textContent = clock(left);
        $('m-resend').disabled = busy || wait > 0;
        $('m-resend').textContent = wait > 0 ? `إعادة الإرسال بعد ${clock(wait)}` : 'إعادة إرسال الرمز';
        if (left === 0 && !busy) {
            backToSlots('انتهت مهلة حجز الموعد مؤقتًا. بياناتك محفوظة، اختر موعدًا متاحًا ثم أكمل.');
        }
    }

    function codeSent(data) {
        resendAt = Date.now() + data.resend_in * 1000;
        $('m-code-info').textContent = data.code_sent
            ? `أرسلنا رمز التحقق عبر واتساب إلى ${$('m-phone').value.trim()}.`
            : '';
        alertText(data.notice || '');
    }

    function failed(error) {
        if (error.reason === 'slot') {
            return backToSlots('هذا الموعد لم يعد متاحًا. اختر موعدًا آخر، وبياناتك محفوظة.');
        }
        if (error.reason === 'journey' && step === 2) {
            return backToSlots('انتهى الحجز المؤقت لهذا الموعد. اختر موعدًا متاحًا ثم أكمل.');
        }
        return alertText(error.message);
    }

    /* ---------- wiring ---------- */

    $('m-service').addEventListener('change', () => { alertText(); loadSlots(); });
    $('m-day').addEventListener('change', fillTimes);

    $('m-slot-form').addEventListener('submit', (e) => {
        e.preventDefault();
        const slot = selected();
        if (!slot) {
            return;
        }
        alertText();
        $('m-picked').textContent = `${$('m-service').selectedOptions[0].textContent} · ${when(slot.local_start)}`;
        showStep(1);
        $('m-name').focus();
    });
    $('m-back').addEventListener('click', () => { if (!busy) { backToSlots(''); } });
    $('m-change').addEventListener('click', () => { if (!busy) { backToSlots(''); } });

    $('m-form').addEventListener('submit', (e) => {
        e.preventDefault();
        exclusively($('m-submit'), async () => {
            alertText();
            FIELDS.forEach((field) => { $(`me-${field}`).textContent = ''; });
            const body = { service_id: Number($('m-service').value), starts_at: $('m-time').value };
            FIELDS.forEach((field) => { body[field] = toLatin($(`m-${field}`).value.trim()); });
            try {
                const data = await send(config.startUrl, body);
                deadline = Date.now() + data.seconds_left * 1000;
                showStep(2);
                clearInterval(timer);
                timer = setInterval(tick, 1000);
                codeSent(data);
                $('m-code').value = '';
                $('me-code').textContent = '';
                $('m-code').focus();
            } catch (error) {
                const fields = FIELDS.filter((field) => error.errors?.[field]);
                fields.forEach((field) => { $(`me-${field}`).textContent = error.errors[field][0]; });
                if (fields.length) {
                    $(`m-${fields[0]}`).focus();
                } else if (error.errors) {
                    await backToSlots('اختر الموعد من جديد.');
                } else {
                    await failed(error);
                }
            }
        });
    });

    $('m-resend').addEventListener('click', () => exclusively($('m-resend'), async () => {
        try {
            codeSent(await send(config.resendUrl, {}));
        } catch (error) {
            await failed(error);
        }
    }));

    $('m-code-form').addEventListener('submit', (e) => {
        e.preventDefault();
        exclusively($('m-confirm'), async () => {
            alertText();
            $('me-code').textContent = '';
            const code = toLatin($('m-code').value).replace(/\D/g, '');
            if (code.length !== 6) {
                $('me-code').textContent = 'اكتب الرمز المكوّن من 6 أرقام.';
                $('m-code').focus();
                return;
            }
            try {
                const { booking } = await send(config.confirmUrl, { code });
                stopTimer();
                STEPS.forEach((id) => { $(id).hidden = true; $(id).reset(); });
                $('m-steps').hidden = $('m-picked').hidden = true;
                $('m-ok-ref').textContent = booking.reference;
                $('m-ok-service').textContent = `${booking.service} (${booking.method})`;
                $('m-ok-when').textContent = when(booking.local_start);
                $('m-ok').hidden = false;
                $('m-ok').focus();
            } catch (error) {
                if (error.reason === 'code') {
                    $('me-code').textContent = error.message;
                    $('m-code').select();
                } else {
                    await failed(error);
                }
            }
        });
    });

    /** Open the journey, on one service when it is known. */
    return function open(serviceId) {
        $('m-demo').hidden = !config.demo;
        $('modal').hidden = false;
        $('m-close').focus();
        if (serviceId === undefined && step === 2 && deadline > Date.now()) {
            return; // A hold is still waiting for its code: resume it.
        }
        stopTimer();
        showStep(0);
        alertText();
        $('m-service').replaceChildren(...config.services.map((service) => new Option(service.name, service.id)));
        if (serviceId !== undefined) {
            $('m-service').value = String(serviceId);
        }
        loadSlots();
    };
}
