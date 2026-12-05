ANIS-RTC — RTC-00 Conditional Acceptance & RTC-01 Authorization
أعتمد بصفتي مالك المشروع نتائج RTC-00 من حيث المبدأ، مع التصحيحات التالية، وأوافق على بدء RTC-01 للدراسة والتوثيق فقط.
1. Scope Governance
أعتمد النتائج التالية:

* نظام الاتصال الداخلي خارج نطاق MVP الموثق حاليًا.
* ANIS-RTC يمثل توسعة للنطاق.
* يلزم إعداد Draft ANIS-CR-004.
* موافقة مالك المشروع على الدراسة لا تعني موافقة الجمعية على التنفيذ.
* DEV-PND-04 يبقى Pending Association Approval.
* تسجيل الجلسات متطلب مقترح وليس متطلبًا معتمدًا.
* لا يؤثر مسار RTC على استمرار تنفيذ LNK أو مسار إطلاق MVP.

تحقق من حالة اعتماد وثيقة النطاق نفسها، وميّز بين النطاق الموثق والنطاق المعتمد رسميًا من الجمعية.
2. RTC-00 Required Corrections
RTC-F01 — Transaction Boundaries
صحح اقتراح إلغاء صلاحية الغرف داخل معاملات قاعدة البيانات.
لا تنفذ اتصالات RTC الخارجية داخل معاملات الحجوزات باعتبارها عمليات قابلة للتراجع.
ادرس:

* Local authorization state.
* Transactional Outbox.
* Idempotent operations.
* After-commit processing.
* Retry and reconciliation.
* Immediate participant revocation.
* Fail-closed behavior.
* Revocation latency.

RTC-F02 — RTC Access Tokens
لا تعتمد إعادة استخدام آلية OTP لإنشاء RTC Access Tokens.
ادرس رموز الوصول الخاصة بمزود الاتصال، مع:

* Room-scoped authorization.
* Participant identity.
* Limited permissions.
* Short expiration.
* Replay protection where supported.
* Server-side issuance.
* Revalidation on reconnect.
* Active participant removal.

لا تعتمد انتهاء صلاحية Token وحده باعتباره ضمانًا لفصل اتصال قائم.
RTC-F03 — Concurrency
اعتبر 10 جلسات متزامنة حدًا نظريًا للحجوزات وفق الافتراضات الحالية، وليس حدًا مثبتًا لاتصالات RTC.
ادرس:

* Concurrent rooms.
* Concurrent participants.
* Multiple devices and tabs.
* Reconnection.
* TURN relay usage.
* Recording workloads.
* Peak bandwidth.

RTC-F04 — Signaling
لا تعتبر غياب Laravel Broadcasting أو Reverb أو Pusher فجوة تستلزم إضافة أحدها تلقائيًا.
حدد ما يوفره مزود RTC من Signaling وما يحتاجه Laravel بصورة مستقلة.
RTC-F05 — Source Verification
راجع صفحات SRS الأصلية بصريًا في الأقسام المتعلقة بالجلسات عن بُعد والخصوصية والتسجيل.
لا تعتمد النص العربي المشوه الناتج عن PDF extraction كدليل نهائي على غياب المتطلبات.
RTC-F06 — Encryption
ميّز بين:

* Encryption in transit.
* Encryption at rest.
* End-to-end encryption.
* Server-side recording.
* Encryption key management.

ادرس التعارضات المحتملة بين E2EE وتسجيل الجلسات دون اعتماد حل تقني الآن.
RTC-F07 — Independent Join Policy
اقترح سياسة مستقلة لدخول غرف RTC تستفيد من قواعد الحجوزات والصلاحيات الحالية.
لا تعدّل Booking::acceptsMeetingLink() أو سلوك LNK المعتمد لتلبية متطلبات RTC.
3. RTC-01 Requirements Pack
أعد مسودة متطلبات ANIS-RTC تشمل:

* RTC-FR: Functional Requirements.
* RTC-NFR: Non-functional Requirements.
* RTC-BR: Business Rules.
* RTC-SEC: Security Requirements.
* RTC-PRV: Privacy Requirements.
* RTC-AC: Acceptance Criteria.

غطِّ المتطلبات التالية:

* الاتصال الصوتي.
* الاتصال المرئي.
* جلسات فردية.
* اختيار أجهزة الصوت والكاميرا.
* فحص الأجهزة قبل الدخول.
* إدارة الغرف.
* صلاحيات الدخول.
* وقت الدخول المسموح.
* منع المشاركين غير المصرح لهم.
* إعادة الاتصال.
* إنهاء الجلسة.
* إلغاء صلاحية الدخول عند الإلغاء وإعادة الجدولة وإعادة الإسناد والإغلاق.
* فصل المشاركين عند سحب الصلاحية.
* دعم الجوال والمتصفحات.
* دعم RTL.
* استخدام الرابط الخارجي كخيار بديل.
* التسجيل والتخزين كمتطلبات مشروطة بموافقة الجمعية.
* مراقبة الجودة والأخطاء.
* استمرارية الخدمة.

لكل متطلب حدد:

* ID.
* Description.
* Source.
* Priority.
* Dependencies.
* Acceptance Criteria.
* Approval Status.
* Decision Owner.

4. Unified Communication Architecture
ادرس تصور Session Communication Manager باعتباره طبقة منطقية مستقلة تدعم:

* External Meeting Link.
* RTC Audio.
* RTC Video.

مع Recording Service اختياري وفق السياسة المعتمدة.
الهدف هو تقليل الارتباط بمزود واحد والمحافظة على محرك الحجوزات الحالي.
هذا تصور مقترح للدراسة، وليس تصميمًا معماريًا معتمدًا.
5. Draft ANIS-CR-004
أعد طلب تغيير نطاق يتضمن:

* Current scope.
* Proposed scope.
* Business justification.
* Functional impact.
* Technical impact.
* Security and privacy impact.
* Infrastructure impact.
* Financial impact.
* Operational impact.
* Dependencies.
* Risks.
* Exclusions.
* Required approvals.
* Impact on MVP launch.

الحالة:
Draft — Pending Owner Review & Association Approval.
لا تعتمد طلب التغيير بالنيابة عن الجمعية.
6. Decision Matrix
حوّل الأسئلة الاثني عشر الواردة في RTC-00 إلى سجل قرارات منظم.
لكل قرار:

* Decision ID.
* Question.
* Available options.
* Advantages and disadvantages.
* Recommended option with justification.
* Impact.
* Approval authority.
* Status.

ميّز بين قرارات مالك المشروع والقرارات التي تحتاج اعتماد الجمعية أو مراجعة قانونية.
لا تعتبر التوصيات قرارات معتمدة.
7. Documentation
اقترح المسودات التالية:

* ANIS-RTC-001 — Requirements.
* ANIS-RTC-002 — Architecture & Technology Evaluation.
* ANIS-RTC-003 — Privacy, Recording & Retention.
* ANIS-RTC-004 — Traceability & Acceptance.

أعد في هذه المرحلة مسودة المتطلبات وطلب التغيير وسجل القرارات فقط.
احفظ المسودات خارج المستودع للمراجعة، ولا تعدّل الوثائق الرسمية قبل اعتمادها.
8. Restrictions

* لا تعديل للكود أو الاختبارات.
* لا تثبيت مكتبات أو SDKs.
* لا اعتماد مزود اتصال.
* لا تنفيذ POC.
* لا شراء أو إعداد سيرفر.
* لا اعتماد سياسة تسجيل.
* لا تعديل قاعدة البيانات.
* لا تعديل إعدادات Demo.
* لا مساس بحجز UAT-03.
* لا تعديل السكربتات أو المهام المجدولة.
* لا إيقاف Demo Server.
* لا تغيير معايير قبول LNK.
* لا Commit أو Push أو Deployment.

9. Required Deliverables
قدّم:

1. RTC-00 Corrections Report.
2. RTC-01 Requirements Draft.
3. Draft ANIS-CR-004.
4. Decision Matrix.
5. Association Approval Questions.
6. Updated Dependencies and Risks.
7. Recommended Next Step.

توقف بعد تقديم التقرير والمسودات، وانتظر مراجعة مالك المشروع قبل الانتقال إلى RTC-02.
