# ANIS-SERVICES-003 — مصفوفة تتبع التنفيذ (B1 إلى B6، وE0 إلى E6)

| البند | القيمة |
|---|---|
| المسار | `docs/03-design/ANIS-SERVICES-003-TRACEABILITY.md` |
| الإصدار | 0.13.13 |
| التاريخ | 2026-12-05 |
| الحالة | Draft — Pending Owner Review |
| المتطلبات | ANIS-SERVICES-001 الإصدار 1.0.0 (172 بندًا: 36 FR، و61 BR، و40 AC، و16 ERR، و7 FUT، و6 ASM، و6 Q) |
| التصميم | ANIS-SERVICES-002 الإصدار 1.0.0 |
| الكود | `8615825` (B6)، ثم `34a8547` (T02-01a، القسم 11.1)، ثم `e18b1f9` المنشور حاليًا للعرض (DEP-01، القسم 12.8) |

> **حدود هذه الوثيقة:** تربط كل بند بالتنفيذ والاختبارات التي تثبته. لا تغيّر أي متطلب ولا قرار، ولا تعتمد شيئًا.
> اختبارات التزامن (CC) تعمل على MariaDB 10.11 معزولة فقط، وتُتخطى على SQLite. محرك الإنتاج وإصداره غير متحقق منهما (T02-01).
> **التجربة اليدوية (UAT-01 إلى UAT-35)** نفّذها صاحب المشروع على قاعدة `anis` المحلية واعتمد انتهاءها في 2026-11-29 دون مشكلات وظيفية مانعة (القسم 8).
> **الإغلاق التقني لـ B6** اعتمده صاحب المشروع في 2026-11-30 بعد نتائج Windows (القسم 11). هذا اعتماد داخلي لأغراض التطوير، لا اعتماد الجمعية، والبنود المؤجلة والمخاطر المحالة باقية كما هي.

---

## 1. الاصطلاحات

**الحالة:**

| الرمز | المعنى |
|---|---|
| ✅ | منفّذ ومثبت باختبار آلي |
| ✅م | منفّذ، ومثبت بالمراجعة أو الفحص البصري، لا باختبار آلي مستقل |
| ✅آ | Automated Verification Passed — Manual Acceptance Pending: منفّذ ومثبت باختبار آلي، والقبول اليدوي لصاحب المشروع لم يُجرَ |
| ⏳ | مؤجل عمدًا بنص المتطلب أو القرار، مع المرحلة المحددة |
| 📋 | ضبط إجرائي، لا تقني (قائمة فحص الإطلاق أو الإجراءات) |
| ⚠️ | فجوة مثبتة بين المتطلب والتنفيذ |
| — | بند مرجعي (افتراض أو سؤال) |

**رموز الاختبارات** (المسار `tests/Feature/...`):

| الرمز | الملف | الدفعة |
|---|---|---|
| CS | `Catalog/CatalogSchemaTest` | B1 |
| CM | `Catalog/CatalogMigrationsTest` | B1 |
| SM | `Catalog/ServiceModelTest` | B1 |
| PM | `Catalog/ServiceProviderModelTest` | B1 |
| AM | `Catalog/AuditLogModelTest` | B1 |
| CA | `Catalog/CatalogAuthorizationTest` | B1 |
| SW | `Catalog/ServiceManagerWriteTest` | B2 |
| SS | `Catalog/ServiceManagerStatusTest` | B2 |
| SO | `Catalog/ServiceManagerOrderTest` | B2 |
| SA | `Catalog/ServiceManagerAuthorizationTest` | B2 |
| AR | `Catalog/AuditLogRecordTest` | B2 |
| AS | `Catalog/ActiveServicesTest` | B2 |
| PP | `Catalog/ProviderProfileTest` | B3 |
| PE | `Catalog/ProviderEligibilityTest` | B3 |
| PA | `Catalog/ProviderManagerAuthorizationTest` | B3 |
| RT | `Http/Controllers/Staff/Catalog/CatalogRoutesTest` | B4 |
| SH | `Http/Controllers/Staff/Catalog/ServiceHttpTest` | B4 |
| PH | `Http/Controllers/Staff/Catalog/ProviderHttpTest` | B4، وB6 |
| VW | `Http/Controllers/Staff/Catalog/CatalogViewsTest` | B5 |
| DS | `Seeders/DemoDataSeederTest` | ANIS-SEC-01، وB6 |
| DB | `Seeders/DatabaseSeederTest` | ANIS-SEC-01 |
| CC | `Catalog/CatalogConcurrencyTest` (MariaDB فقط) | B6 |
| CF | `Http/Controllers/Staff/Catalog/CatalogFailureTest` (داخل معاملة الاختبار) | B6.7، وB6.8 |
| CT | `Http/Controllers/Staff/Catalog/CatalogFailureTopLevelTest` (معاملة رئيسية حقيقية، دون معاملة اختبار خارجية) | B6.8 |
| OF | `Catalog/OperationalFailureTest` | B6.8 |
| UAT | التجربة اليدوية لصاحب المشروع على `anis` المحلية (القسم 8) | B6 |

---

## 2. الملخص

| الفئة | العدد | ✅ | ✅م | ⏳ | 📋 | ⚠️ | — |
|---|---|---|---|---|---|---|---|
| FR | 36 | 35 | 0 | 1 | 0 | 0 | 0 |
| BR | 61 | 55 | 3 | 1 | 2 | 0 | 0 |
| AC | 40 | 39 | 1 | 0 | 0 | 0 | 0 |
| ERR | 16 | 16 | 0 | 0 | 0 | 0 | 0 |
| FUT | 7 | 0 | 0 | 7 | 0 | 0 | 0 |
| ASM | 6 | 3 | 0 | 2 | 0 | 0 | 1 |
| Q | 6 | 0 | 0 | 0 | 0 | 0 | 6 |
| **المجموع** | **172** | **148** | **4** | **11** | **2** | **0** | **7** |

حُسبت الأعداد آليًا من جداول هذه الوثيقة، وطوبقت مع قائمة المعرّفات في ANIS-SERVICES-001 (172 بندًا، لا ناقص ولا زائد). البند ذو الحالتين يُحسب بحالته الأولى: SVC-FR-92 (المصدر منفّذ، والربط بالقنوات مؤجل)، وSVC-BR-81 (منفّذ تقنيًا، وإدخال بيانات الإطلاق إجرائي).

**لا فجوة مثبتة مفتوحة.** أُغلقت في B6.7 الفجوة الوحيدة SVC-ERR-16 (القسم 4)، ومعها رسالة غياب قفل الكتالوج. **بند ما قبل الإطلاق المفتوح:** SVC-FR-93.
**الثغرة المغلقة في B6:** SVC-BR-30 وSVC-AC-19 لم يكن لهما اختبار مباشر، فأُضيف في PH.

---

## 3. المتطلبات الوظيفية وقواعد الأعمال

### 3.1 القائمة والإنشاء والتعديل (الأقسام 3 إلى 5)

| المعرّف | الحالة | التنفيذ | الدليل |
|---|---|---|---|
| SVC-BR-00 | ✅ | `ActiveServices` مصدر واحد مستقل عن القناة. لا كود خاص بقناة في `app/Services/Catalog` | AS، ومراجعة الكود (AC-33) |
| SVC-FR-01 | ✅ | `ServiceController@index` | VW، SH |
| SVC-FR-02 | ✅ | قائمة الخدمات: الاسم والمدة والطرق والحالة والترتيب وعدد المقدمين | VW `the_list_shows_status_duration_methods_order_and_counts` |
| SVC-FR-03 | ✅ | `Service::ordered()` | SM، VW |
| SVC-FR-04 | ✅ | تصفية الكل/المفعّلة/الموقوفة | SH `the_list_filters_by_status_and_escapes_names` |
| SVC-FR-05 | ✅ | حالة فارغة مع «إضافة خدمة» | VW `empty_lists_have_an_empty_state` |
| SVC-FR-06 | ✅ | `staff/services/show` | VW |
| SVC-FR-10 | ✅ | `ServiceManager::create` | SW، SH |
| SVC-FR-11 | ✅ | الإنشاء موقوف دائمًا | SW `a_new_service_is_inactive_placed_last_and_audited` |
| SVC-FR-12 | ✅ | `nextPosition()` تحت قفل الكتالوج | SW، SO، CC |
| SVC-FR-13 | ✅ | `ServiceManager::update` | SW، SH |
| SVC-FR-14 | ✅ | التعديل لا يمس الحالة ولا الترتيب | SW `an_edit_never_touches_the_status_order_or_key` |
| SVC-FR-15 | ✅ | Form Requests، والأخطاء بالعربية، والاحتفاظ بالمدخلات | SH، VW `a_refused_form_shows_the_field_errors_and_keeps_the_input` |
| SVC-FR-16 | ✅ | لا مسار حذف ولا عملية حذف | RT، SS `there_is_no_delete_operation` |
| SVC-BR-01 | ✅ | لا حقول تصنيف أو تجميع في المخطط | CS `the_catalog_tables_have_the_designed_columns` |
| SVC-BR-02 | ✅ | لا جداول ولا حقول لأنواع الجلسات أو الموضوعات | CS |
| SVC-BR-03 | ✅ | `ServiceRules::deliveryMethods` | SW، SH `unchecked_checkboxes_mean_not_allowed` |
| SVC-BR-08 | ✅ | تنبيه المنع بجانب الوصف والتخصص والأسباب | VW |
| SVC-BR-09 | ✅م | لا كشف آلي، والقيود محصورة في SVC-DEC-02 | مراجعة الكود |

### 3.2 المدة وطرق التقديم والتفعيل (الأقسام 6 و7)

| المعرّف | الحالة | التنفيذ | الدليل |
|---|---|---|---|
| SVC-BR-04 | ✅ | `config/services_catalog.php`، الإعداد معطّل افتراضيًا ولا يُغيَّر من اللوحة | CA `in_person_delivery_is_disabled_by_default`، SW، SH |
| SVC-FR-20 | ✅ | الخيار معطّل في النموذج مع الإيضاح، والخادم هو الحاسم | VW، SH |
| SVC-BR-05 | ✅ | نتيجة BR-03 مع BR-04 | SW |
| SVC-BR-06 | ✅ | لا حقل لوسيلة الاتصال | CS |
| SVC-BR-07 | ⏳ | لا حجوزات في المرحلة 1. التنبيه منفّذ (FR-21) | المرحلة 3 (FUT-02 و03) |
| SVC-FR-21 | ✅ | تنبيه في نموذج التعديل | VW `the_edit_form_is_filled_and_warns_that_changes_apply_to_later_bookings` |
| SVC-FR-30 | ✅ | `activate` مع `data-confirm` | SS، VW |
| SVC-BR-10 | ✅ | إعادة فحص طرق التقديم عند التفعيل | SS `a_service_stored_with_in_person_cannot_be_activated_while_it_is_disabled` |
| SVC-BR-11 | ✅ | لا شرط مقدم مؤهل، ورسالة «التفعيل لا يعني الحجز» | SS `a_service_without_providers_can_be_activated`، VW |
| SVC-FR-31 | ✅ | `deactivate` بسبب إلزامي وتأكيد | SS، VW |
| SVC-BR-12 | ✅ | الموقوفة لا تظهر في المصدر الموحد. شق الحجز مؤجل (FUT-01) | AS `a_deactivated_service_leaves_the_list` |
| SVC-BR-13 | ✅ | الإيقاف لا يمس الروابط ولا البيانات | SS `deactivating_needs_a_reason_and_keeps_data_and_links` |
| SVC-BR-14 | ✅ | لا سبب للتفعيل، ولا استعادة لأي أثر | AR `a_reason_is_required_exactly_for_deactivation_and_removal` |
| SVC-BR-15 | 📋 | ضبط إجرائي: النظام لا يملك قائمة الاعتماد | قائمة فحص الإطلاق |
| SVC-BR-16 | ✅ | رفض تكرار الحالة دون سجل | SS `repeating_the_current_status_is_refused_without_an_audit_entry`، CC |

### 3.3 الترتيب (القسم 8)

| المعرّف | الحالة | التنفيذ | الدليل |
|---|---|---|---|
| SVC-FR-40 | ✅ | `move` (أعلى/أسفل) | SO، SH `moving_through_http`، VW |
| SVC-BR-20 | ✅ | ترتيب واحد يشمل الموقوفة | SO `inactive_services_keep_their_place_in_the_single_order`، AS |
| SVC-BR-21 | ✅ | الترتيب ثم تاريخ الإنشاء ثم المعرّف | AS `ties_in_position_are_ordered_by_creation_then_id`، SM |
| SVC-BR-22 | ✅ | سجل واحد بالترتيب السابق والجديد | SO `moving_swaps_with_the_neighbour_and_records_the_whole_order`، CC |

### 3.4 ملفات مقدمي الخدمة (القسم 9)

| المعرّف | الحالة | التنفيذ | الدليل |
|---|---|---|---|
| SVC-FR-50 | ✅ | `ProviderManager::createProfile` | PP، PH |
| SVC-BR-30 | ✅ | لا إنشاء تلقائي. **أُضيف اختبار مباشر في B6** | PH `test_creating_or_activating_an_account_creates_no_profile`، CS |
| SVC-BR-31 | ✅ | حساب نشط، ودور مسموح، ولا ملف سابق، يُفحص تحت القفل | PP، CC |
| SVC-BR-32 | ✅ | `UserRole::canProvideServices()`: مرشد وفقيه فقط | CA، PP `other_roles_and_inactive_accounts_are_refused` |
| SVC-BR-33 | ✅ | `unique(user_id)` | CS، PP، CC |
| SVC-FR-51 | ✅ | حقل التخصص | PP، VW |
| SVC-BR-34 | ✅ | التخصص لا يمنح أهلية | PP `editing_changes_the_specialization_only_and_records_old_and_new`، VW |
| SVC-FR-52 | ✅ | `updateSpecialization` | PP، PH |
| SVC-FR-53 | ✅ | قائمة الملفات: الاسم والدور والحالة والتخصص والعدد. الحد الجانبي بلون الدور للقابل للربط، ورمادي لغيره (REV-B6-04) | VW، PH `the_read_pages_list_only_what_can_be_linked` |
| SVC-BR-35 | ✅ | لا حالة للملف، والمرجع حالة الحساب | PM `assignability_follows_the_account_status_and_role` |
| SVC-BR-36 | ✅ | الإيقاف يبقي الملف والروابط، والعرض يميّزه | PM، PE `suspending_the_account_keeps_its_links`، VW |
| SVC-FR-54 | ✅ | لا حذف للملف | PP `there_is_no_profile_delete_operation`، RT |
| SVC-BR-37 | ✅ | المفتاح الأجنبي `restrict`، ومسار الحذف للطلبات المعلّقة فقط | CS `an_account_with_a_provider_profile_cannot_be_deleted` |
| SVC-BR-38 | ✅ | لا مسار تسجيل لمقدمي الخدمة في الوحدة | RT `there_is_no_other_catalog_route_and_no_delete_route_for_services_or_profiles` |

### 3.5 روابط الأهلية (القسم 10)

| المعرّف | الحالة | التنفيذ | الدليل |
|---|---|---|---|
| SVC-FR-60 | ✅ | `grant` من صفحة الخدمة وصفحة الملف | PE، PH `granting_and_revoking_from_either_page` |
| SVC-BR-40 | ✅ | الشروط تُفحص تحت القفل | PE، CC |
| SVC-BR-41 | ✅ | الربط بخدمة موقوفة جائز | PE `a_link_can_be_granted_for_an_inactive_service_and_is_audited` |
| SVC-BR-42 | ✅ | الرابط لا يفعّل الخدمة ولا يسند | PE `a_link_does_not_activate_the_service_or_make_it_listed`. الإسناد مؤجل (FUT-05) |
| SVC-FR-61 | ✅ | `revoke` بسبب إلزامي وتأكيد | PE، VW |
| SVC-BR-43 | ✅ | الإزالة لا تمس الحساب ولا الملف ولا الروابط الأخرى | PE `revoking_removes_the_link_only_and_keeps_its_identity_in_the_audit` |
| SVC-BR-44 | ✅ | إعادة الربط تُسجَّل رابطًا جديدًا | PE `a_revoked_link_can_be_granted_again_as_a_new_link` |
| SVC-FR-62 | ✅ | العرض في الصفحتين مع حالة كل خدمة | VW |
| SVC-FR-63 | ✅ | قائمة الاختيار تقتصر على الملفات المؤهلة | VW `the_grant_form_offers_only_linkable_profiles_or_explains_why_not`، PH |

### 3.6 الصلاحيات والتحقق والتزامن (القسم 11)

| المعرّف | الحالة | التنفيذ | الدليل |
|---|---|---|---|
| SVC-FR-70 | ✅ | البوابة `manage-services`: مدير نظام نشط | CA `only_an_active_admin_may_manage_services` |
| SVC-FR-71 | ✅ | `can:manage-services` على المسارات، وإعادة الفحص في الطبقة | RT، SA، PA |
| SVC-FR-72 | ✅ | `auth` و`role:staff` | RT `guests_are_sent_to_the_staff_login`، `beneficiaries_are_sent_to_their_portal`، `inactive_admins_are_signed_out_and_change_nothing` |
| SVC-BR-50 | ✅ | لا صلاحية أخرى تفتح الوحدة | CA `the_existing_gates_keep_their_rules`، RT |
| SVC-BR-51 | ✅ | لا مسار لمقدم الخدمة لتعديل ملفه | RT |
| SVC-BR-52 | ✅ | إعادة القراءة تحت القفل | SA، PA، PP `the_account_is_checked_as_stored_not_as_loaded`، CC (6 و7) |
| SVC-BR-53 | ✅ | الأدوار دون تغيير | CA `the_roles_are_unchanged` |
| SVC-BR-54 | ✅ | `unique(name_key)` وتحويل الخسارة إلى ERR-02 | SW، CC (2): بالتزامن وعبر الفهرس الفريد |
| SVC-BR-55 | ✅ | `unique(user_id)` | PP، CC (4) |
| SVC-BR-56 | ✅ | `unique(service_id, service_provider_id)` | PE، CC (5) |
| SVC-BR-57 | ✅ | قفل `catalog_locks` وإعادة الترقيم | SO، CC (1 و3)، والفحص العكسي: إزالة القفل تُفشل CC |
| SVC-BR-58 | ✅ | القيم السابقة من الصف المقفل | SW `old_values_come_from_the_database_not_from_a_stale_instance`، CC (8) |
| SVC-BR-59 | ✅ | إعادة فحص كل الشروط داخل المعاملة | SA، PA، PE، CC (6 و7) |
| SVC-BR-69 | ✅ | يُحفظ الأخير، وكل تعديل يُسجَّل بقيمه الفعلية | CC `simultaneous_edits_record_a_consistent_chain_of_values` |

### 3.7 سجل التدقيق (القسم 12)

| المعرّف | الحالة | التنفيذ | الدليل |
|---|---|---|---|
| SVC-FR-80 | ✅ | `AuditLog::record` في العمليات التسع | SW، SS، SO، PP، PE |
| SVC-BR-60 | ✅ | الحقول المطلوبة | AM، CS |
| SVC-BR-61 | ✅ | `ALLOWED_FIELDS` | AR `fields_outside_the_allow_list_are_refused` |
| SVC-BR-62 | ✅ | لا عنوان IP ولا بيانات متصفح | CS `the_audit_log_keeps_no_ip_address_or_user_agent` |
| SVC-BR-63 | ✅ | التسجيل داخل معاملة العملية | SW، SS، SO، PP، PE، CC (9): فشل حقيقي على المحرك |
| SVC-BR-64 | ✅ | منع التعديل والحذف على مستوى النموذج | AM |
| SVC-BR-65 | ✅ | السبب في الإيقاف والإزالة فقط | AR |
| SVC-BR-66 | ✅ | المرفوض لا يُسجَّل | SS، SO، CC |
| SVC-BR-67 | ✅ | لا واجهة لعرض السجل | RT |
| SVC-BR-68 | ✅م | جدول مستقل، وجدول واتساب لم يُمس | مراجعة الكود، CS |

### 3.8 المصدر الموحد والبيانات التجريبية (الأقسام 13 و17)

| المعرّف | الحالة | التنفيذ | الدليل |
|---|---|---|---|
| SVC-FR-90 | ✅ | `ActiveServices` | AS |
| SVC-FR-91 | ✅ | المعرّف والاسم والوصف بترتيب العرض | AS `only_active_services_in_display_order_with_three_fields` |
| SVC-BR-70 | ✅ | لا بيانات مقدمين ولا أسباب، ولا مسار عام | AS `the_source_does_not_load_providers_or_other_columns`، RT `no_public_or_api_route_exposes_the_catalog` |
| SVC-BR-71 | ✅ | قائمة فارغة دون خطأ | AS `an_empty_catalog_gives_an_empty_list` |
| SVC-BR-72 | ✅م | لا منطق حجز في الوحدة | مراجعة الكود |
| SVC-FR-92 | ✅ / ⏳ | المصدر منفّذ ومختبَر. ربط الموقع مؤجل لمرحلة الحجز أو مهمة معتمدة، وواتساب بعد ANIS-CR-003 | AS |
| SVC-FR-93 | ✅ | **أُغلق في SEC-02 (12.6).** حُذف `dashboard.js`، والخدمات القابلة للحجز في `site.js` من `ActiveServices` وحده. الأقسام السبعة محتوى تعريفي (SEC-02-D8) | HC، قائمة فحص الإطلاق |
| SVC-FR-100 | ✅ | `DemoDataSeeder::seedCatalog()` بعد الحارس وداخل معاملته | DS (B6) |
| SVC-BR-80 | ✅ | الأسماء الثلاثة تحمل «(تجريبي)» | DS `test_seeds_the_demo_services_profiles_and_links` |
| SVC-BR-81 | ✅ / 📋 | لا بيانات خدمات في أي Migration أو `DatabaseSeeder` | CS `the_migration_creates_one_lock_row_and_no_service_data`، DB. إدخال بيانات الإطلاق إجرائي |
| SVC-BR-82 | ✅ | `DatabaseSeeder` فارغة | DB |
| SVC-BR-83 | 📋 | بند في قائمة فحص الإطلاق | — |

---

## 4. حالات الخطأ (القسم 15)

| المعرّف | الحالة | الدليل |
|---|---|---|
| SVC-ERR-01 | ✅ | SW `invalid_data_is_refused_and_nothing_is_written`، SH |
| SVC-ERR-02 | ✅ | SW، SH `a_name_equal_after_normalisation_is_refused_without_database_details`، CC |
| SVC-ERR-03 | ✅ | SW `values_at_the_limits_are_accepted`، SH |
| SVC-ERR-04 | ✅ | SW، SH |
| SVC-ERR-05 | ✅ | SW، SH (طلب مباشر) |
| SVC-ERR-06 | ✅ | SS، PE `revoking_needs_a_valid_reason` |
| SVC-ERR-07 | ✅ | SS `repeating_the_current_status_is_refused_without_an_audit_entry` |
| SVC-ERR-08 | ✅ | PP، CC |
| SVC-ERR-09 | ✅ | PP، PH، CC |
| SVC-ERR-10 | ✅ | PP، PH، CC |
| SVC-ERR-11 | ✅ | PE، CC |
| SVC-ERR-12 | ✅ | PE `granting_is_refused_once_the_account_no_longer_qualifies`، PH، CC |
| SVC-ERR-13 | ✅ | CS (`restrict`). `TeamController@destroy` يحذف المعلّق فقط، والحالة لا تعود معلّقة |
| SVC-ERR-14 | ✅ | RT `staff_without_the_permission_get_403_even_with_invalid_input`، SA، PA |
| SVC-ERR-15 | ✅ | RT `unknown_ids_give_404`، PE `a_deleted_service_or_profile_is_refused` |
| SVC-ERR-16 | ✅ | **أُغلقت في B6.7، وضُيّقت في B6.8 (REV-B6-02).** `HandlesCatalogRefusals` يعرض «تعذّر حفظ العملية، حاول مرة أخرى.» مع المدخلات، **فقط** عند عطل تشغيلي معروف بحسب رمز المشغّل (`OperationalFailure`: انتظار قفل، Deadlock، انقطاع اتصال، امتلاء التخزين أو وضع القراءة فقط)، وبشرط أن تكون النتيجة معلومة: الخطأ صادر من استعلام لا من COMMIT، والمستوى عاد كما كان، ولا معاملة مفتوحة على الاتصال. أخطاء البيانات والسلامة والصياغة والأخطاء البرمجية، وفشل COMMIT، وانقطاع الاتصال الذي يمنع التراجع من جهة العميل: كلها تبقى 500. السجل: الصنف والرموز ونوع الاستعلام والجدول من المعرّفات فقط، وموضع الخطأ، واسم العملية، دون SQL أو قيم. الدليل: OF (32)، وCF، وCT على SQLite وMariaDB (العمليات التسع بمعاملة رئيسية حقيقية والتحقق من اتصال مستقل على MariaDB، وانتهاء مهلة قفل حقيقي، وقتل الاتصال الحقيقي، وفشل COMMIT)، وCC (9)، وفحوص عكسية (6 حالات) |
| غياب قفل الكتالوج (REV-TD-01) | ✅ | **أُغلقت في B6.7.** رسالة «تعذّر تنفيذ العملية لأن إعداد الكتالوج غير مكتمل…» مع رفض العملية (Fail Closed) وتسجيل `critical`. العمليات التي لا تحتاج القفل غير متأثرة. الدليل: CF، VW |

---

## 5. معايير القبول (القسم 18)

| المعرّف | الحالة | الدليل |
|---|---|---|
| SVC-AC-01 | ✅ | VW، SH |
| SVC-AC-02 | ✅ | SW، SH `creating_a_service_redirects_to_it_and_audits_once` |
| SVC-AC-03 | ✅ | SH، VW |
| SVC-AC-04 | ✅ | SW `a_name_equal_after_normalisation_is_refused`، SM |
| SVC-AC-05 | ✅ | SW، SH |
| SVC-AC-06 | ✅ | SW، SH |
| SVC-AC-07 | ✅ | SH (`supports_in_person=1` بطلب مباشر) |
| SVC-AC-08 | ✅ | SW `an_edit_records_only_the_changed_fields_with_the_stored_old_values` |
| SVC-AC-09 | ✅ | SS |
| SVC-AC-10 | ✅ | SS، SH |
| SVC-AC-11 | ✅ | SS |
| SVC-AC-12 | ✅ | SS |
| SVC-AC-13 | ✅ | SO |
| SVC-AC-14 | ✅ | RT، SS، PP، VW `no_screen_offers_deleting_a_service_or_a_profile` |
| SVC-AC-15 | ✅ | PP، PH |
| SVC-AC-16 | ✅ | PP، PH (مزود بيانات بالأدوار) |
| SVC-AC-17 | ✅ | PP |
| SVC-AC-18 | ✅ | PP، PH |
| SVC-AC-19 | ✅ | CS، **PH (B6)** |
| SVC-AC-20 | ✅ | PE |
| SVC-AC-21 | ✅ | PE، PH، CC |
| SVC-AC-22 | ✅ | PE، PH |
| SVC-AC-23 | ✅ | PE |
| SVC-AC-24 | ✅ | PE، PM، VW (العبارة المعتمدة «غير مؤهل للإسناد»، والحد الرمادي في شاشات الكتالوج، REV-B6-04) |
| SVC-AC-25 | ✅ | CS |
| SVC-AC-26 | ✅ | RT |
| SVC-AC-27 | ✅ | SW، SS، SO، PP، PE، CC (9) |
| SVC-AC-28 | ✅ | AR، AM، CS |
| SVC-AC-29 | ✅ | AS |
| SVC-AC-30 | ✅ | AS |
| SVC-AC-31 | ✅ | DS، DB |
| SVC-AC-32 | ✅م | الفحص البصري في B5 عند 320 و375 و390 و768 و1280، وفحص صاحب المشروع على الجوال (UAT)، وواجهات مخصصة دون لوحات جاهزة |
| SVC-AC-33 | ✅ | مراجعة الكود في B6: لا شرط ولا نص خاص بقناة، ولا منطق حجز في `app/Services/Catalog`، وAS |
| SVC-AC-34 | ✅ | CC `simultaneous_creations_with_the_same_name_keep_one`، و`a_rename_losing_on_the_unique_index_is_a_refusal` |
| SVC-AC-35 | ✅ | CC `simultaneous_profiles_for_one_account_keep_one` |
| SVC-AC-36 | ✅ | CC `simultaneous_identical_links_keep_one` (رابط واحد وسجل واحد) |
| SVC-AC-37 | ✅ | SO، CC (1 و3) |
| SVC-AC-38 | ✅ | SW، CC (8) |
| SVC-AC-39 | ✅ | SS `the_status_is_read_from_the_database_not_from_the_instance`، PE، CC (6 و7) |
| SVC-AC-40 | ✅ | VW، CS |

---

## 6. المؤجلات والافتراضات والأسئلة

| المعرّف | الحالة | المرحلة أو الوضع |
|---|---|---|
| SVC-FUT-01 إلى 07 | ⏳ | مرحلة الحجز والإسناد (المرحلة 3). لا يُبنى منها شيء الآن |
| SVC-ASM-01 | ✅ | لا حذف (RT، SS، PP) |
| SVC-ASM-02 | ✅ | SS |
| SVC-ASM-03 | ⏳ | مرحلة الحجز |
| SVC-ASM-04 | ⏳ | مرحلة الواجهات |
| SVC-ASM-05 | ✅ | CC |
| SVC-ASM-06 | — | معلّق (DR-08) |
| SVC-Q-01 و02 و03 و05 | — | محسومة في الوثيقة |
| SVC-Q-04 | — | معلّق (DR-08) |
| SVC-Q-06 | — | يُتحقق منه في ANIS-WA-FLOWS-001 |

---

## 7. حالات التزامن التسع (REV-TD-04) على MariaDB

البيئة: MariaDB 10.11.14، InnoDB، REPEATABLE-READ، المنطقة الزمنية UTC. خادم مؤقت في مساحة العمل السحابية دون شبكة، وقاعدة `anes_tmp_b6`، ومستخدم صلاحياته على `anes\_tmp\_%` فقط، تحت `TestDatabaseGuard` دون تعديله. كل عملية في عملية PHP مستقلة باتصالها الخاص (`tests/Support/catalog-race-worker.php`).

| # | الحالة | الاختبار في CC |
|---|---|---|
| 1 | إنشاء خدمتين والجدول فارغ | `two_creations_on_an_empty_catalog_wait_for_the_catalog_lock`، `simultaneous_creations_keep_the_order_contiguous` |
| 2 | أسماء متطابقة بعد التطبيع | `simultaneous_creations_with_the_same_name_keep_one`، `a_rename_losing_on_the_unique_index_is_a_refusal` |
| 3 | الإنشاء وإعادة الترتيب معًا | `creating_and_reordering_together_keep_one_consistent_order` (إعادة تشغيل السجل) |
| 4 | ملفان للحساب نفسه | `simultaneous_profiles_for_one_account_keep_one`، `a_profile_created_elsewhere_while_waiting_is_seen_under_lock` |
| 5 | رابطا أهلية متطابقان | `simultaneous_identical_links_keep_one`، `a_link_created_elsewhere_while_waiting_is_seen_under_lock` |
| 6 | حساب المقدّم يُوقف أو يتغير دوره | `a_provider_suspended_during_a_grant_is_refused`، `a_role_changed_during_profile_creation_is_refused`، `a_change_rolled_back_elsewhere_does_not_refuse` |
| 7 | المدير يُوقف أو يتغير دوره | `an_administrator_suspended_during_an_operation_is_refused`، `an_administrator_whose_role_changes_during_a_creation_is_refused` |
| 8 | دقة القيم السابقة والجديدة | `simultaneous_edits_record_a_consistent_chain_of_values` |
| 9 | الرجوع عند فشل التدقيق | `a_failed_audit_write_rolls_the_whole_operation_back` (فشل حقيقي على المحرك: انتهاء مهلة القفل عند إدراج السجل) |
| — | ترتيب الأقفال | `mixed_simultaneous_operations_cause_no_deadlock` (عدّاد `Innodb_deadlocks` لم يتغير) |

**الفحص العكسي:** كل خلل مفتعل جعل الاختبارات المعنية تفشل، ثم أُعيد الكود الأصلي:
- إزالة قفل الكتالوج من الإنشاء.
- الوثوق بنسخة المنفّذ المحمّلة في الطلب بدل إعادة قراءتها.
- إزالة فحص الرابط المكرر وتحويل خطأ الفهرس.
- قراءة حساب المقدّم دون قفل.

---

## 8. التجربة اليدوية (UAT) ومراجعة سجل التدقيق

**التجربة اليدوية:** نفّذها صاحب المشروع على قاعدة `anis` المحلية (UAT-01 إلى UAT-35)، واعتمد انتهاءها دون مشكلات وظيفية مانعة. شملت:
- إنشاء الخدمات وتعديلها وتفعيلها وإيقافها وترتيبها.
- إنشاء ملفات المقدمين وتعديل التخصص، والربط والإزالة وإعادة الربط من الواجهتين.
- استقلال حالة الخدمة عن حالة حساب المقدّم.
- عزل أخطاء نماذج الإزالة.
- منع المرشد من `/staff/services` و`/staff/providers` (403).
- التوافق مع الجوال.

هذه النتائج منقولة من اعتماد صاحب المشروع، ولم يُشغَّل أي اختبار آلي على `anis`.

**مراجعة سجل التدقيق (2026-11-29)** بالقراءة فقط: الاستعلام `storage/app/private/uat-audit/uat-audit-review.sql` في معاملة READ ONLY، دون أعمدة البريد أو الهاتف أو كلمة المرور. نفّذه صاحب المشروع على MySQL 8.4.3، وحُللت مخرجاته العشرة:

| الفحص | النتيجة |
|---|---|
| المهاجرات وصف القفل وأعمدة السجل | المهاجرات الخمس مطبقة، وصف `services` موجود، ولا عمود IP أو متصفح |
| تسلسل القيم | السجلات الـ20 أُعيد تشغيلها: كل «سابق» يساوي «اللاحق» قبله، والأخير يطابق الجداول (الخدمتان والملفان والروابط 1 و3 و5)، وطوابع الوقت تطابق `created_at` و`updated_at` بالثانية |
| قواعد مثبتة بالبيانات | الإيقاف يبقي الروابط (BR-13)، والربط بخدمة موقوفة (BR-41)، وإعادة الربط رابطًا جديدًا (BR-44)، وحذف صف الرابط عند الإزالة (TD-02)، وتسجيل المتغير فقط (AC-08) |
| الأسباب | في الإيقافين والإزالتين فقط، ولا بيانات شخصية |
| الحقول والبيانات الحساسة | ضمن القائمة المسموحة، ولا هواتف أو بريد أو أرقام هوية |
| دور المنفّذ وحالة حساب المقدّم **وقت** العملية | **غير مثبتين من البيانات:** السجل لا يحفظهما، والقيم المعروضة حالية. الدليل قاعدة يفرضها الكود (إعادة القراءة تحت القفل قبل الكتابة: SA وPA وCC 6 و7) |
| غياب سجلات للعمليات المرفوضة | **مؤشر قوي، لا إثبات بأثر رجعي:** كل سجل يفسّره تغيير ناجح، ولا تكرار أو سجل بلا أثر. الإثبات المباشر في الاختبارات الآلية |
| ملاحظة | في السجل 12 حُفظ تخصص بنص سبب الإزالة السابق، وصُحّح بعد 70 ثانية (السجل 13). إدخال UAT لا خلل، ولا محتوى حساسًا |

---

## 9. ملاحظات REV-B6 (B6.8)

| الملاحظة | النتيجة |
|---|---|
| REV-B6-01: إثبات التراجع | لا يُكتفى بعودة المستوى. CT يعمل بمعاملة رئيسية حقيقية دون معاملة اختبار خارجية، ويقرأ البيانات بعد الفشل: من اتصال مستقل على MariaDB، ومن الاتصال الوحيد على SQLite (قاعدة في الذاكرة لا تقبل اتصالًا ثانيًا) بعد التحقق من المستوى 0 وعدم وجود معاملة مفتوحة |
| REV-B6-02: نطاق الالتقاط | ضُيّق إلى الأعطال التشغيلية برمز المشغّل (`OperationalFailure`). روجعت مكاشفات Laravel 13.42 (`ConcurrencyErrorDetector` و`LostConnectionDetector`): تبقى لإعادة المحاولة، ولا تُستخدم للتصنيف لأنها تطابق نص رسالة يتضمن القيم المربوطة، وتشمل أخطاء إعداد الاتصال. نتيجة COMMIT غير المعلومة لا تُعرض كـ«لم يُحفظ» |
| REV-B6-03: انتهاء مهلة القفل عبر HTTP | مختبَر فعليًا على MariaDB: اتصال مستقل يحتجز قفلًا، ومهلة 1 ثانية لجلسة الاختبار فقط، و3 محاولات، ثم الرسالة دون حفظ شيء |
| REV-B6-04: الحد الجانبي | الخيار (أ): رمادي لغير القابل للربط، ولون الدور للقابل له، في قائمة الملفات وصفحة الخدمة فقط. صفحة الفريق ومنطق الأهلية دون تغيير. VW وفحص بصري |

---

## 10. مخاطر محالة إلى T02-01 (فحص بيئة الإنتاج قبل النشر)

لا توجد وثيقة مستقلة لـ T02-01 في المستودع بعد، فتُسجَّل هنا لتُنقل إليها. **لم يُغيَّر أي إعداد تشغيل أو إنتاج.**

| الخطر | الوصف | المطلوب في T02-01 |
|---|---|---|
| مهلة انتظار القفل وعدد المحاولات | كل عملية تُعاد حتى 3 مرات، والمهلة الافتراضية لانتظار القفل في MySQL وMariaDB 50 ثانية. حد تنفيذ PHP (30 ثانية) يُحسب على Windows بالوقت الفعلي، ومهلة خادم الويب قد تقطع الطلب قبل ظهور ERR-16. البيانات تبقى سليمة لأن قطع الاتصال يتراجع | تحديد مهلة القفل وعدد المحاولات وحدود التنفيذ في الإنتاج |
| المنطقة الزمنية | `anis` المحلية تعمل بتوقيت UTC+2 (SYSTEM)، والتطبيق يكتب UTC، واتصال قاعدة البيانات لا يحدد منطقة. أعمدة `TIMESTAMP` تتأثر بالتوقيت الصيفي وبتغيير منطقة الخادم. هو سبب فشل `WebhookConcurrencyTest` على خادم غير UTC | توحيد منطقة الاتصال على `+00:00` أو التحقق من منطقة الخادم |
| محرك الإنتاج وإصداره | اختبارات التزامن على MariaDB 10.11، والتجربة المحلية على MySQL 8.4.3، ومحرك الإنتاج غير متحقق منه | تحديد المحرك والإصدار، وإعادة اختبارات CC وCT عليه أو على مماثل |


**نتيجة فحص الإنتاج (2026-11-30، للقراءة فقط) ومعالجة T02-01a:**

| الخطر | الفحص | المعالجة |
|---|---|---|
| المنطقة الزمنية | MariaDB: `time_zone=SYSTEM` (EET)، وكل القيم الحالية بعد انتهاء التوقيت الصيفي | جلسة التطبيق بتوقيت UTC (`DB_TIMEZONE`، القيمة الافتراضية `+00:00`) دون تغيير إعدادات الخادم. سكربت تصحيح لمرة واحدة `deploy/t02-01a-utc-correction.php`: أربعة جداول، و+2 ساعة، ومطابقة الجرد، ومنع التطبيق مرتين |
| مهلة القفل والمحاولات | `innodb_lock_wait_timeout=50`، وApache، و`max_execution_time=300` في php.ini | مهلة جلسة 5 ثوانٍ لعمليات الكتالوج فقط، مع استعادة القيمة بعد النجاح والفشل، و3 محاولات. هذا ليس حدًا أقصى مضمونًا للعملية كاملة |
| محرك الإنتاج | MariaDB 11.4.14، و`innodb_snapshot_isolation=OFF`، و`explicit_defaults_for_timestamp=ON` | **مؤجل بقرار:** اختبار التزامن على 11.4 بعد النشر. خطر متبقٍ مقبول، **وليس اختبارًا ناجحًا**. الاختبارات أُجريت على 10.11 |

**نتائج اختبارات T02-01a (المعالجة البرمجية معتمدة من صاحب المشروع في 2026-11-30):**

| البيئة | الإجمالي | ناجح | متجاوز | فاشل | التحققات | المصدر |
|---|---|---|---|---|---|---|
| Linux، SQLite في الذاكرة | 1328 | 1269 | 59 | 0 | — | تشغيل المطوّر |
| Linux، MariaDB 10.11 معزولة (خادم بتوقيت +02:00 مثل الإنتاج) | 1328 | 1323 | 5 | 0 | — | تشغيل المطوّر |
| Windows، SQLite في الذاكرة | 1328 | 1268 | 60 | 0 | 8829 | تشغيل صاحب المشروع (90.54 ثانية) |
---

## 11. النتائج النهائية والإغلاق التقني (2026-11-30)

| البيئة | الإجمالي | ناجح | متجاوز | فاشل | التحققات | المصدر |
|---|---|---|---|---|---|---|
| Linux، SQLite في الذاكرة | 1306 | 1266 | 40 | 0 | 8824 | تشغيل المطوّر |
| Linux، MariaDB 10.11 معزولة | 1306 | 1302 | 4 | 0 | 9165 | تشغيل المطوّر |
| Windows، SQLite في الذاكرة | 1306 | 1265 | 41 | 0 | 8822 | تشغيل صاحب المشروع (128.73 ثانية) |
| Windows، `tests/Feature/Http/Controllers/Staff/Catalog` | 128 | 121 | 7 | 0 | 1489 | تشغيل صاحب المشروع |
| Pint | — | ناجح | — | — | — | Linux وWindows |

- **المتجاوزات على SQLite:** اختبارات التزامن (17) واختبارات MariaDB الأخرى، تُتخطى عمدًا.
- **المتجاوزات على MariaDB الأربعة:** خاصة بـ SQLite.
- **المتجاوز الإضافي على Windows:** فرق منصة قائم منذ B5.
- **أثناء التحقق على Windows:** فشل اختبار `test_the_handling_is_limited_to_the_catalog_controllers` بسبب فواصل المسارات، فأُصلح بتوحيدها دون إضعاف المقارنة. أُضيف `test_paths_are_compared_the_same_way_on_windows_and_linux`، وثبت بفحص عكسي أن استخدام الـ Trait خارج Catalog ما زال يُفشل الاختبار.
- **الحالة:** B6 مغلقة تقنيًا باعتماد صاحب المشروع. البنود المؤجلة (القسم 6، وSVC-FR-93) والمخاطر المحالة إلى T02-01 (القسم 10) دون تغيير.

### 11.1 إغلاق نشر المرحلة 1 (2026-11-30)

| البند | القيمة |
|---|---|
| الالتزام المنشور | `34a854717dde06a771444101fc79d01515acbc15` (T02-01a)، فوق `8615825` (B6) |
| آلية النشر (هذا النشر) | يدويًا عبر Terminal على ست مراحل، مع تشغيل `deploy/cpanel-deploy.sh` في وضع dry-run، **وليس** عبر زر Deploy HEAD Commit |
| آلية النشر الاعتيادية المعتمدة مستقبلًا | cPanel Git™ Version Control عبر `.cpanel.yml` و`deploy/cpanel-deploy.sh`، **دون تعديلهما** |
| مراحل النشر | المراحل الست من خطة T02-01a نُفّذت بنجاح، ومعها سكربت التصحيح لمرة واحدة `deploy/t02-01a-utc-correction.php` (المصدر: تقرير صاحب المشروع) |
| الاختبار اليدوي | اختبارات المتصفح اليدوية على الإنتاج ناجحة (المصدر: تقرير صاحب المشروع) |
| النسخ الاحتياطية | لم تُنشأ، بقرار صاحب المشروع |

**ما لا يُعد ناجحًا بهذا الإغلاق** (يبقى مؤجلًا أو خطرًا مقبولًا، دون تغيير):

- اختبار التزامن (CC وCT) على MariaDB 11.4 في الإنتاج: لم يُنفّذ. الاختبارات الناجحة على 10.11 فقط (القسم 10).
- SVC-FR-93: استبدال قوائم الخدمات الثابتة في `site.js` و`dashboard.js`، إلزامي قبل الإطلاق.
- SVC-FUT-01 إلى 07، وربط `ActiveServices` بالقنوات (القسم 6).
- مهلات خادم الويب وFPM غير مقروءة من الحساب، والحد الأقصى لمدة العملية كاملة غير مضمون (القسم 10).
- قاعدة `anis` المحلية تعرض بيانات UAT بفارق ساعتين بعد T02-01a، والمعالجة المحلية اختيارية (`DB_TIMEZONE=SYSTEM`).

لم يُتحقق المطوّر من الإنتاج مباشرة؛ النتائج أعلاه كما أبلغ بها صاحب المشروع. هذا إغلاق داخلي لأغراض التطوير، وليس اعتماد الجمعية.

---

## 12. تتبع المرحلتين 2 و3 (E0 إلى E6)

> يغطي ANIS-AVAILABILITY-001 (AVL) وANIS-BOOKING-ENGINE-001 (BKE). الرموز: ✅ باختبار آلي، ✅آ تحقق آلي والقبول اليدوي معلّق (الجدول في أعلى الوثيقة)، ✅م بالمراجعة أو المتصفح، 🔁 عُدّل شكله بقرار، ◐ جزئي، ⛔ غير منفّذ، ⏳ مؤجل. لا يعتمد هذا القسم أي متطلب، ولا تعني ✅ اعتماد الجمعية. القيم المرجعية للاختبارات في 12.5.

**رموز الاختبارات:** AV `Availability/AvailabilityServiceTest`، AX `Availability/AvailabilityConcurrencyTest`، SL `Booking/AvailableSlotsTest`، BS `Booking/BookingServiceTest`، BC `Booking/BookingConfirmationTest`، BX `Booking/BookingConcurrencyTest` و`LiveTest` (MariaDB، بالوضعين)، BA `Booking/BookingAdminTest`، DC `Booking/DemoCodeFileTest`، HB `Http/Controllers/BookingControllerTest`، HA `Http/Controllers/Staff/BookingAdminHttpTest`، HV `Http/Controllers/Staff/AvailabilityHttpTest`، LW `Concurrency/LockWaitTest`، DM `Seeders/DemoDataSeederTest`.

### 12.1 متطلبات الحجز (BKE-FR وBR)

| المعرّف | الحالة | الدليل |
|---|---|---|
| BKE-FR-01 | ✅ | HB `home_shows_only_active_services` |
| BKE-FR-02، 03 | ✅، وشكل العرض ✅م | SL، HB `full_journey` |
| BKE-FR-04 | ✅ | BS `failed_capacity_never_sends_a_code` |
| BKE-FR-05 | ✅ | BS `hold_reserves_capacity_and_repeat_does_not_extend_expiry` |
| BKE-FR-06 | ✅ | BS `other_journey_is_refused`، BX `one_phone_cannot_hold_two_slots` |
| BKE-FR-07 | ✅ | BS `failed_swap_keeps_old_hold` |
| BKE-FR-08، 09 | ✅ | BC، BX `concurrent_confirmations` |
| BKE-FR-10 | ✅ | BS `expiry_releases_capacity_without_job` |
| BKE-FR-11 | ✅، وعبارة الإسناد ✅م | HB `full_journey` |
| BKE-FR-12 | ✅ | HA `the_list_never_mixes`، `filters_and_search` |
| BKE-FR-13 | ✅ | BA `every_assignment_condition`، BX |
| BKE-FR-14 | ✅ | BA `rescheduling_*` |
| BKE-FR-15، 16 | ✅ | BA `cancelling_needs_a_reason`، `inside_24_hours` |
| BKE-FR-17 | ✅ | BA `the_outcome_is_recorded_by_hand` |
| BKE-FR-18 | ✅آ | LNK في الكود، غير منشور (12.11). عدّل LNK-4 قصره على المدير بقرار داخلي. منفّذ، وتحقق آلي ناجح، والقبول اليدوي معلّق، وقبول الجمعية والتحقق في الإنتاج معلّقان. ليس مغلقًا (L-4) |
| BKE-FR-19 | ✅ | BA `attention_lists_exactly`، `withdrawing_the_delivery_method` |
| BKE-FR-20 | ✅ | BA `resending_the_confirmation` |
| BKE-FR-21، 22 | ✅ | BA `every_kind_of_change`، `a_booking_already_outside`، BX |
| BKE-FR-23، 24 | ✅ | HB `starts_are_limited`، `client_cannot_set_operational_fields` |
| BKE-FR-25 | ✅ | BA `no_beneficiary_field_reaches`، BS، HA |
| BKE-FR-26 | ✅ | HA `every_booking_route_needs`، BA `every_operation_rechecks` |
| BKE-FR-27 | ✅آ | LNK (12.11): `https` فقط، ولا رابط في السجلات أو الإشعارات. منفّذ، وتحقق آلي ناجح، والقبول اليدوي معلّق، وقبول الجمعية والتحقق في الإنتاج معلّقان. ليس مغلقًا (L-4) |
| BKE-FR-28 | ✅ | BS، BX، BA `demo_and_real_bookings`، `the_administration_messages_only` |
| BKE-BR-01، 02 | ✅ | HB، BA `the_gate_opens_only_when` |
| BKE-BR-03، 05، 05a | ✅ | BS، BC |
| BKE-BR-04 | ✅ | BC `full_journey_confirms…without_account` |
| BKE-BR-06 | ✅ | BS `invalid_data`، HB `invalid_fields` |
| BKE-BR-07 | ✅ | BA |

### 12.2 معايير قبول الحجز (BKE-AC)

| المعيار | الحالة | الدليل |
|---|---|---|
| 01، 24 | ✅ | HB |
| 02، 22 | ✅ 10.11 | BX `two_phones_cannot_reserve`، `an_availability_change_and_a_hold` |
| 03، 04 | ✅ | BS `partial_overlap_buffer_and_cross_service_occupancy` |
| 05، 06، 07، 08، 09 | ✅ | BS |
| 10، 11، 12، 13، 29، 30 | ✅ | BC، BS، BX |
| 14، 16، 17، 18، 19، 23 | ✅ | BA |
| 15 | ✅ 10.11 | BX `two_overlapping_assignments` |
| 20، 21 | ✅ | BA |
| 25 | ✅ | HB، BA |
| 26 | ✅ | LW والحزمة |
| 27 | ◐ | 10.11 ناجحة. **11.4 لم تُنفّذ** |
| 28 | ◐ | بروفة المطوّر بالخيار ب (E6). بيئة العرض المعتمدة تنتظر صاحب المشروع |
| 31 | ✅ | BS `off_and_unlisted_demo_numbers`، HB |

### 12.3 معايير التوافر (AVL-AC)

| المعيار | الحالة | الدليل |
|---|---|---|
| 01، 02، 11، 52 | ✅ | BA `a_provider_manages_only_their_own`، HA |
| 03 إلى 10، 12، 15، 37، 38، 44، 45، 51، 58، 62، 63، 65 | ✅ | AV، HV |
| 13، 14، 18، 61، 66 | ✅ | AV |
| 17، 20 إلى 23، 27، 39، 57، 60 | ✅ | SL |
| 26 | ✅ | BA `withdrawing_the_delivery_method` |
| 16، 19، 24، 59 | ✅م | مراجعة `candidateSlots`، دون اختبار مستقل بالقيم نفسها |
| 25 | ✅ | SL `closures_and_eligibility_changes_are_visible_immediately`، BA |
| 28 | ✅ 10.11 | الخادم المعزول بتوقيت +02:00 |
| 29، 54 | 🔁 | لا شاشة معاينة (SIM-D03). `availableSlots` لا تُظهر مقدم الخدمة |
| 30 | 🔁 ✅ | يُستدعى الفحص قبل الكتابة وبعدها (BKG-D05). AV `the_impact_check_runs_before_and_after` |
| 31 إلى 35، 47 إلى 50 | ✅ | BA `the_gate_opens_only_when`، `by_default_the_gate_is_closed`، HA `the_readiness_page`. العرض في صفحة لا أمر (SIM-D03) |
| 36 | 🔁 | خاص بالمرحلة 2 قبل المحرك |
| 40، 41، 42، 64 | ✅ 10.11 | AX، BX |
| 43 | ◐ | 10.11 فقط. **11.4 لم تُنفّذ** |
| 46 | ✅ | الحزمة |
| 53 | ✅ | HV `ended_rules_are_hidden` |
| 55، 56 | 🔁 ✅ | النافذة الإضافية قاعدة ليوم واحد (SIM-D02). AV، HV، BA |

### 12.4 التزامات المرحلة 1 المحالة والمتطلبات الأصلية

| المعرّف | الحالة | الملاحظة |
|---|---|---|
| SVC-FR-93 | ✅ | E4 لمسار الحجز، ثم SEC-02 للبقية (12.6) |
| SVC-FUT-01 إلى 03، 05 | ✅ | `ActiveServices`، ونسخة المدة والراحة، وشروط الإسناد |
| SVC-FUT-04، 06 | ✅ | «تحتاج معالجة» دون إلغاء |
| SVC-FUT-07 | ⏳ | BKE-DEF-09 |
| SCOPE-2.21 | ◐ | BKG-D06 |
| DEC-BOOKING-017، 021، 022 | ⏳ | BKE-DEF-04 و13 و03. المتطلبات مفتوحة |
| REQ-AUTH-39 | ✅ | مغلق في الكود: SEC-01 (بيانات الاعتماد) ثم SEC-02 (الشاشات ومنطقها، 12.6). SEC-01 نفسها باقية Code Verified — Pending Production Verification |
| ANIS-SEC-01 (RSK-SEC-01-01) | — | `c1f8d45` سلف لـ`34a8547` المنشور بحسب القسم 11.1. التحقق على الخادم لصاحب المشروع |

### 12.5 نتائج E6

| البيئة | الإجمالي | ناجح | متجاوز | فاشل | التحققات |
|---|---|---|---|---|---|
| Windows، SQLite في الذاكرة | 1617 | 1505 | 112 | 0 | 10468 |
| MariaDB 10.11.18 معزولة (Windows، +02:00) | 1617 | 1610 | 7 | 0 | 11358 |
| Pint و`git diff --check` | — | ناجح | — | — | — |

- **التزامن:** 44/44 بالوضعين على MariaDB 10.11.18 معزولة بتوقيت +02:00 (ضمن الحزمة).
- **اختبارات الطفرة (E5):** 38/38.
- **بروفة العرض الكاملة (E6):** 79/79 فحصًا على الكمبيوتر والجوال، بخادم ومُجدوِل فعليين وقاعدة `anis-demo.sqlite` في نسخة معزولة، وبأوامر القسم 15.1 من المحرك.
- **بروفة الترقية (E6):** من مخطط `34a8547` على MariaDB 10.11.18: الترحيلات الأربعة، والتراجع، والإعادة. بيانات الجداول السابقة مطابقة في كل مرة.
- **البناء:** إعادة البناء تُنتج الملفات نفسها المسجلة في Git.
- **المتجاوزات السبعة على MariaDB:** خاصة بـSQLite أو بصلاحية الروابط الرمزية على Windows. تفاصيلها في أسباب التخطي داخل الاختبارات.

---

### 12.6 SEC-02: لوحات الأدوار والواجهة العامة

| المعرّف | الحالة | الدليل |
|---|---|---|
| SEC-02-D1، D5 (F2) | ✅ | DC: استعلام مقدم الخدمة لا يقرأ أعمدة المستفيد، والمرافق لا يتلقى شيئًا من المريض |
| عزل الأدوار والملكية والتجريبي والحقيقي | ✅ | DC: الإسناد الفعلي فقط، والملكية المثبتة لا رقم الجوال، والأوضاع الثلاثة |
| SEC-02-D2، D3، D4 | ✅ | DC: لا نماذج ولا رسائل نجاح وهمية، ورسالة الطبي والعدلي |
| SEC-02-D6، D7، D8 | ✅ | HC: لا تواريخ ولا مقاعد ولا أسماء، والحجز من الكتالوج وحده |
| REQ-AUTH-39، SVC-FR-93 | ✅ | HC و`PublicCredentialsTest` |

الرموز: DC `tests/Feature/Http/Controllers/DashboardControllerTest.php`، وHC `tests/Feature/Http/Controllers/HomeControllerTest.php`. الحزمة: SQLite 1712 (1600 ناجحة، 112 متجاوزة)، وMariaDB 10.11.18 معزولة 1712 (1705 ناجحة، 7 متجاوزة)، دون فشل.

---

### 12.7 التجربة اليدوية للحجز (2026-12-02)

نفّذها صاحب المشروع على بيئة العرض المحلية (`000c59a`، قاعدة `anis-demo.sqlite`)، وتفاصيلها في ANIS-BOOKING-ENGINE-001 القسم 17.1. هذه تجربة يدوية مستقلة عن UAT-01 إلى UAT-35 للمرحلة 1 (القسم 8)، وعن الاختبارات الآلية في 12.5 و12.6.

| النوع | البنود |
|---|---|
| يدوي كامل | U-02، وU-21، والرحلة المتكاملة برقم مرجعي ANS-8RZ8EDMZ |
| يدوي جزئي | U-05 (الرمز الصحيح فقط)، وU-08 (الإسناد دون إعادته)، وU-18 (بعد الرقم المرجعي فقط) |
| آلي فقط | بقية بنود القسم 17 |

لا يتغير بها أي رمز حالة في هذه المصفوفة، ولا تُغلق متطلبًا مفتوحًا، ولا تُعد قبولًا من الجمعية.

---

### 12.8 النشر للعرض DEP-01 (2026-12-02)

نُشر `e18b1f9` على الاستضافة والحجز مغلق، وتفاصيله في ANIS-BOOKING-ENGINE-001 القسم 19.5 وDECISION-LOG 9.9. التحقق بعد النشر يدوي من صاحب المشروع على الإنتاج، وهو مستقل عن الاختبارات الآلية (12.5 و12.6) وعن التجربة اليدوية المحلية (12.7). **لا يتغير به أي رمز حالة**، لأنه يثبت النشر لا المتطلبات. AVL-AC-43 وBKE-AC-27 (MariaDB 11.4) باقيان غير منفّذين.

---

### 12.9 الحجز اليدوي بواسطة الإدارة (MB)

| المعرّف | الحالة | الدليل |
|---|---|---|
| MB-D1 الإقرار دون رمز | ✅ | ST: رفض دون إقرار دون كتابة، ولا رمز ولا تحقق مسجل، وتدقيق الإقرار والمصدر |
| MB-D2 المدير وحده | ✅ | ST وHT: المرشد والمدير الموقوف مرفوضان، والمساران تحت `manage-bookings` |
| MB-D3 التأكيد ثم الإسناد | ✅ | ST: «بانتظار الإسناد»، ثم الإسناد و«حجوزاتي» بالمسارات القائمة. «حجوزاتي» تشترط الرقم المثبت عند الدخول والرقم المرجعي معًا، ولا تعدّ الإقرار تحققًا، ولا تسجل `phone_verified_at` |
| MB-D4 المهلة والأفق | ✅ | ST: ما دون 4 ساعات، وما بعد 30 يومًا، وخارج الشبكة مرفوضة |
| MB-D5 البريد اختياري | ✅ | ST وHT: يُحفظ `null`، والبريد غير الصحيح مرفوض، وحجز الموقع ما زال يرفض البريد الفارغ. التراجع يُرفض قبل أي تعديل بوجود حجز بلا بريد، وسجل الترحيلات يبقى مطابقًا للبنية في الحالتين |
| MB-D6 الإشعار | ✅ | ST: إشعار واحد، وفشله يترك الحجز مؤكدًا |
| MB-D7 البوابة والفصل | ✅ | ST وHT: `off`، و`live` دون اعتماد، والرقم غير المصرح به مرفوضة، والحقيقي لا يحجب التجريبي |
| السعة والتزامن | ✅ | ST: الحجز المؤقت والمؤكد يشغلان السعة. CC: حجز إداري مقابل حجز الموقع، وحجزان إداريان، بالوضعين على MariaDB |
| التجربة اليدوية | ✅م | صاحب المشروع، 2026-12-02: الحجز الإداري ANS-R64QHJB3 دون بريد ودون رمز، و«بانتظار الإسناد»، والإقرار في السجل، ثم الإسناد (ANIS-BOOKING-ENGINE-001 القسم 14.5). ليست قبولًا من الجمعية |
| CNF-DEV-11 | ⏳ | تعارض مفتوح بانتظار الجمعية |

الرموز: ST `tests/Feature/Booking/StaffBookingTest.php`، وHT `tests/Feature/Http/Controllers/Staff/BookingAdminHttpTest.php`، وCC `tests/Feature/Booking/BookingConcurrencyTest.php`. الحزمة الكاملة على SQLite: 1729 اختبارًا (1613 ناجحة، 116 متجاوزة، منها 4 اختبارات تزامن جديدة لا تعمل إلا على MariaDB). على MariaDB 10.11.18 معزولة: اختبارات الحجز وشاشات الإدارة 242 من 242 دون تجاوز، ومنها التزامن بالوضعين. دون فشل. بعد تصحيح التراجع: الاختبارات المستهدفة على SQLite 30 ناجحة و24 تزامنًا متجاوزًا، وعلى MariaDB المعزولة 17 من 17.

### 12.10 نتائج الجلسات وتصحيحها (SR)

| المعرّف | الحالة | الدليل |
|---|---|---|
| SCOPE-2.14 و3.3، SR-1 وSR-3 | ✅ | SRT: التسجيل مرة واحدة بعد البداية من المسند إليه النشط فقط، والحالات الثلاث والسبب، والتشفير في القاعدة |
| SCOPE-2.15 و3.13، SR-5 | ✅ | SRT: نسخة جديدة والأصل كما هو، وطلب معلّق واحد، ورفض الاعتماد المكرر |
| SCOPE-6.8، SR-6 | ✅ | SRT وSRH: فتح المراجعة، والإجابة بالتصحيح، والإغلاق دون تغيير. قائمة «مراجعات معلّقة» للإدارة بنوع واحد من الحجوزات ودون محتوى |
| SCOPE-3.7، SR-4 | ✅ | SRT وSRH: الحالة دون محتوى، والاطلاع الموثّق بسبب يُدقَّق دون محتوى |
| SCOPE-6.9، SR-7 | ✅ | SRH: الحالات المبسطة في «سجلي» دون محتوى، والطلب المعلّق لا يظهر، و«قيد المراجعة» يزول بإغلاق المراجعة أو اعتماد تصحيحها |
| SR-2 والتعارض | ✅ | SRT وSRH: حالة الحجز لا تتغير، وتنبيه التعارض |
| منع التسرب | ✅ | SRT وSRH: لا محتوى في التدقيق أو السجلات أو الإخراج المتسلسل أو رسائل الرفض أو الجلسة، و`no-store` |
| المرشد البديل وإعادة الإسناد | ✅ | SRT وSRH: لا وصول لغير المؤلف، وإعادة الإسناد بعد البداية مرفوضة |
| التزامن | ✅ | CC: تسجيل ثلاثي واعتماد ثلاثي متزامنان، بالوضعين، على MariaDB |
| التراجع عن الترحيل | ✅ | SRT: رفض قبل أي تغيير بوجود نتائج، ونجاح بدونها مع اتساق سجل الترحيلات |
| التجربة اليدوية | ✅م | صاحب المشروع، 2026-12-03، 9 من 9: التسجيل، والحالة دون محتوى، والاطلاع الموثّق، وطلب التصحيح واعتماده، وبقاء النسخة الأصلية، والمراجعة وإغلاقها، والعرض المبسط للمستفيد، على ANS-8RZ8EDMZ (ANIS-BOOKING-ENGINE-001 القسم 14.6). ليست قبولًا من الجمعية |
| SCOPE-6.10 (SR-8) | ⏳ | مؤجل بقرار، مفتوح |
| CNF-DEV-12 | ⏳ | تعارض مفتوح بانتظار الجمعية |

الرموز: SRT `tests/Feature/Sessions/SessionResultsTest.php`، وSRH `tests/Feature/Http/Controllers/Staff/SessionResultHttpTest.php`، وCC `tests/Feature/Booking/BookingConcurrencyTest.php`. الحزمة الكاملة على MariaDB 10.11.18 معزولة: 1757 اختبارًا (1750 ناجحة، 7 متجاوزة كالسابق)، دون فشل، ومنها التزامن بالوضعين. الحزمة الكاملة على SQLite: 1757 اختبارًا، فشل منها 3 لأنها تتوقع سلوكًا قديمًا غيّرته المرحلة عمدًا (نص لوحة مقدم الخدمة، وقائمة الإجراءات التي يلزمها سبب). صُحّحت توقعاتها دون تغيير في كود التطبيق، وأعيد تشغيل ملفيها: 34 من 34. بعد مراجعة الإغلاق (قائمة المراجعات المعلّقة، وتنبيه سبب الاطلاع، واختبار «انتهى الموعد»): الملفات المتأثرة وحدها على SQLite، 60 من 60.

### 12.11 إدارة روابط الجلسات عن بُعد (LNK)

| المعرّف | الحالة | الدليل |
|---|---|---|
| LNK-1، BKE-DEF-15 (الحقل) | ✅آ | MLT: رابط حالي واحد مشفّر، والاستبدال يكتب فوقه، والتراجع عن الترحيل مرفوض بوجود رابط |
| LNK-2، BKE-FR-18 | ✅آ | MLT وMLH: المدير النشط وحده، والحجز المؤكد عن بُعد الذي لم ينتهِ، ومن نوع الوضع الحالي، ومستقل عن الإسناد |
| LNK-3، BKE-FR-27 | ✅آ | MLT: 22 حالة رفض (غير https، وبيانات اعتماد، ومسافات ومحارف تحكم ومحارف خطرة، وعناوين IP، ومضيف بلا نقطة، ومنفذ غير صالح، وطول زائد) دون أي تغيير، ولا طلب خارجي |
| LNK-4، BKE-DEF-10 (الرابط) | ✅آ | MLH: الزر للمرشد المسند في مواعيده القادمة ولصاحب الحجز في لوحته و«حجوزاتي». لا وصول لمرشد آخر أو حاجز سعة غير مسند أو مستفيد آخر أو مرافق |
| LNK-5 | ✅آ | MLT وMLH: إزالة ذرية مع الإلغاء وإعادة الجدولة وإعادة الإسناد، وفشل الإزالة يُرجع العملية. الإسناد الأول وحفظ الإسناد نفسه لا يزيلانه. الإخفاء بعد الإغلاق الإداري وانتهاء الموعد وفقدان الدور |
| LNK-6 ومنع التسرب | ✅آ | MLT وMLH: لا رابط في التدقيق أو الأحداث أو الإخراج المتسلسل أو رسائل الرفض أو الجلسة أو السجلات، و`no-store`، و`noopener noreferrer` |
| LNK-7 | ✅م | بالمراجعة: لا مسار إشعار أو قالب في `setMeetingLink` و`removeMeetingLink`، ولا ذكر للرابط في الإشعارات أو خدمة واتساب، وتنبيه المدير بالإبلاغ اليدوي دون إرسال الرابط في صفحة الحجز. لا تأكيد آلي لغياب الإشعار، والإبلاغ اليدوي لم يُجرَّب (L-4) |
| LNK-8 | ✅آ | MLH: الشارة والتصفية دون مهلة |
| التزامن | ✅آ | CC: إضافة الرابط مع الإلغاء لا تترك رابطًا على حجز ملغى، بالوضعين، على MariaDB |
| M-1 (أهلية المرشد) | ✅ | **Resolved — Manual Acceptance Passed** (صاحب المشروع، 2026-12-04، على بيئة العرض: إزالة الأهلية، وحجب الرابط، وخلو HTML لوحة المرشد منه، وبقاء الحجز والإسناد والرابط المحفوظ، واستمرار وصول المستفيد، وعودة الوصول باستعادة الأهلية، ثم أُعيد ارتباط المرشد بالخدمة). التفسير معتمد (DECISION-LOG 10.13). MLH: المرشد الذي فقد ارتباطه بالخدمة يبقى حجزه في قائمته دون رابط ولا «قيد التجهيز»، والرابط محفوظ، والمالك يراه. يعود باستعادة الأهلية. الحساب الموقوف مع بقاء دوره يُخرج دون رابط. إيقاف الخدمة لا يمنع الانضمام |
| L-1 (فك التشفير) | ✅ | **Resolved — Automated Verification & Owner Acceptance Passed** (صاحب المشروع، 2026-12-04): 14 سيناريو تحقق (L1-V01 إلى V14) كلها ناجحة، و192 اختبارًا (2,050 تأكيدًا) دون فشل أو تجاوز، وتحقق بالتعديل المؤقت (Mutation)، ودون تغيير في كود التطبيق. لا تجربة يدوية لفشل فك التشفير، بقرار صاحب المشروع. MLT وMLH: رابط مشفّر بمفتاح آخر لا يعطّل لوحة المرشد ولا صفحتي المالك ولا صفحة المدير، ولا يظهر هو ولا نصه المشفّر، ويُسجَّل تحذير بمعرّفين فقط. الاستبدال والإزالة يعملان، ولا حذف تلقائي |
| L-2 (`dontFlash`) | ✅ | **Resolved — Automated Verification & Owner Acceptance Passed** (صاحب المشروع، 2026-12-04): 12 سيناريو (L2-V01 إلى V12) ناجحة، و224 اختبارًا (2,176 تأكيدًا) دون فشل، وتحقق بالتعديل المؤقت لكل طبقة على حدة (`keepInput: false` في المتحكم، و`dontFlash` العام)، وأُعيد الملفان بايتًا ببايت، ودون تغيير في كود التطبيق. MLH: لا رابط في الجلسة ولا في الصفحة بعد التحويل ولا في السجلات، للرابط المرفوض بالتحقق أو بقاعدة العمل أو لغير المخوَّل، وبقية النماذج تحتفظ بمدخلاتها. متابعة بعد القبول: تقوية فحص الصفحة في `test_a_refused_link_is_never_flashed_back_or_logged` بـ `followingRedirects()` (BOOKING-ENGINE 14.7) |
| L-3 (وضع التشخيص) | ✅ | **L3-F1 — Resolved — Verification & Owner Acceptance Passed**، و**L-3 — Application-Level Verification & Owner Acceptance Passed** (صاحب المشروع، 2026-12-04: 12 معيارًا و16 إعدادًا، و93 اختبار روابط، و453 اختبارًا ناجحًا، و141,468 تأكيدًا، دون فشل). شرطا الإنتاج منفصلان: **Production APP_DEBUG=false — Pending Deployment Verification**، و**Production zend.exception_ignore_args=On — Pending Deployment Verification** (2026-12-04، باعتماد صاحب المشروع لاستراتيجية «Application-Level Remediation + Deployment Hardening»). السبب: Laravel يمرّر الرابط صريحًا إلى `Model::setAttribute()` و`Encrypter::encrypt()`، فيحمله تتبّع أي استثناء يقع أثناء التشفير إذا كان `zend.exception_ignore_args=Off`. المعالجة: `BookingAdmin::assignUrl()` يستبدل الاستثناء بـ `MeetingLinkFailure` دون ربط أو نسخ، بمعرّفات آمنة فقط، فينتهي الطلب بخطأ خادم 500 عام. MLH: 16 حالة (C1 إلى C4 × التشفير والحفظ × رابط أول واستبدال) دون أي جزء من الرابط في السجل المنسّق أو سلسلة الاستثناء أو إطاراتها أو الجلسة أو صفحة الخطأ وJSON مع إيقاف التشخيص، مع رفع حد طول الوسائط إلى 1000000، والتراجع الكامل، وبقاء الرابط السابق، ودون تدقيق أو حدث، ثم التعافي. التعديل المؤقت M4 إلى M8 أفشلها كلها. يبقى: صفحة HTML في وضع التشخيص تعرض جسم الطلب، والتحقق في الإنتاج **Pending Deployment Verification** (BOOKING-ENGINE 14.7 والقسم 20 البند 6) |
| L3-FU-01 (فك التشفير) | ✅ | **L3-FU-01 — Resolved — Verification & Owner Acceptance Passed** (صاحب المشروع، 2026-12-04، مع قبول قيد سياق `ViewException` دون معرّفين، ودون تعديل إضافي). **L3-FU-01 — تعرّض محتمل للنص المشفّر عند فشل غير متوقع في فك التشفير** (سُجّل بقرار صاحب المشروع 2026-12-04 بحالة «Open — Security Verification Pending»، والتحقق وحده مأذون). **الحالة بعد التحقق: Open — Exposure Confirmed (Low) — Pending Owner Decision.** لا تعديل في كود التطبيق. MLH، 40 حالة (C1 إلى C4 × فشل بعد فك الحمولة أو داخل حلقة المفاتيح × صفحة المدير ولوحة المرشد ولوحة المستفيد و«حجوزاتي» ومقارنة الرابط عند الاستبدال)، بمشفّر Laravel الحقيقي ومفتاح اصطناعي، والاستثناء يُنشأ عند الفشل، ويُتحقق من مروره بـ `Encrypter::decrypt()` تحت `BookingMeetingLink::readableUrl()`. لا رابط مخزّن ولا مضيفه ولا رمزه ولا مفتاح في أي حالة، في السجل أو سلسلة الاستثناء أو الجلسة أو ردود HTML وJSON (والرابط الجديد في الاستبدال كذلك إلا في صفحة HTML مع التشخيص، عبر فاحص الطلب؛ صُحّح في L-4)، ولا تغيير في الصفوف أو التدقيق أو الأحداث. لكن مع `zend.exception_ignore_args=Off` يحمل تتبّع الاستدعاءات **النص المشفّر المخزّن** في إطارات Laravel (`getJsonPayload` و`Encrypter::decrypt` و`fromEncryptedString` و`castAttribute` و`transformModelValue`): كاملًا في السجل المنسّق إذا رُفع `zend.exception_string_param_max_len`، وبالحد الافتراضي 15 محرفًا يظهر في السجل بادئة غير سرية فقط (ترميز `{"iv":"` وبضعة محارف من IV العلني)، لكن كائن الاستثناء نفسه يحمل النص المشفّر كاملًا في وسائط إطاراته أيًا كان الحد، ولا يقرؤه اليوم إلا سجل الملفات (لا Sentry ولا Flare ولا غيرهما). المفتاح محجوب في Laravel (`validMacForKey` و`hash`) وفي PHP (`openssl_decrypt` و`hash_hmac`)، والنص الصريح لا يمر وسيطًا. مع `On` لا شيء. الخطورة منخفضة: النص المشفّر لا يُقرأ دون `APP_KEY`، لكنه يبقى في السجلات بعد إزالة الرابط، فيُقرأ إن انكشف المفتاح لاحقًا. صفحة HTML في وضع التشخيص لا تعرضه، وتعرض جسم الطلب عند الاستبدال كما هو موثّق في L-3. لا يُبطل معيارًا مقبولًا في L-3 أو L3-F1. المعالجة المقترحة، غير منفّذة: في `readableUrl()` بعد التقاط `DecryptException` كما هو، يُستبدل أي استثناء آخر باستثناء نظيف يُنشأ في هذا الإطار (على غرار `MeetingLinkFailure`، بعملية `meeting_link.read`) دون ربط أو نسخ. **ثم (2026-12-04، بقرار صاحب المشروع): L3-FU-01 — Remediated — Verification Passed — Pending Owner Acceptance.** في `readableUrl()` يبقى التقاط `DecryptException` كما هو، ويُستبدل أي استثناء آخر بـ `MeetingLinkFailure` (`meeting_link.read`) دون ربط أو نسخ. 40 حالة ناجحة، وست طفرات مكتشفة، وانحدار 517 اختبارًا دون فشل، والحزمة الكاملة: 1,895 اختبارًا: 1,773 ناجحًا، و122 متخطّى (تحتاج MariaDB أو InnoDB، أو خاصة بـ SQLite)، و157,124 تأكيدًا، دون فشل. الخطورة منخفضة مقبولة، وتمنع القبول النهائي لـ LNK. الشرطان في النشر باقيان (ANIS-BOOKING-ENGINE-001، 14.7). |
| L-4 (التوثيق والتتبع) | ✅ | **L-4 — Resolved — Documentation & Traceability Verification and Owner Acceptance Passed** (صاحب المشروع، 2026-12-04، بالمعايير الأربعة عشر كلها). حالة BKE-FR-18 و27 بمستوياتها، وLNK-7، والضوابط التسعة، والمتجاوزات الـ 122، والقبول اليدوي، أدناه وفي BOOKING-ENGINE 14.7. الملاحظات الخمس الأصلية مقبولة كلها، وهذا ليس قبولًا نهائيًا لـ LNK |
| BKE-DEF-10 (الوصول دون حساب) | ⏳ | مؤجل، مفتوح |
| SCOPE-PND-07، وDEV-PND-04، وSCOPE-PND-18، وأ.5.30 إلى أ.5.32 | ⏳ | معلّقة لدى الجمعية أو خارج النظام |

الرموز: MLT `tests/Feature/Booking/MeetingLinkTest.php`، وMLH `tests/Feature/Http/Controllers/Staff/MeetingLinkHttpTest.php`، وCC `tests/Feature/Booking/BookingConcurrencyTest.php`. شُغّلت على SQLite الحزمة الكاملة مرة واحدة لأن التعديل يمس مكونات مشتركة: 1813 اختبارًا (1691 ناجحة، و122 متجاوزة؛ تركيبها مصحّح في L-4 أدناه)، دون فشل. وعلى MariaDB 10.11.18 معزولة جديدة (`anes_tmp_lnk`، المنفذ 33319): حارس القاعدة 82، وMLT 37، وMLH 14، وCC بالوضعين 27 و27، وStaffBookingTest 12، وSessionResultsTest 12، كلها ناجحة. لم تُشغَّل الحزمة الكاملة على MariaDB، فهي ليست بديلًا عن التحقق النهائي قبل الإطلاق.

**معالجة ملاحظات المراجعة (0.13.1):** على SQLite: MLT وMLH 58 من 58، واختبارات الانحدار المتأثرة 298 من 298، والحزمة الكاملة مرة واحدة لأن `bootstrap/app.php` عام: 1820 اختبارًا (1698 ناجحة، و122 متجاوزة؛ تركيبها مصحّح في L-4 أدناه)، دون فشل. لم تُشغَّل MariaDB في هذه الجولة (لا ترحيل ولا تغيير في الأقفال). **الحالة:** Implemented — Pending Final Verification & Manual Acceptance. التجربة اليدوية لصاحب المشروع لم تُجرَ عندها، ثم قُبل يدويًا نطاق M-1 وحده (أدناه).

**الضوابط التسعة الأصلية (L-4):** من مصفوفة مراجعة LNK في 2026-12-03، ولم تكن مرقّمة في الوثائق، والضابط 3 مذكور بالرقم في سجل القرارات 10.13.

| الضابط | المضمون | الحالة | الدليل |
|---|---|---|---|
| 1 | زر الانضمام للمرشد المسند في لوحته | ✅آ | MLH؛ ويدويًا في نطاق M-1 |
| 2 | صاحب الحجز وحده، دون صلاحية للمرافق أو الضيف | ✅آ | MLH؛ وصول المستفيد يدويًا في M-1 |
| 3 | الإخفاء بعد الانتهاء أو الإغلاق أو الإلغاء أو فقدان الصلاحية (تفسير M-1 المعتمد) | ✅آ | MLH؛ فقدان الأهلية واستعادتها يدويًا (M-1) |
| 4 | `noopener` و`noreferrer` و`referrerpolicy` | ✅آ | MLH |
| 5 | عدم التسرب و`no-store` | ✅آ | MLT وMLH وL-1 وL-2 وL3-F1 وL3-FU-01؛ وخلو HTML لوحة المرشد يدويًا (M-1)، والتدقيق دون الرابط (السجلان A وB) |
| 6 | لا إزالة عند الإسناد الأول أو حفظ الإسناد نفسه، وتنبيه بأن الإزالة لا تلغي الرابط لدى المزود | ✅آ | MLT؛ وحفظ الإسناد نفسه يدويًا (السجل B)، والإسناد الأول يدويًا (UAT-02) |
| 7 | الإبلاغ يدوي | ✅م | LNK-7 أعلاه |
| 8 | عدم إغلاق BKE-DEF-10 وBKE-DEF-15 | ✅م | DEF-10 جزئي (الوصول دون حساب مفتوح)، وDEF-15 بقدر الحقل والعرض (BOOKING-ENGINE القسم 10) |
| 9 | بقاء البنود المعلّقة لدى الجمعية مفتوحة | ✅م | سجل القرارات 10.13 |

**القبول اليدوي لـ LNK (L-4، مطابقة الأدلة دون تنفيذ، 2026-12-04):**

**مصدر الأدلة اليدوية:** (أ) قبول M-1، مسجّل في هذه المصفوفة وفي سجل جلسة العمل. (ب) السجلّان A وB أدناه: **ملخص استرجاعي** قدّمه صاحب المشروع في 2026-12-04 لجلسة قبول يدوية أجراها على بيئة العرض بإرشاد ChatGPT، مستند إلى لقطات شاشة اطّلع عليها مراجع جانب صاحب المشروع وإلى تأكيدات صاحب المشروع. لم يشهد Claude هذه التجارب، ولم يطّلع على اللقطات، ولا تُحفظ في المستودع، ولم تُعد تجربة شيء. غياب التأكيد عن سجلات المستودع أو جلسة Claude لا يعني أن التجربة لم تُجرَ. لا يُربط الحجزان بالتسميات H1 إلى H4 لعدم وجود ربط موثّق.

**السجل A:** `ANS-78893YAJ`، بيئة العرض، 2026-12-04. المستفيد التجريبي عبدالله محمد السبيعي، والمرشد أ. عبدالرحمن البقمي، وخدمة «جلسة دعم روحي (تجريبي)»، عن بُعد، الموعد الأصلي 2026-12-06 09:00 بتوقيت الرياض. الدوران: المدير والمستفيد. النتائج: إضافة الرابط، ثم استبداله، ثم إزالته، ثم إضافته مرة أخرى، وعرض الحجز للرابط `https://meet.example.test/room-1`، وتدقيق يذكر إجراءات الرابط دون الرابط نفسه. ثم الإلغاء من المدير مع رسالة نجاح، وتغيّر الحالة إلى «ملغى»، وإزالة الرابط تلقائيًا، وظهور الإلغاء وإزالة الرابط في التدقيق الساعة 13:59، وظهور الحجز الملغى في قائمة المستفيد دون زر انضمام.

**السجل B:** `ANS-QBXCD8N5`، بيئة العرض، 2026-12-04. المستفيد نفسه، والمرشد الأصلي أ. عبدالرحمن البقمي، والخدمة نفسها، عن بُعد، الموعد الأصلي 2026-12-06 14:00 بتوقيت الرياض. الأدوار: المدير والمستفيد والمرشد الأصلي والمرشد البديل. النتائج: **إعادة الجدولة:** إضافة رابط، ثم إعادة الجدولة إلى 2026-12-07 09:00 بالمرشد نفسه، وإزالة الرابط تلقائيًا، وظهور إعادة الجدولة وإزالة الرابط في التدقيق الساعة 14:28، وظهور الموعد الجديد و«رابط الجلسة قيد التجهيز» في لوحتي المستفيد والمرشد. **حفظ الإسناد نفسه:** إضافة `https://meet.example.test/room-4` الساعة 14:37، ثم حفظ الإسناد إلى المرشد نفسه، فبقي الرابط دون تغيير ودون إجراء إزالة في التدقيق. **إعادة الإسناد إلى مرشد آخر:** ربط المدير د. صالح الشهري بالخدمة، فظهر المرشدان في قائمة المؤهلين، ثم أُعيد الإسناد إليه: بقي الحجز مؤكدًا بالموعد نفسه، وأُزيل الرابط تلقائيًا، وظهرت إعادة الإسناد وإزالة الرابط في التدقيق الساعة 14:54، ولم يعد المرشد الأصلي يرى الحجز في مواعيده القادمة، ورآه المرشد الجديد مع «قيد التجهيز»، ثم أضاف المدير `https://meet.example.test/room-5` الساعة 15:00. **M-1:** القبول المعتمد سابقًا كما هو، دون إعادة فتح.

| السيناريو | الحالة اليدوية | نوع الدليل | الدليل الآلي |
|---|---|---|---|
| إضافة الرابط، واستبداله، وإزالته، وإعادة إضافته | ناجح | ملخص استرجاعي وتأكيد صاحب المشروع، بلقطات اطّلع عليها مراجع جانبه (A) | ✅ MLT وMLH |
| تدقيق إجراءات الرابط دون الرابط | ناجح | كما سبق (A، وB في 14:28 و14:54) | ✅ |
| الإلغاء يزيل الرابط، والمستفيد يرى الحجز الملغى دون زر | ناجح | كما سبق (A، 13:59) | ✅ |
| إعادة الجدولة بالمرشد نفسه تزيل الرابط، و«قيد التجهيز» للمستفيد والمرشد | ناجح | كما سبق (B، 14:28) | ✅ |
| حفظ الإسناد نفسه لا يزيل الرابط | ناجح | كما سبق (B، 14:37) | ✅ |
| إعادة الإسناد إلى مرشد آخر تزيل الرابط، والمرشد الأصلي يفقد الحجز، والجديد يراه | ناجح | كما سبق (B، 14:54 و15:00) | ✅ |
| فقدان الأهلية واستعادتها، وبقاء وصول المستفيد، وخلو HTML لوحة المرشد | ناجح | M-1، مقبول ومسجّل في المشروع | ✅ |
| ظهوره للمرشد المسند المؤهل ولصاحب الحجز | ناجح | M-1، وB (لوحتا المستفيد والمرشد الجديد) | ✅ |
| حجبه عن مرشد غير مسند | ناجح جزئيًا، ومفتوح لبقية التغطية (UAT-06) | B: المرشد الأصلي لم يعد يرى الحجز بعد إعادة الإسناد. لم يُجرَّب مرشد آخر لم يُسند إليه الحجز قط ولا الوصول المباشر بالعنوان | ✅ |
| رفض الرابط غير الصالح | ناجح (UAT-01) | Owner-led Manual UAT — ChatGPT-guided، بلقطات وتأكيد صاحب المشروع؛ الطول فوق 2048 آلي فقط | ✅ 22 حالة |
| بقاء الرابط عند الإسناد الأول | ناجح (UAT-02) | Owner-led Manual UAT — ChatGPT-guided، بلقطات وتأكيد صاحب المشروع | ✅ |
| الإخفاء بعد انتهاء الموعد | معلّق | — | ✅ |
| الإخفاء بعد الإغلاق الإداري | معلّق | — | ✅ |
| الحجز الحضوري دون إدارة رابط | معلّق | — | ✅ |
| الضيف والمستخدم غير المخوّل | معلّق | — | ✅ |
| الشارة والتصفية «دون رابط» (LNK-8) | معلّق | — | ✅ |
| الجوال وRTL والروابط الطويلة | معلّق | — | — |
| الفتح في نافذة جديدة وحماية المُحيل | معلّق يدويًا | — | ✅ (فحص السمات في HTML) |
| الإبلاغ اليدوي عبر واتساب دون الرابط (LNK-7) | معلّق | — | لا تأكيد آلي؛ غياب مسار الإشعار متحقق بالمراجعة وحدها |
| فشل فك التشفير (L-1) | لا ينطبق | بقرار صاحب المشروع | ✅ |
| صفحة التشخيص (L-3) | لا ينطبق يدويًا | شرط نشر (BOOKING-ENGINE القسم 20، البند 6) | ✅ |

**تأكيد صاحب المشروع المكتوب (2026-12-04، «ANIS — L-4 Owner Acceptance & Manual UAT Readiness»):** أكّد صحة الملخصين ونتائجهما وأوقاتهما، دون إعادة أي تجربة. يبقى المصدر كما هو: قبول يدوي في 2026-12-04 بإرشاد ChatGPT لدى صاحب المشروع، وأدلة استرجاعية قُدّمت لـ Claude، ولم يشهد Claude التجارب الأصلية، ولا ربط بـ H1 إلى H4.

| البند | التأكيد |
|---|---|
| السجل A (`ANS-78893YAJ`) | **مؤكَّد كتابيًا:** النتائج لوحظت كما وردت، بتاريخ 2026-12-04، على بيئة العرض |
| السجل B (`ANS-QBXCD8N5`) | **مؤكَّد كتابيًا:** كذلك، ومنها الأوقات 14:28 و14:37 و14:54 و15:00 |
| حفظ اللقطات | **معتمد:** `ANIS-Acceptance-Evidence/LNK/2026-12-04/` وفيه `Record-A/` و`Record-B/` و`M-1/` و`Remaining-UAT/`، خارج مستودع Git. هيكل معتمد فقط: لم يُتحقق من وجود المجلدات ولا من حفظ اللقطات فيها، ولا تُعد مؤرشفة قبل تأكيد صاحب المشروع. لا لقطات في المستودع |

القائمة المتبقية بخطواتها (UAT-01 إلى UAT-10) في ANIS-BOOKING-ENGINE-001 (14.7)، يُنفّذها صاحب المشروع بالترتيب بإرشاد ChatGPT، ولا يُعد بند ناجحًا قبل دليله الفعلي وتأكيد صاحب المشروع.

**نتائج القبول اليدوي المتبقي (2026-12-04، اعتماد صاحب المشروع «ANIS — LNK Manual UAT: UAT-01 & UAT-02 Acceptance and UAT-03 Readiness»):** المصدر: **Owner-led Manual UAT — ChatGPT-guided**، على بيئة العرض، بلقطات وتأكيدات صاحب المشروع المباشرة. لم ينفّذها Claude ولم يشهدها، ولم يطّلع على اللقطات. اللقطات معتمد حفظها في `ANIS-Acceptance-Evidence/LNK/2026-12-04/Remaining-UAT/UAT-01/` و`.../UAT-02/`، ولم يُتحقق من وجودها، فلا تُعد مؤرشفة. الأوقات كما تعرضها الواجهة بتوقيت الرياض، وقد انتقل تاريخها إلى 2026-12-05 أثناء UAT-02.

| البند | الحجز | الحالة | الدليل | حدوده |
|---|---|---|---|---|
| UAT-01 رفض الرابط غير الصالح | `ANS-QBXCD8N5` (الرابط `https://meet.example.test/room-5`، آخر تحديث 2026-12-04 15:00) | **Manual Acceptance Passed — Owner Approved** | لقطات الحالة الأصلية واختبار HTTP، وتأكيد صاحب المشروع لبقية المدخلات الثمانية (HTTP، وعنوان IP، وبيانات اعتماد، ومسافة، ووسم HTML، وlocalhost، و`javascript:`، وحقل فارغ)، ولبقاء الرابط ووقته، وخلو التدقيق، وتفريغ الحقل، وغياب `room-x` من مصدر HTML، واختفاء الرسالة بعد التحديث، وبقاء وصول المرشد والمستفيد | البحث في مصدر HTML يثبت غياب القيمة المبحوث عنها وحدها، لا تدقيقًا شاملًا للجلسة أو لمسارات التسرب. الطول فوق 2048 يمنعه الحقل، ورفضه في الخادم آلي فقط |
| UAT-02 الإسناد الأول | `ANS-WBN4W9B6` (جلسة دعم روحي (تجريبي)، 2026-12-06 11:00، مؤكد عن بُعد دون إسناد ودون رابط؛ السعة لدى أ. عبدالرحمن البقمي) | **Manual Acceptance Passed — Owner Approved** | إضافة `https://meet.example.test/room-uat02` الساعة 00:06، ثم الإسناد الأول إلى أ. عبدالرحمن البقمي الساعة 00:11، وبقاء الرابط ووقت تحديثه (00:06)، وبقاء الحجز مؤكدًا بموعده، وتسجيل الإسناد دون إزالة رابط، وزر الانضمام في حسابي المرشد والمستفيد (لقطات) | لم يُفتح الرابط الخارجي، ولم يُفحص `href` مباشرة في حسابي المرشد والمستفيد |
| UAT-03 انتهاء الموعد — المرحلة A (قبل البداية) | `ANS-MDJNNCQH` (استشارة فقهية (تجريبي)، د. صالح الشهري، 2026-12-05 من 14:00 إلى 14:30، مؤكد عن بُعد، `https://meet.example.test/room-uat03`، آخر تحديث 00:45) | **Phase A — Manual Acceptance Passed — Owner Approved**؛ المرحلتان B وC معلّقتان، وUAT-03 غير مقبول | Owner-led Manual UAT — ChatGPT-guided: إنشاء إداري 00:42، وإسناد 00:43، ورابط 00:45، وخط أساس المدير والتدقيق، وظهور الرابط للمرشد والمستفيد (حجوزاتي واللوحة)، وتطابق `href` بنسخ عنوان الرابط في الحسابين (لقطات وتأكيدات) | تطابق الحالة المحفوظة (قراءة فقط): الإنشاء 21:42:11 والإسناد 21:43:12 والرابط 21:45:24 UTC، ولا نتيجة جلسة، والإشعار إلى السجل وحده («log driver, not sent») |

**تطابق الحالة المحفوظة (قراءة فقط لقاعدة العرض، 2026-12-04 21:25 UTC، أثناء تجهيز UAT-03):** ليس دليل تنفيذ ولا بديلًا عن تأكيد صاحب المشروع. رابط `ANS-QBXCD8N5` لم يتغير وقته (12:00:50 UTC، أي 15:00). وفي `ANS-WBN4W9B6` حُفظ الرابط 21:06:34 UTC (00:06) ثم الإسناد 21:11:36 UTC (00:11)، وآخر قيدين في التدقيق `booking.meeting_link_set` ثم `booking.assigned`، دون إزالة بعدهما.

**القبول اليدوي المتبقي:** 2 من 10 (20%). UAT-01 وUAT-02 مقبولان، وUAT-03 إلى UAT-10 معلّقة. LNK: Implemented — Pending Final Verification & Manual Acceptance، وهذا ليس قبولًا نهائيًا ولا إذنًا بالإطلاق.

**التحقق النهائي FV-01 وFV-02 (2026-12-05):** FV-01 مقبول. FV-02 أُوقف بقرار صاحب المشروع، ونتائجه غير مقبولة بعد: UAT-05 محجوب لأن الحضوري مقفل بالإعداد، وUAT-06 دون مخالفة، وUAT-07 ناجح على المعيار الأصلي، وUAT-08 إلى UAT-10 جزئية. التفاصيل والمتبقي لقبول LNK في ANIS-BOOKING-ENGINE-001 (14.7). التقدّم المقبول يبقى 2 من 10.

**جرد المتجاوزات الـ 122 (L-4):** من تقرير JUnit لتشغيل SQLite الكامل 2026-12-04 (1,895 اختبارًا)، والسبب من شرط التخطي في كل ملف لأن JUnit لا يحفظ نصه. كلها كانت قبل L3-FU-01، والجديد منها في LNK حالتا سباق الرابط مع الإلغاء في CC.

| الملف | العدد | السبب | MariaDB |
|---|---|---|---|
| `Booking/BookingConcurrencyTest` (27 طريقة × وضعان، منها سباق الرابط، جديد في LNK) | 54 | Requires separate connections to an isolated InnoDB database. | نعم |
| `Catalog/CatalogConcurrencyTest` | 17 | Needs separate connections to a MariaDB test database. | نعم |
| `Deploy/UtcCorrectionScriptTest` | 9 | The script needs a MariaDB test database. | نعم |
| `Catalog/CatalogLockWaitTest` | 6 | Needs a MariaDB test database. | نعم |
| `Concurrency/LockWaitTest` | 5 | Needs a MariaDB test database. | نعم |
| `WhatsApp/WebhookConcurrencyTest` | 5 | Needs a second connection to a MariaDB test database. | نعم |
| `Staff/Catalog/CatalogFailureTest::test_errors_in_the_data_or_the_code_stay_server_errors` (حالات mysql الخمس) | 5 | A mysql error code. | نعم (MariaDB أو MySQL) |
| `Console/Commands/WhatsAppServerControlConcurrencyTest` | 4 | Needs a second connection to a MariaDB test database. | نعم |
| `Console/Commands/WhatsAppTokenMonitorConcurrencyTest` | 4 | Needs a second connection to a MariaDB test database. | نعم |
| `Staff/Catalog/CatalogFailureTopLevelTest` | 4 | Needs an independent connection to a MariaDB test database. | نعم |
| `Availability/AvailabilityConcurrencyTest` | 3 | Needs separate connections to a MariaDB test database. | نعم |
| `Staff/WhatsAppActivationConcurrencyTest` | 3 | Needs a second connection to a MariaDB test database. | نعم |
| `DatabaseTimezoneTest` | 2 | Needs a MariaDB test database. | نعم |
| `Seeders/DemoSeedGuardTest::test_refuses_a_link_to_another_file` | 1 | This system does not allow this account to create symbolic links. | لا: Windows دون صلاحية الروابط الرمزية |
| **المجموع** | **122** | | 121 نعم، و1 منصة |


## 13. سجل التغييرات

| الإصدار | التاريخ | الحالة | التغيير |
|---|---|---|---|
| 0.1.0 | 2026-11-29 | Draft — Pending Owner Review | الإصدار الأول ضمن B6 |
| 0.2.0 | 2026-11-29 | Draft — Pending Owner Review | B6.7: نتائج UAT، وإغلاق SVC-ERR-16 ورسالة غياب القفل، وإضافة CF |
| 0.3.0 | 2026-11-29 | Draft — Pending Owner Review | B6.8: نتائج مراجعة سجل التدقيق، وREV-B6-01 إلى 04، وإضافة CT وOF، ومخاطر T02-01 |
| 0.4.0 | 2026-11-30 | Draft — Pending Owner Review | النتائج النهائية على Linux وWindows، وإصلاح توافق المسارات، وتسجيل الإغلاق التقني لـ B6 |
| 0.5.0 | 2026-11-30 | Draft — Pending Owner Review | T02-01a: نتيجة فحص الإنتاج والمعالجات المعتمدة |
| 0.6.0 | 2026-11-30 | Draft — Pending Owner Review | القسم 11.1: إغلاق نشر المرحلة 1 على `34a8547`، مع إبقاء المؤجلات والمخاطر المقبولة دون احتسابها ناجحة. آلية هذا النشر: Terminal على ست مراحل مع dry-run لسكربت النشر، والآلية الاعتيادية مستقبلًا cPanel Git™ |
| 0.7.0 | 2026-12-01 | Draft — Pending Owner Review | القسم 12: تتبع المرحلتين 2 و3 ونتائج E6. إعادة ترقيم سجل التغييرات إلى 13 |
| 0.7.1 | 2026-12-02 | Draft — Pending Owner Review | SEC-01: تحديث REQ-AUTH-39 في 12.4 |
| 0.8.0 | 2026-12-02 | Draft — Pending Owner Review | SEC-02: إغلاق SVC-FR-93، وREQ-AUTH-39 في الكود، وإضافة 12.6 |
| 0.9.0 | 2026-12-02 | Draft — Pending Owner Review | إضافة 12.7: التجربة اليدوية للحجز، مفصولة عن الاختبارات الآلية. لا تغيير في أي حالة |
| 0.10.0 | 2026-12-02 | Draft — Pending Owner Review | إضافة 12.8: النشر للعرض DEP-01 على `e18b1f9`. لا تغيير في أي حالة |
| 0.11.0 | 2026-12-02 | Draft — Pending Owner Review | إضافة 12.9: الحجز اليدوي بواسطة الإدارة (MB-D1 إلى D8) |
| 0.12.0 | 2026-12-03 | Draft — Pending Owner Review | إضافة 12.10: نتائج الجلسات وتصحيحها (SR-1 إلى SR-9)، ونتيجة التجربة اليدوية لصاحب المشروع |
| 0.13.0 | 2026-12-04 | Draft — Pending Owner Review | إضافة 12.11: إدارة روابط الجلسات عن بُعد (LNK-1 إلى LNK-8)، وتحديث BKE-FR-18 و27 |
| 0.13.1 | 2026-12-04 | Draft — Pending Owner Review | معالجة ملاحظات مراجعة LNK: الرمز ✅آ، وحالة BKE-FR-18 و27 وصفوف 12.11 «Automated Verification Passed — Manual Acceptance Pending»، وصفوف M-1 وL-1 وL-2 وL-3. لا قبول يدوي |
| 0.13.2 | 2026-12-04 | Draft — Pending Owner Review | صفا M-1 وL-3 في 12.11: اعتماد التفسير، و`APP_DEBUG=false` في بيئة العرض. لا قبول يدوي |
| 0.13.3 | 2026-12-04 | Draft — Pending Owner Review | صفا M-1 وL-1 في 12.11: تسجيل القبول اليدوي لـ M-1، وقبول صاحب المشروع لـ L-1 بعد التحقق النهائي. LNK كلها لم تُقبل بعد |
| 0.13.4 | 2026-12-04 | Draft — Pending Owner Review | صفا L-2 وL-3 في 12.11: قبول صاحب المشروع لـ L-2، وملاحظة L3-F1 المفتوحة. الرمز ✅آ في صف L-2 السابق مقصود (التعريف في أول الوثيقة)، وليس خللًا في الترميز. LNK كلها لم تُقبل بعد |
| 0.13.5 | 2026-12-04 | Draft — Pending Owner Review | صف L-3 في 12.11: معالجة L3-F1 والتحقق منها على مستوى التطبيق، بانتظار قبول صاحب المشروع. التحقق في الإنتاج معلّق. L-3 وLNK لم تُقبلا |
| 0.13.6 | 2026-12-04 | Draft — Pending Owner Review | 12.11: قبول صاحب المشروع لـ L3-F1 وL-3 على مستوى التطبيق، وصف L3-FU-01 بنتيجة التحقق (تعرّض منخفض للنص المشفّر مؤكد، بانتظار قرار صاحب المشروع). LNK لم تُقبل |
| 0.13.7 | 2026-12-04 | Draft — Pending Owner Review | 12.11: معالجة L3-FU-01 بقرار صاحب المشروع والتحقق منها (Remediated — Verification Passed — Pending Owner Acceptance). L3-FU-01 لم تُغلق، وLNK لم تُقبل |
| 0.13.8 | 2026-12-04 | Draft — Pending Owner Review | 12.1 و12.11 (L-4): قبول L3-FU-01، وحالة BKE-FR-18 و27 بمستوياتها، وصف LNK-7، والضوابط التسعة، ومصفوفة القبول اليدوي، وجرد المتجاوزات الـ 122 وتصحيح وصفها، وتصحيح عبارة خلو HTML، ورمز ✅آ في مفتاح القسم 12. L-4 بانتظار القبول، وLNK لم تُقبل |
| 0.13.9 | 2026-12-04 | Draft — Pending Owner Review | 12.11 (L-4): مصفوفة القبول اليدوي بالسجلين A (`ANS-78893YAJ`) وB (`ANS-QBXCD8N5`) الاسترجاعيين ومصدرهما وحدوده، وجدول التأكيد المكتوب، وتفسير AC-L4-10، والضابطان 5 و6. لا تنفيذ لتجارب، وL-4 بانتظار القبول، وLNK لم تُقبل |
| 0.13.10 | 2026-12-04 | Draft — Pending Owner Review | 12.11: قبول صاحب المشروع لـ L-4، وتأكيده المكتوب للسجلين A وB، وسياسة حفظ اللقطات خارج المستودع (غير منفّذة بعد)، وترقيم القائمة المتبقية UAT-01 إلى UAT-10، وإبقاء حجب المرشد غير المسند مفتوحًا (UAT-06). LNK لم تُقبل |
| 0.13.11 | 2026-12-04 | Draft — Pending Owner Review | 12.11: قبول صاحب المشروع لـ UAT-01 (رفض الرابط غير الصالح) وUAT-02 (الإسناد الأول) بمصدرهما وحدودهما، وتطابق الحالة المحفوظة للقراءة فقط، والتقدّم 2 من 10، وتحديث الضابط 6. LNK لم تُقبل |
| 0.13.12 | 2026-12-05 | Draft — Pending Owner Review | 12.11: قبول المرحلة A من UAT-03 (`ANS-MDJNNCQH`) بمصدرها وتطابق حالتها المحفوظة. المرحلتان B وC معلّقتان، والتقدّم 2 من 10. LNK لم تُقبل |
| 0.13.13 | 2026-12-05 | Draft — Pending Owner Review | 12.11: إشارة إلى نتائج التحقق النهائي FV-01 وFV-02 (موقوف) بحالاتها الفعلية، دون تغيير في التقدّم المقبول (2 من 10) أو المعايير |
