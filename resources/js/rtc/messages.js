/**
 * Arabic text of the meeting page (ANIS-RTC-005-FRONTEND 3 and 4). Codes come from the server
 * (CONTRACTS 3.2 to 3.4) or from the client; an unknown code falls back to a generic message,
 * so nothing technical (a token, an identity, a room name) is ever shown.
 */

export const ERROR_MESSAGES = {
    not_found: 'الاجتماع غير متاح.',
    too_early: 'لم يحن موعد الجلسة بعد. يمكنك الدخول عند بدء الموعد.',
    ended: 'انتهت الجلسة.',
    switched_to_link: 'نُقلت الجلسة إلى رابط خارجي. افتح لوحة التحكم لعرض الرابط.',
    ineligible: 'لا يمكن الدخول إلى هذه الجلسة حاليًا. تواصل مع الإدارة.',
    media_unavailable: 'خدمة الاتصال غير متاحة الآن. حاول بعد قليل، وإن استمر ذلك فتواصل مع الإدارة.',
    not_connected: 'لم يكتمل الاتصال بالاجتماع. أعد المحاولة.',
    identity_mismatch: 'لم يكتمل الاتصال بالاجتماع. أعد المحاولة.',
    expired: 'انتهت مهلة الاتصال. أعد الدخول.',
    invalid_request: 'تعذّر إرسال الطلب. أعد تحميل الصفحة.',
    forbidden_origin: 'تعذّر إرسال الطلب. أعد تحميل الصفحة.',
    throttled: 'محاولات كثيرة متتالية. انتظر قليلًا ثم أعد المحاولة.',
    session_expired: 'انتهت جلسة الدخول. سجّل الدخول مرة أخرى.',
    network: 'تعذّر الاتصال بالخادم. تحقق من اتصالك بالإنترنت ثم أعد المحاولة.',
    signal_failed: 'تعذّر الاتصال بخدمة الاجتماع. أعد المحاولة بعد قليل.',
    unsupported: 'متصفحك لا يدعم الاتصال المرئي. استخدم أحدث إصدار من Chrome أو Edge أو Safari أو Firefox.',
    insecure: 'لا يمكن فتح الاجتماع من هذا العنوان. افتح الصفحة من رابط المنصة الرسمي.',
};

/** The end of a meeting by the generation's end_reason (RtcProvisioner::END_REASONS). */
export const END_MESSAGES = {
    deadline: 'انتهى وقت الجلسة.',
    admin: 'أنهت الإدارة هذه الجلسة.',
    booking_cancelled: 'أُلغي هذا الموعد، ولم تعد الجلسة متاحة.',
    rescheduled: 'تغيّر موعد هذه الجلسة. راجع موعدك الجديد في لوحة التحكم.',
    reassigned: 'تغيّر المرشد المسؤول عن هذا الموعد. راجع لوحة التحكم.',
    closed: 'أُغلق هذا الموعد، ولم تعد الجلسة متاحة.',
    provider_ineligible: 'لم تعد هذه الجلسة متاحة. تواصل مع الإدارة.',
    switched_to_link: 'نُقلت الجلسة إلى رابط خارجي. افتح لوحة التحكم لعرض الرابط.',
    rtc_disabled: 'الجلسة المدمجة غير متاحة مؤقتًا. ستتواصل معك الجمعية.',
};

export const CHANNEL_MESSAGES = {
    link: 'نُقلت هذه الجلسة إلى رابط اجتماع خارجي. افتح لوحة التحكم لعرض الرابط.',
    rtc_unavailable: 'الجلسة المدمجة غير متاحة مؤقتًا. ستتواصل معك الجمعية.',
    none: 'لا تتوفر جلسة اجتماع لهذا الحجز الآن.',
};

export const ROLE_LABELS = { provider: 'المرشد', beneficiary: 'المستفيد' };

export const STATUS_TEXT = {
    waiting: 'لم يحن موعد الدخول بعد.',
    ready: 'يمكنك الدخول إلى الجلسة الآن.',
    connecting: 'جارٍ الاتصال…',
    activating: 'جارٍ تجهيز الصوت والصورة…',
    live: 'أنت في الجلسة.',
    reconnecting: 'انقطع الاتصال. جارٍ إعادة الاتصال…',
    lost: 'تعذّر الاتصال. يمكنك إعادة الدخول.',
    left: 'غادرت الجلسة. يمكنك العودة قبل انتهاء موعدها.',
    permission_denied: 'لم يُسمح باستخدام الكاميرا أو الميكروفون. اسمح بهما من إعدادات المتصفح (رمز القفل بجانب العنوان) ثم أعد المحاولة.',
};

/** @param {string|undefined|null} code */
export function errorMessage(code) {
    return ERROR_MESSAGES[code] ?? ERROR_MESSAGES.not_found;
}

/** @param {string|undefined|null} reason */
export function endMessage(reason) {
    return END_MESSAGES[reason] ?? ERROR_MESSAGES.ended;
}

/**
 * The placeholder shown while the other party is not in the room.
 *
 * @param {'provider'|'beneficiary'} role  the viewer's role
 * @param {boolean} hasLeft  whether the other party was in the room and left
 */
export function remoteAbsentText(role, hasLeft) {
    const other = role === 'provider' ? 'beneficiary' : 'provider';
    const label = ROLE_LABELS[other];

    return hasLeft ? `غادر ${label} الجلسة.` : `بانتظار دخول ${label}…`;
}
