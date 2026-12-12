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

/** The "connection lost" view (FRONTEND 3; RTC-07 F5). */
export const LOST_TEXT = {
    second_tab: 'فُتحت الجلسة في نافذة أو جهاز آخر.',
    second_tab_action: 'العودة إلى الجلسة هنا',
    unknown: 'تعذّر التحقق من حالة الجلسة الآن. يمكنك إعادة المحاولة.',
    retry_action: 'إعادة المحاولة',
    rejoin_action: 'إعادة الدخول',
};

/** The device check and the in-call device switch (FRONTEND 2.3, 2.4 and 3; RTC-07 F2). */
export const DEVICE_TEXT = {
    ready: 'الكاميرا والميكروفون جاهزان.',
    ready_audio: 'الميكروفون جاهز.',
    camera_refused: 'تعذّر استخدام الكاميرا، والميكروفون جاهز. يمكنك المتابعة بالصوت فقط، أو السماح بالكاميرا ثم إعادة التجربة.',
    not_found: 'لم يُعثر على الجهاز المختار أو على ميكروفون متصل. صِل الجهاز أو اختر جهازًا آخر.',
    busy: 'الجهاز مستخدم في برنامج آخر. أغلق البرنامج ثم أعد المحاولة.',
    failed: 'تعذّر تشغيل الجهاز. أعد المحاولة.',
    switched: 'تم تغيير الجهاز.',
    switch_failed: 'تعذّر الانتقال إلى هذا الجهاز، وتستمر الجلسة بالجهاز السابق.',
    unsupported: 'لا يتيح متصفحك اختيار السماعة من الصفحة.',
    recovered: 'انقطع أحد الأجهزة المستخدمة، فانتقلت الجلسة إلى الجهاز الافتراضي.',
    device_error: 'حدث خطأ في أحد الأجهزة، والجلسة مستمرة. افتح «الأجهزة» لاختيار جهاز آخر.',
    tone_failed: 'تعذّر تشغيل الصوت التجريبي على هذا الجهاز.',
};

/** The countdown (FRONTEND 2.5 and 5; RTC-07 F3): the text changes with the colour. */
export const COUNTDOWN_TEXT = {
    normal: 'الوقت المتبقي',
    warn: 'أقل من 5 دقائق',
    danger: 'أقل من دقيقة',
    over: 'جارٍ إنهاء الجلسة…',
    announce_warn: 'بقيت 5 دقائق على انتهاء الجلسة.',
    announce_danger: 'بقيت دقيقة واحدة على انتهاء الجلسة.',
};

/**
 * The extension (FRONTEND 2.5; CONTRACTS 3.4; F3-D3): the page's own wording for each R5 code, so
 * the guide reads "المرشد" as everywhere on the page. The server's messages are unchanged.
 */
export const EXTENSION_TEXT = {
    pending: 'جارٍ التمديد…',
    choose: 'اختر مدة التمديد.',
    retry: 'تعذّر إرسال طلب التمديد. أعد المحاولة، ولن يُحتسب الطلب مرتين.',
    not_provider: 'تمديد الجلسة متاح للمرشد فقط.',
    window_not_open: 'يُتاح التمديد في الدقائق الخمس الأخيرة من الجلسة.',
    final_seconds: 'لا يمكن تمديد الجلسة في ثوانيها الأخيرة.',
    already_extended: 'استُخدم التمديد المسموح لهذه الجلسة.',
    ended: 'انتهت الجلسة، ولا يمكن تمديدها.',
    conflict: 'لا يمكن تمديد الجلسة لتعارضها مع موعد آخر للمرشد.',
    unavailable: 'لا يمكن تمديد الجلسة خارج أوقات توفر المرشد.',
    invalid_minutes: 'مدة التمديد غير مسموحة.',
    not_confirmed: 'تعذّر تأكيد التمديد، وتنتهي الجلسة في موعدها.',
    failed: 'تعذّر تمديد الجلسة.',
};

/** @param {string} time  hh:mm of the new end */
export function extendedText(time) {
    return `مُدّدت الجلسة. الوقت الجديد للانتهاء: ${time}.`;
}

/**
 * The beneficiary's notice (FRONTEND 2.5; RTC-EXT-06).
 *
 * @param {string} duration  e.g. "10 دقائق"
 * @param {string} time  hh:mm of the new end
 */
export function extensionNoticeText(duration, time) {
    return `مدّد المرشد الجلسة ${duration}. الوقت الجديد للانتهاء: ${time}.`;
}

/** @param {string|undefined|null} code */
export function extensionMessage(code) {
    return EXTENSION_TEXT[code] ?? (ERROR_MESSAGES[code] ?? EXTENSION_TEXT.failed);
}

/** Where each browser keeps the camera and microphone permission (FRONTEND 3). */
export const PERMISSION_HELP = {
    chrome: 'اضغط رمز إعدادات الموقع بجانب عنوان الصفحة، واسمح بالكاميرا والميكروفون، ثم أعد التجربة.',
    edge: 'اضغط رمز القفل بجانب عنوان الصفحة، واختر «أذونات هذا الموقع»، واسمح بالكاميرا والميكروفون، ثم أعد التجربة.',
    firefox: 'اضغط رمز الكاميرا أو الميكروفون في شريط العنوان، وأزل الحظر، ثم أعد التجربة.',
    safari: 'من قائمة Safari افتح «إعدادات هذا الموقع»، واسمح بالكاميرا والميكروفون، ثم أعد تحميل الصفحة.',
    other: 'اسمح للصفحة باستخدام الكاميرا والميكروفون من إعدادات المتصفح، ثم أعد التجربة.',
};

/**
 * The help shown when the camera or the microphone was refused.
 *
 * @param {'edge'|'chrome'|'firefox'|'safari'|'other'} family
 * @param {boolean} cameraOnly  the microphone works; only the camera was refused
 */
export function permissionHelp(family, cameraOnly) {
    const steps = PERMISSION_HELP[family] ?? PERMISSION_HELP.other;

    return cameraOnly ? `${DEVICE_TEXT.camera_refused} ${steps}` : `لم يُسمح باستخدام الميكروفون أو الكاميرا. ${steps}`;
}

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
