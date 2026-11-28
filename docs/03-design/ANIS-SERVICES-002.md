# ANIS-SERVICES-002 — التصميم التقني لوحدة إدارة الخدمات ومقدمي الخدمة

| البند | القيمة |
|---|---|
| المعرّف | ANIS-SERVICES-002 |
| الإصدار | 1.0.0 |
| التاريخ | 2026-11-28 |
| الحالة | Approved (Internal — Owner, for Development) — Pending Association Approval |
| تاريخ الاعتماد الداخلي | 2026-11-28 (ANIS — Approve SERVICES-002 & Implement B1)، مع القرارات TD-01 إلى 03 والتصحيحات REV-TD-01 إلى 04 |
| يستند إلى | ANIS-SERVICES-001 1.0.0، والقرارات ANIS-DEV-DEC-003 إلى 009 |
| مرجع الكود | `main` عند `ae02d29`. لا تغيير في الكود منذ `c1f8d45` |
| المسار | `docs/03-design/ANIS-SERVICES-002.md` |
| التنفيذ | ANIS-SERVICES-003، بالدفعات B1 إلى B6 (القسم 10) |

> التصميم مبني على البنية الفعلية: Laravel 13.42، وEnums في `App\`، وخدمات أعمال في `App\Services\<Area>`، ونمط سجل `WhatsAppSettingsAudit`، والوسيط `role:staff`، والمكون `x-staff-layout`، وأسلوب `data-confirm` في `staff.js`. لا مكتبات ولا طبقات جديدة.

---

## 1. نموذج البيانات

### 1.1 `services`

| العمود | النوع | قيود |
|---|---|---|
| `id` | `id()` | |
| `name` | `string(150)` | الاسم كما أُدخل بعد إزالة المسافات الطرفية |
| `name_key` | `char(64)` | **`unique`**. بصمة SHA-256 بالحروف الست عشرية للاسم المُطبَّع (القسم 1.6، TD-01، REV-TD-03). لا يُقبل من المدخلات |
| `description` | `text` | |
| `duration_minutes` | `unsignedSmallInteger` | |
| `supports_remote` | `boolean` | `default(true)` |
| `supports_in_person` | `boolean` | `default(false)` |
| `is_active` | `boolean` | `default(false)` (SVC-FR-11) |
| `sort_order` | `unsignedInteger` | |
| `timestamps()` | | |

**الفهارس:** `unique(name_key)`، و`index(is_active, sort_order)` لمصدر الخدمات المفعّلة. لا قيد `unique` على `sort_order`، لأن إعادة الترقيم داخل معاملة تمر بقيم مكررة مؤقتًا. سلامة الترتيب تُضمن بسجل القفل وإعادة الترقيم (القسم 4).

**قيود المدة وطرق التقديم على مستوى قاعدة البيانات:** لا تُضاف قيود `CHECK`. Schema Builder في Laravel لا يدعمها، وإضافتها بـ SQL خاص بكل محرك غير مختبرة على محرك الإنتاج غير المُتحقق منه. يبقى في قاعدة البيانات `unsignedSmallInteger` للمدة وقيم افتراضية آمنة للطرق، والإنفاذ الكامل في التحقق وطبقة الأعمال.

### 1.2 `service_providers`

| العمود | النوع | قيود |
|---|---|---|
| `id` | `id()` | |
| `user_id` | `foreignId()->unique()->constrained()->restrictOnDelete()` | واحد لواحد، ويمنع حذف الحساب (DEC-003، SVC-BR-37) |
| `specialization` | `string(150)` | |
| `timestamps()` | | |

لا حالة تشغيلية (SVC-BR-35).

### 1.3 `service_eligibilities` (روابط الأهلية)

| العمود | النوع | قيود |
|---|---|---|
| `id` | `id()` | |
| `service_id` | `foreignId()->constrained()->restrictOnDelete()` | |
| `service_provider_id` | `foreignId()->constrained()->restrictOnDelete()` | |
| `created_at` | `timestamp` | |

**الفهارس:** `unique(service_id, service_provider_id)` (SVC-BR-56)، و`index(service_provider_id)`.

الإزالة تحذف الصف، والتاريخ في سجل التدقيق (TD-02). إعادة الربط تنشئ صفًّا جديدًا (SVC-BR-44).

### 1.4 `audit_logs` (سجل التدقيق التشغيلي، DEC-006)

| العمود | النوع | قيود |
|---|---|---|
| `id` | `id()` | |
| `actor_id` | `foreignId()->constrained('users')->restrictOnDelete()` | المنفّذ. يمنع حذف حساب له سجل |
| `action` | `string(40)` | `App\AuditAction` |
| `subject_type` | `string(40)` | `App\AuditSubject`. **ليس Eloquent morph**، فلا يمس `morphMap` العام |
| `subject_id` | `unsignedBigInteger` | دون مفتاح أجنبي، ليبقى السجل بعد حذف رابط أهلية |
| `changes` | `json` nullable | `{"field": {"old": …, "new": …}}` للحقول المسموح بها فقط |
| `reason` | `text` nullable | للإيقاف وإزالة الرابط فقط |
| `created_at` | `timestamp` | `index` |

**الفهارس:** `index(subject_type, subject_id)`، و`index(created_at)`. **لا IP ولا User-Agent** (SVC-BR-62).

**حدود الحماية:** منع التعديل والحذف في النموذج يعمل عبر أحداث Eloquent فقط. لا يمنع `DB::table()` ولا SQL المباشر ولا الاستعادة من نسخة احتياطية (DEC-006).

### 1.4.1 `catalog_locks` (سجل قفل تقني، REV-TD-01)

| العمود | النوع | قيود |
|---|---|---|
| `name` | `string(40)` | مفتاح أساسي |

- يُنشئ الـ Migration نفسه صفًّا واحدًا ثابتًا `services`. **لا بيانات خدمات فيه.**
- **المبرر:** قفل صفوف `services` لا يسلسل الإنشاء حين يكون الجدول فارغًا، والاعتماد على Gap Locks مرتبط بمستوى عزل غير مُتحقق منه. قفل صف موجود دائمًا بمفتاح أساسي يعمل في `READ COMMITTED` و`REPEATABLE READ` على InnoDB.
- **القيود:**
  - يسلسل كل عمليات الإنشاء والترتيب على مستوى النظام كله، وهذا مقبول لعدد الخدمات وتكرار التعديل.
  - إذا غاب الصف، تفشل العملية ولا تستمر دون قفل.
  - لا يُعدَّل الصف ولا يُحذف من أي مسار في التطبيق.

### 1.5 العلاقات

```
users 1 ── 0..1 service_providers 1 ── * service_eligibilities * ── 1 services
users 1 ── * audit_logs (actor)
```

### 1.6 خوارزمية `name_key` (REV-TD-03)

دالة واحدة `Service::nameKey(string $name): string`، تستخدمها كل المسارات: التحقق، وطبقة الأعمال، والبيانات التجريبية، والاختبارات، وحفظ النموذج.

1. إزالة المسافات الطرفية بتعبير Unicode: `\s` و`\p{Z}`، ومعها U+200B وU+FEFF.
2. طي كل تتابع داخلي من هذه المسافات إلى مسافة واحدة U+0020.
3. `mb_strtolower($name, 'UTF-8')`.
4. `hash('sha256', …)`، والنتيجة 64 حرفًا ست عشريًا.

**ما لا يفعله:** لا يزيل التشكيل، ولا يوحّد صور الألف أو الهاء أو الياء، ولا يطبّق Unicode NFC. لا يجعل الأسماء المختلفة متطابقة إلا باختلاف حالة الأحرف أو المسافات، وفق SVC-DEC-02. التمثيلات المتكافئة قانونيًا في Unicode تبقى مختلفة، لأن NFC يحتاج امتداد `intl` الذي لم يُتحقق من وجوده في الإنتاج.

**لماذا البصمة:**
- **الطول ثابت:** 64 حرفًا ASCII أيًّا كان تمدد Unicode بعد `mb_strtolower`، دون أثر لحدود طول الفهرس في المحرك.
- **لا مساواة غير مقصودة من Collation:** المقارنة بين سلاسل ست عشرية صغيرة الأحرف، فلا يساوي Collation بين أسماء مختلفة.
- **لا إدخال مباشر:** `name_key` خارج `#[Fillable]`. يُحسب حصرًا من `name` في Mutator النموذج، فيتغير معه دائمًا.

**الاحتمال النظري للتصادم في SHA-256 مهمل**، ولا يُعالَج.

---

## 2. Models وEnums والإعداد

| العنصر | المحتوى |
|---|---|
| `App\Models\Service` | `#[Fillable]` يقتصر على `name` و`description` و`duration_minutes` و`supports_remote` و`supports_in_person`. `is_active` و`sort_order` و`name_key` تُدار من طبقة الأعمال وحدها. Mutator للاسم يحفظ الاسم بعد إزالة المسافات الطرفية، ويحسب `name_key` (القسم 1.6). Casts: المنطقيات و`duration_minutes`. العلاقة `providers(): BelongsToMany` عبر `service_eligibilities`. Scope `#[Scope] active()` ومعه الترتيب الحتمي `sort_order, created_at, id` (SVC-BR-21) |
| `App\Models\ServiceProvider` | `user(): BelongsTo`، و`services(): BelongsToMany`. Accessor `isAssignable()` للعرض فقط: حساب نشط ودور مسموح |
| `App\Models\ServiceEligibility` | نموذج للجدول الوسيط، يُستخدم معرّفه في التدقيق |
| `App\Models\AuditLog` | نمط `WhatsAppSettingsAudit` نفسه: `UPDATED_AT = null`، و`booted()` يرمي `LogicException` عند `updating` و`deleting` (SVC-BR-64). دالة `record()` ثابتة |
| `App\Models\User` | إضافة `serviceProvider(): HasOne` فقط |
| `App\UserRole` | إضافة `canProvideServices(): bool` تعيد `true` لـ `Guide` و`Fiqh` فقط (SVC-DEC-03). لا تغيير في الحالات |
| `App\AuditAction` | `service.created`، و`service.updated`، و`service.activated`، و`service.deactivated`، و`service.reordered`، و`provider.created`، و`provider.updated`، و`eligibility.granted`، و`eligibility.revoked` |
| `App\AuditSubject` | `service`، و`service_provider`، و`service_eligibility` |
| `config/services_catalog.php` | `'in_person_enabled' => (bool) env('ANIS_IN_PERSON_ENABLED', false)`. لا يُعدَّل من اللوحة (DEC-007) |
| Gate | `Gate::define('manage-services', fn (User $user): bool => $user->role === UserRole::Admin && $user->isActive())` في `AppServiceProvider`. البوابتان القائمتان دون تغيير |
| سجل القفل | لا نموذج. القفل يُكتسب بـ `DB::table('catalog_locks')->where('name', 'services')->lockForUpdate()->first()` في B2 |

---

## 3. طبقة منطق الأعمال (`app/Services/Catalog`، الدفعتان B2 وB3)

| الصنف | المسؤولية |
|---|---|
| `ServiceManager` | `create`، و`update`، و`activate`، و`deactivate(reason)`، و`move(direction)` |
| `ProviderManager` | `createProfile(user, specialization)`، و`updateSpecialization`، و`grant(service, provider)`، و`revoke(service, provider, reason)` |
| `ActiveServices` | **المصدر الموحد المستقل عن القناة** (SVC-DEC-01): `all(): Collection<array{id:int, name:string, description:string}>` من `Service::active()`. للقراءة فقط، دون نص عرض ودون بيانات مقدمي الخدمة، ولا يُربط بأي مسار الآن |
| `CatalogOperationRefused` | استثناء برسالة عربية جاهزة للعرض. المتحكم يحوّله إلى `back()->withErrors()` |

**قواعد مشتركة لكل عملية كتابة:**
1. تُنفَّذ داخل `DB::transaction`.
2. **تعيد قراءة حساب المنفّذ** بـ `lockForUpdate()` داخل المعاملة، ولا تعتمد على نسخة `User` المحمّلة في الطلب. تتحقق من أنه نشط ودوره `Admin`، وإلا رفضت دون تنفيذ ودون تسجيل (REV-TD-02).
3. تقرأ السجلات المعنية بـ `lockForUpdate()` بترتيب الاكتساب الثابت (القسم 4.1)، وتعيد التحقق من كل الشروط (SVC-BR-52 و59). عند إنشاء الملف أو الرابط تُعاد قراءة حساب مقدم الخدمة تحت القفل، ويُفحص نشاطه ودوره.
4. تحسب `changes` من القيم المقفلة الفعلية، لا من النموذج المرسل (SVC-BR-58).
5. تكتب السجل عبر `AuditLog::record()` داخل المعاملة نفسها، وفشله يُرجع العملية (SVC-BR-63).
6. التكرار على الحالة نفسها، أو التعديل الذي لا يغيّر شيئًا، يُرفض أو يُتجاهل دون سجل (SVC-BR-16 و66).
7. فحص الحضوري يتكرر في الطبقة بعد Form Request، دفاعًا في العمق (SVC-BR-04).

---

## 4. العمليات المتزامنة (REV-SVC-03)

| القاعدة | الآلية |
|---|---|
| لا اسم مكرر (BR-54) | `unique(name_key)` في قاعدة البيانات. التحقق في Form Request يعطي الرسالة الودية، والتقاط `UniqueConstraintViolationException` في الطبقة يحوّل الخسارة في السباق إلى ERR-02 بدل خطأ 500 |
| ملف واحد للحساب (BR-55) | `unique(user_id)`، مع الالتقاط نفسه |
| لا رابط مكرر (BR-56) | `unique(service_id, service_provider_id)`، مع الالتقاط نفسه |
| سلامة الترتيب (BR-57) | الإنشاء والنقل **يكتسبان أولًا قفل الصف `services` في `catalog_locks`**، ثم يقرآن الخدمات مرتبة ويعيدان ترقيم المواضع من 1 إلى n. يعمل والجدول فارغ، ودون Gap Locks (REV-TD-01) |
| القيم السابقة الصحيحة (BR-58 و69) | قفل الصف ثم القراءة داخل المعاملة. التعديل المتزامن الثاني ينتظر، ويرى قيم الأول السابقة |
| إعادة التحقق عند التنفيذ (BR-59) | كل عملية تقفل صف المنفّذ، و`grant` و`createProfile` تقفلان أيضًا صف حساب مقدم الخدمة، ثم تعيد فحص الحالة والدور. إيقاف الحساب عبر `TeamMemberStatusController` تحديث للصف نفسه، فيتسلسل معه في InnoDB. الوسيط والبوابة وForm Request تبقى خط الدفاع الأول (REV-TD-02) |

### 4.1 ترتيب اكتساب الأقفال

ترتيب ثابت في كل العمليات، لتقليل احتمال الـ Deadlocks:
1. صف `catalog_locks.services`، في الإنشاء والترتيب فقط.
2. صفوف `users` بترتيب تصاعدي للمعرّف: المنفّذ، وحساب مقدم الخدمة عند الحاجة.
3. صفوف `services` بترتيب تصاعدي للمعرّف.
4. صفوف `service_providers`.
5. صفوف `service_eligibilities`.

`TeamMemberStatusController` يحدّث صف `users` واحدًا، فلا ينشأ دوران مع هذا الترتيب.

### 4.2 الضمانات حسب المحرك

| المحرك | ما يُضمن | ما لا يُستنتج |
|---|---|---|
| SQLite (الاختبارات) | `lockForUpdate` لا أثر له، والكتابة تتسلسل على مستوى قاعدة البيانات كلها. القيود الفريدة والمفاتيح الأجنبية تعمل عند تفعيل `foreign_keys` | **نجاح SQLite لا يثبت سلامة التزامن على InnoDB** |
| MariaDB أو MySQL بـ InnoDB | أقفال صفوف `FOR UPDATE` على صفوف موجودة بمفتاح أساسي، والقيود الفريدة، وتسلسل التحديث على الصف نفسه | لا اعتماد على Gap Locks ولا على مستوى عزل بعينه. **السلوك على محرك الإنتاج غير مُتحقق منه حتى اختباره** |

**اختبارات التزامن الحقيقية** على MariaDB معزولة في B6، بنمط `WhatsAppActivationConcurrencyTest`: اتصال ثانٍ ومعاملات ملتزمة، وتُتخطى على SQLite.

---

## 5. التحقق على الخادم (Form Requests في `App\Http\Requests\Staff\Catalog`)

كلها `authorize(): $this->user()->can('manage-services')`، ورسائلها عربية بنمط `StoreTeamMemberRequest`. `TrimStrings` مفعّل افتراضيًا.

| الطلب | القواعد |
|---|---|
| `StoreServiceRequest` و`UpdateServiceRequest` | `name`: `required|string|min:3|max:150`، وتفرد `name_key` مع `ignore` عند التعديل، و`name_key` يُحسب في `prepareForValidation`. `description`: `required|string|min:10|max:1000`. `duration_minutes`: `required|integer|between:15,240|multiple_of:5`. `supports_remote`: `boolean`. `supports_in_person`: `boolean`، ويصبح `declined` إذا كان الإعداد معطّلًا. `after()`: طريقة واحدة على الأقل |
| `DeactivateServiceRequest` و`RevokeEligibilityRequest` | `reason`: `required|string|min:10|max:500` |
| `MoveServiceRequest` | `direction`: `required|in:up,down` |
| `StoreServiceProviderRequest` | `user_id`: `required|integer|exists:users,id`. `specialization`: `required|string|min:3|max:150`. الحالة والدور وعدم وجود ملف تُفحص في الطبقة تحت القفل |
| `UpdateServiceProviderRequest` | `specialization` |
| `GrantEligibilityRequest` | `service_id` و`service_provider_id`: `required|integer|exists` |

**النص العادي:** يُخزن كما أُدخل، ويُعرض دائمًا عبر `{{ }}`. لا HTML ولا Markdown. **البيانات الحساسة** (SVC-BR-08 و09): تنبيه ثابت بجانب الحقول الأربعة، ولا فحص آلي.

---

## 6. Controllers وRoutes

كلها في `App\Http\Controllers\Staff\Catalog`، رفيعة، تستدعي الطبقة وتعيد التوجيه برسالة `status` أو `withErrors`، بنمط `TeamController`.

```php
Route::prefix('staff')->middleware(['auth', 'role:staff', 'can:manage-services'])->group(function () {
    Route::get('/services', [ServiceController::class, 'index'])->name('staff.services.index');
    Route::get('/services/create', [ServiceController::class, 'create'])->name('staff.services.create');
    Route::post('/services', [ServiceController::class, 'store'])->name('staff.services.store');
    Route::get('/services/{service}', [ServiceController::class, 'show'])->name('staff.services.show');
    Route::get('/services/{service}/edit', [ServiceController::class, 'edit'])->name('staff.services.edit');
    Route::put('/services/{service}', [ServiceController::class, 'update'])->name('staff.services.update');
    Route::post('/services/{service}/activate', [ServiceStatusController::class, 'activate'])->name('staff.services.activate');
    Route::post('/services/{service}/deactivate', [ServiceStatusController::class, 'deactivate'])->name('staff.services.deactivate');
    Route::post('/services/{service}/move', ServiceOrderController::class)->name('staff.services.move');

    Route::get('/providers', [ServiceProviderController::class, 'index'])->name('staff.providers.index');
    Route::get('/providers/create', [ServiceProviderController::class, 'create'])->name('staff.providers.create');
    Route::post('/providers', [ServiceProviderController::class, 'store'])->name('staff.providers.store');
    Route::get('/providers/{provider}', [ServiceProviderController::class, 'show'])->name('staff.providers.show');
    Route::put('/providers/{provider}', [ServiceProviderController::class, 'update'])->name('staff.providers.update');

    Route::post('/eligibilities', [ServiceEligibilityController::class, 'store'])->name('staff.eligibilities.store');
    Route::delete('/services/{service}/providers/{provider}', [ServiceEligibilityController::class, 'destroy'])->name('staff.eligibilities.destroy');
});
```

لا مسار حذف للخدمة أو الملف (SVC-ASM-01). إعادة التوجيه بعد الربط إلى الصفحة المصدر (`back()`)، فيعمل الربط من صفحة الخدمة وصفحة الملف (SVC-FR-60).

---

## 7. واجهات الإدارة

| الشاشة | المحتوى |
|---|---|
| `staff/services/index` | `filter-links` للحالة، وقائمة `list` و`item` بأعمدة SVC-FR-02، وزرا أعلى وأسفل، وحالة فارغة `empty` |
| `staff/services/create` و`edit` | جزء `_form` مشترك: حقول `label` و`input` و`err` كما في الفريق، وخيار الحضوري معطّل مع «بانتظار اعتماد الجمعية»، وتنبيه البيانات الحساسة، وتنبيه سريان المدة على الحجوزات اللاحقة عند التعديل |
| `staff/services/show` | البيانات، ومقدمو الخدمة المرتبطون، ونموذج ربط بقائمة الملفات المؤهلة فقط، ونموذج تفعيل أو إيقاف. نماذج الإيقاف والإزالة فيها `textarea` للسبب و`data-confirm` |
| `staff/providers/index` و`create` و`show` | قائمة الملفات بحالة الحساب و«غير مؤهل للإسناد» عند الإيقاف. الإنشاء يختار من حسابات `Guide` و`Fiqh` النشطة التي لا ملف لها |

- المكوّن `x-staff-layout` وفئات `dashboard.css` القائمة: `card` و`btn` و`pill` و`filter-links` و`list` و`item` و`empty` و`pager`. Tailwind وRTL، دون لوحات جاهزة.
- **تبويب «الخدمات والمحتوى»** في `staff-layout` يشير اليوم إلى نموذج `dashboard.js`. يُوجَّه إلى `staff.services.index` لمن يملك `manage-services` (TD-03).
- الأيقونات والعبارات المختصرة مؤجلة (SVC-ASM-04). مرجعية التصميم البصري معلّقة على DR-08، فتُعاد استخدام مكونات اللوحة القائمة دون أنماط جديدة.

---

## 8. البيانات التجريبية

- تُضاف إلى `DemoDataSeeder::run()` **بعد** `DemoSeedGuard::assertSafe()` نفسه، وداخل `DB::transaction` نفسها. **لا تعديل في `DemoSeedGuard`** (DEC-005).
- ثلاث خدمات تحمل «(تجريبي)»: اثنتان مفعّلتان وواحدة موقوفة، وكلها عن بُعد.
- ملفان للحسابين `guide@anis-demo.test` و`fiqh@anis-demo.test`، وروابط أهلية بينهما وبين الخدمات.
- يُكتب كل شيء بـ `updateOrCreate` على `name_key` و`user_id`، فإعادة التشغيل لا تكرر البيانات.
- لا سجلات تدقيق للبذر: ليس عملية إدارية.
- لا تتغير `DatabaseSeeder`. الاختبارات تستخدم Factories جديدة: `ServiceFactory` و`ServiceProviderFactory`.

---

## 9. استراتيجية الاختبارات

| المجموعة | ما تغطيه |
|---|---|
| المخطط والقيود | الفريد والمفاتيح الأجنبية وقيد منع الحذف (SVC-BR-37)، وعدم قابلية سجل التدقيق للتعديل أو الحذف |
| منطق الأعمال | كل قاعدة BR، و`changes` بالقيم الفعلية، والرجوع الكامل عند فشل التدقيق (حدث `creating` يرمي استثناءً)، وثبات الترتيب بعد تسلسلات عشوائية، وحالات السباق المحاكاة (صف منافس يُدرج بين التحقق والتنفيذ) |
| الصلاحيات | مصفوفة لكل مسار: زائر، ومستفيد، و`Guide` و`Fiqh` و`Medical` و`Legal`، ومدير نشط، ومدير موقوف. لا تنفيذ ولا سجل عند الرفض |
| التحقق | الحدود: 2/3/150/151 للاسم، و9/10/1000/1001 للوصف، و10/15/240/245/32 للمدة، و9/10/500/501 للسبب، والتفرد مع اختلاف الأحرف والمسافات، وطلب مباشر بالحضوري |
| الأمن | الإسناد الكتلي لـ `is_active` و`sort_order`، والهروب من HTML في العرض، وغياب IP وUser-Agent من السجل |
| المصدر الموحد | المفعّلة فقط، بالترتيب، والحقول الثلاثة فقط، والنتيجة الفارغة |
| البيانات التجريبية | توسيع `DemoDataSeederTest`: الخدمات بـ «(تجريبي)»، وقابلية إعادة التشغيل، وبقاء اختبارات ANIS-SEC-01 القائمة (44 اختبارًا) ناجحة دون تعديل |
| التزامن الحقيقي (REV-TD-04) | على MariaDB معزولة فقط، بنمط `WhatsAppActivationConcurrencyTest`، في B6. تُتخطى على SQLite. الحالات: (1) إنشاء خدمتين بالتزامن والجدول فارغ. (2) أسماء متطابقة بعد التطبيع. (3) الإنشاء وإعادة الترتيب بالتزامن. (4) ملفان للحساب نفسه. (5) رابطا أهلية متطابقان. (6) إيقاف حساب مقدم الخدمة أو تغيير دوره بالتزامن مع إنشاء الملف أو الرابط. (7) إيقاف حساب المدير أو تغيير دوره بالتزامن مع عملية إدارية. (8) دقة القيم السابقة والجديدة في التدقيق عند تعديلات متزامنة. (9) الرجوع الكامل عند فشل تسجيل التدقيق |
| محاكاة التزامن على SQLite | الحالات نفسها بصيغة متتابعة في B2 وB3: صف منافس أو تغيير حالة بين التحقق والتنفيذ. **لا تُعد إثباتًا للتزامن على InnoDB** |

**التشغيل:** الحزمة كاملة على SQLite في Linux وWindows (Laragon) بعد كل دفعة، كما في ANIS-SEC-01.

**قاعدة الإنتاج:** الأنواع والفهارس متوافقة مع SQLite وMySQL وMariaDB: لا فهارس وظيفية، ولا فهارس جزئية، ولا SQL خاص بمحرك. **محرك الإنتاج وإصداره غير مُتحقق منهما**، والتحقق شرط قبل النشر (T02-01)، لا قبل التطوير.

---

## 10. دفعات التنفيذ

| الدفعة | المحتوى | معيار الإغلاق |
|---|---|---|
| B1 | Migrations الخمس (ومنها `catalog_locks`)، وModels، وEnums، و`config/services_catalog.php`، و`UserRole::canProvideServices()`، والبوابة `manage-services`، وFactories | اختبارات المخطط والقيود والنماذج والتراجع، والحزمة كاملة ناجحة، وPint |
| B2 | `ServiceManager` و`AuditLog::record` و`ActiveServices` | اختبارات منطق الخدمات والتدقيق والترتيب والمصدر الموحد |
| B3 | `ProviderManager`: الملفات والروابط | اختبارات الأهلية والأدوار وإعادة التحقق والسباق المحاكى |
| B4 | Form Requests وControllers وRoutes | مصفوفة الصلاحيات واختبارات التحقق عبر HTTP |
| B5 | الواجهات Blade، وتوجيه التبويب (TD-03) | اختبارات العرض: الحقول والتنبيهات والحالة الفارغة والهروب |
| B6 | البيانات التجريبية، واختبارات MariaDB للتزامن، والتشغيل على Windows، وتحديث مصفوفة التتبع | الحزمة كاملة على Linux وWindows، وتقرير إغلاق |

كل دفعة تنتهي بتقرير وتوقف لمراجعتك. Commit والدفع والنشر من صلاحيتك.

---

## 11. القرارات التقنية المعتمدة

اعتمدها صاحب المشروع بتاريخ 2026-11-28.

| المعرّف | القرار | المعتمد |
|---|---|---|
| TD-01 | **تحقيق التفرد دون حساسية لحالة الأحرف:** عمود `name_key` مُطبَّع بفهرس فريد، أم الاعتماد على Collation المحرك | **`name_key` مُطبَّع بقيد تفرد في قاعدة البيانات**، بصيغة البصمة في القسم 1.6 |
| TD-02 | **إزالة رابط الأهلية:** حذف الصف مع حفظ التاريخ في التدقيق، أم إلغاء ناعم بعمود `revoked_at` | **حذف الصف**، مع حفظ تاريخه في سجل التدقيق ضمن المعاملة نفسها |
| TD-03 | **توجيه تبويب «الخدمات والمحتوى»** في `staff-layout` إلى الوحدة الجديدة، مع تسميته «الخدمات ومقدمو الخدمة»، وتصحيح اسم الخدمة في رأس اللوحة وفق REV-01 («لمرضى الرعاية التلطيفية» بدل «في الرعاية التلطيفية») | **التنفيذ في B5**، لا في B1 |

### 11.1 التصحيحات المعتمدة

| المعرّف | الموضع في الوثيقة |
|---|---|
| REV-TD-01 — تسلسل الإنشاء والترتيب | 1.4.1، و4، و4.1، و4.2 |
| REV-TD-02 — صلاحيات المنفّذ | 2 (Gate)، و3 (البندان 2 و3)، و4 |
| REV-TD-03 — تطبيع الاسم والتفرد | 1.1، و1.6، و2 |
| REV-TD-04 — اختبارات التزامن | 9 |

## 12. سجل التغييرات

| الإصدار | التاريخ | الحالة | التغيير |
|---|---|---|---|
| 0.1.0 | 2026-11-28 | Draft — Pending Owner Approval | المسودة الأولى (لم تُحفظ في المستودع) |
| 1.0.0 | 2026-11-28 | Approved (Internal — Owner, for Development) — Pending Association Approval | اعتماد TD-01 إلى 03، وتطبيق REV-TD-01 إلى 04: سجل القفل `catalog_locks`، وترتيب اكتساب الأقفال، وضمانات كل محرك، وإعادة قراءة المنفّذ تحت القفل، والبوابة تشترط الحساب النشط، وخوارزمية `name_key` بالبصمة، وعدم إضافة قيود `CHECK`، وحدود حماية سجل التدقيق، واختبارات التزامن التسع |
