# الفصل الثالث: التحليل والتصميم

## 3.1 مدخل

يقدّم هذا الفصل التحليل الكامل لنظام "سجل التحضيرة الإلكتروني" (Electronic Batch Record — EBR)، من استخلاص المتطلبات، مروراً بتحديد أدوار المستخدمين وصلاحياتهم، وانتهاءً بالتصميم المعماري والمنطقي لقاعدة البيانات. يهدف التحليل إلى أتمتة سجل التحضيرة الورقي مع الحفاظ على انضباط العمليات الدوائية (الخلط، التشكيل، التغليف، والفحص البصري).

## 3.2 المتطلبات الوظيفية

| الرمز | الوصف |
|---|---|
| FR-01 | تسجيل دخول/خروج المستخدمين، مع قفل الحساب المعطّل |
| FR-02 | إدارة المستخدمين والأدوار والصلاحيات (RBAC) |
| FR-03 | إدارة المنتجات والمواد الخام والمعدات |
| FR-04 | إنشاء سجل تحضيرة (Batch) بقالب خطوات تلقائي من 5 خطوات |
| FR-05 | تنفيذ الخطوات إلكترونياً مع تسجيل المنفّذ والتوقيت |
| FR-06 | إدخال نتائج مراقبة الجودة (QC) |
| FR-07 | مراجعة واعتماد الجودة (QA) بتوقيع إلكتروني |
| FR-08 | تسجيل الانحرافات وحلّها |
| FR-09 | توليد سجل تتبع تدقيقي (Audit Trail) لكل العمليات |
| FR-10 | تقارير عن الحالة والانحرافات والتوقيعات |

## 3.3 المتطلبات غير الوظيفية

- **الأمان:** منع الوصول المباشر عبر URL (403)، حماية CSRF، تخزين كلمات المرور بشكل مشفّر، توقيت الطلبات.
- **النزاهة:** قواعد انتقال الحالة (Guards) تُنفّذ خادمياً وليس فقط في الواجهة.
- **الأداء:** فهرسة المفاتيح الأجنبية وتصفح النتائج (Pagination).
- **التوفر:** سجل تدقيق غير قابل للتعديل أو الحذف عبر التطبيق.
- **الواجهة:** عربية RTL، متجاوبة مع الحاسوب واللوحي.

## 3.4 أدوار المستخدمين

| الدور | الصلاحيات الأساسية |
|---|---|
| Administrator | إدارة المستخدمين والأدوار والصلاحيات والبيانات الأساسية — بلا QC entry ولا QA approval |
| Operator | إنشاء Batch، تنفيذ خطوات العمل، إدارة المواد/المعدات، تسجيل الانحرافات |
| QC | إدخال نتائج الفحص ونقل Batch إلى مراجعة QA |
| QA | مراجعة، اعتماد، إغلاق، مراجعة الانحرافات، سجل التدقيق |

## 3.5 نموذج الصلاحيات (RBAC)

نموذج بسيط من دور واحد لكل مستخدم: `User → Role → Permission` عبر جدول وسيط `role_permission`.

| الصلاحية | الأدوار |
|---|---|
| users.manage | admin |
| products.manage / materials.manage / equipment.manage | admin |
| batches.create | admin, operator |
| batches.execute | admin, operator, qc, qa |
| batches.qc | admin, qc |
| batches.approve | admin, qa |
| batches.view | admin, operator, qc, qa |
| deviations.view / deviations.manage | admin, operator, qc, qa |
| products.view / materials.view / equipment.view | admin, operator, qc, qa |
| reports.view | admin, qa |
| audit.view | admin, qa |

## 3.6 دورة حياة سجل التحضيرة (Workflow)

```
Draft ─► In Progress ─► QC ─► QA Review ─► Approved ─► Closed
   │            │          │  │        │
   └────────────┴──────► On Hold ◄──────┴──► Rejected ─► Closed
```

| الانتقال | الشرط (Guard) | من يملكه |
|---|---|---|
| Draft → InProgress | اكتمال بيانات المنتج/الكمية/التواريخ | Operator/Admin |
| InProgress → QC | اكتمال جميع خطوات العمل | Operator |
| QC → QAReview | ≥1 نتيجة QC، جميعها Pass، بلا انحراف مفتوح | QC |
| QAReview → Approved | توقيع إلكتروني للاعتماد | QA |
| Approved → Closed | توقيع + اكتمال المراجعات | QA |
| أي → OnHold | سبب إلزامي | حسب الدور |
| OnHold → السابق | حل السبب | حسب الدور |
| QC/QAReview → Rejected | سبب + انحراف مسجّل | QC/QA |

## 3.7 مخطط حالات (State Machine) في الخدمة

```
draft → [in_progress, on_hold]
in_progress → [qc, on_hold]
qc → [qa_review, rejected, on_hold]
qa_review → [approved, rejected, on_hold]
approved → [closed, on_hold]
on_hold → [draft, in_progress, qc, qa_review, approved]
```

| مفتاح الحراسة | الدالة | رسالة الخطأ |
|---|---|---|
| batch_ready | batchReady() | بيانات المنتج/الكمية/تاريخ التصنيع مطلوبة قبل البدء |
| steps_completed | stepsCompleted() | كل خطوات العمل يجب أن تكتمل أولاً |
| qc_passed | qcPassed() | يجب وجود نتيجة QC واحدة على الأقل، جميعها ناجحة، وبدون انحراف مفتوح |
| qa_signature | qaSignature() | يلزم توقيع إلكتروني للاعتماد |

## 3.8 التصميم المعماري

```
Frontend (HTML5/CSS3/JS + Bootstrap 5.3 RTL, أصول محلية)
        ↓ HTTP + CSRF
Laravel 13 Backend
  Routes → Middleware (auth / permission / workflow) → Controllers (رقيقة)
  → Services [WorkflowService, AuditTrailService]
  → Models (Eloquent) → MySQL 8.4
```

طبقات التطبيق:

1. **طبقة التوجيه:** ملف `routes/web.php` يصرّف الطلبات، ويطبّق وسائط الحماية.
2. **الوسائط (Middleware):** `PermissionMiddleware` (تحقق الصلاحية) و`WorkflowGuard` (منع التعديل أثناء on_hold).
3. **الوحدات التحكم (Controllers):** 10 وحدات رقيقة تتعامل مع الطلبات والتحقق.
4. **الخدمات (Services):** `WorkflowService` لمنطق الحالة والحراسة، و`AuditTrailService` للتسجيل التدقيقي polymorphic.
5. **النماذج (Models):** 14 نموذج Eloquent تمثّل جداول البيانات.
6. **قاعدة البيانات:** MySQL 8.4 مع قيود تكاملية (20 مفتاح أجنبي).

## 3.9 نموذج البيانات العلائقي (ERD)

```
roles ─┬─< role_permission >─┬─ permissions
       │                     │
       └─< users.role_id      │
users ──< batches.created_by  │
users ──< workflow_steps.performed_by
users ──< qc_results.tested_by
users ──< deviations.reported_by / resolved_by
users ──< electronic_signatures.user_id
users ──< audit_trails.user_id

products ─< batches ─┬─< batch_materials >─ raw_materials
                     ├─< batch_equipment >─ equipment
                     ├─< workflow_steps
                     ├─< qc_results >─ workflow_steps
                     ├─< deviations
                     └─< electronic_signatures

audit_trails: morphs entity (entity_type/entity_id) → أي جدول
```

### الجداول (23 في `ebr_db`، منها 14 جدول عمل + 6 جداول Laravel عامة)

| الجدول | الوصف |
|---|---|
| users, roles, permissions, role_permission | المستخدمون والأدوار والصلاحيات |
| products | المنتجات |
| raw_materials, batch_materials | المواد الخام وربطها بالدفعة |
| equipment, batch_equipment | المعدات وربطها بالدفعة |
| batches | سجلات التحضيرة وحالتها |
| workflow_steps | خطوات العمل (5 خطوات افتراضية) |
| qc_results | نتائج مراقبة الجودة |
| deviations | الانحرافات |
| electronic_signatures | التوقيعات الإلكترونية |
| audit_trails | سجل التدقيق (polymorphic) |

### ملاحظات تصميمية

- `role_permission` علاقة many-to-many بمفتاح مركّب `(role_id, permission_id)`.
- `users.role_id` FK → roles (دور واحد لكل مستخدم، nullOnDelete).
- `batches.status` varchar يصف دورة الحياة الكاملة.
- `audit_trails` polymorphic — بلا route للتعديل/الحذف.
- `electronic_signatures` فريد لكل `(batch_id, user_id, signature_type)`.

---

# الفصل الرابع: التنفيذ

## 4.1 البيئة التقنية

| المكوّن | النسخة | الموقع |
|---|---|---|
| PHP | 8.5.9 (ZTS x64) | `C:\php` |
| Composer | 2.10.2 | `C:\composer` |
| MySQL | 8.4.11 (LTS) | `C:\mysql\mysql-8.4.11-winx64` |
| Laravel | 13.25.0 | `C:\Users\ABO GHIMAR\Documents\EBR-System` |
| Bootstrap | 5.3.8 (RTL) | أصول محلية في `public/vendor/` |
| بيئة التشغيل | `php artisan serve` على المنفذ 8000/8899 | — |

قرارات بنائية: بدون Node/Vite (أصول محلية)، بدون jQuery، واجهة عربية RTL، دور واحد لكل مستخدم.

## 4.2 هيكل المشروع

```
app/
  Http/
    Controllers/    10 وحدات (Auth, Dashboard, Batch, Product, Material,
                    Equipment, Deviation, Report, User, AuditTrail)
    Middleware/     PermissionMiddleware, WorkflowGuard
  Models/           14 نموذج (Batch, WorkflowStep, QcResult, Deviation, ...)
  Services/         WorkflowService, AuditTrailService
config/  database/  migrations + seeders  routes/web.php  resources/views (20 قالب)
tests/Feature/      4 ملفات اختبار (26 حالة)
```

## 4.3 تنفيذ المصادقة والصلاحيات

- تسجيل الدخول عبر `AuthController` مع تقييد 5 محاولات/دقيقة (`throttle:5,1`).
- فحص حالة `is_active`؛ الحساب المعطّل يُرفض دخوله.
- نموذج `User` يوفّر `hasRole()` و`hasPermission()`.
- `PermissionMiddleware` يتحقق من `permission:<name>` على كل route، ويعيد 403 عند المخالفة.
- `WorkflowGuard` يمنع تعديل Batch في حالة `on_hold`.

## 4.4 تنفيذ دورة حياة Batch

في `BatchController::store` يُنشأ Batch مع 5 خطوات تلقائياً من القالب:

```php
private const STEP_TEMPLATE = [
    'خلط المواد الخام',
    'تشكيل/تلبيس',
    'التغليف الأولي',
    'التغليف النهائي',
    'الفحص البصري',
];
```

`WorkflowService::transition(Batch $batch, string $to, ?string $reason)`:

1. يتحقق أن `$to` ضمن `TRANSITIONS[$from]`.
2. يطبّق الحراسة `GUARDS["$from.$to"]` عبر `guardMethod()`.
3. ينفّذ التحديث داخل معاملة (transaction) مع تسجيل `AuditTrail` و`Log::info`.

## 4.5 تنفيذ سجل التدقيق (Audit Trail)

- `AuditTrailService::record($entity, $action, $description, $old, $new)` — polymorphic عبر `entity_type/entity_id`.
- يُسجّل ضمن نفس المعاملة؛ لا توجد route لتعديله أو حذفه.
- السجلات تعرض في صفحة `audit` مع الفلاتر.

## 4.6 التوقيع الإلكتروني

- عند نقل `qa_review → approved` يطلب النموذج كلمة مرور المستخدم.
- `ElectronicSignature` يسجّل النوع `approval`، مع قيد تفرد `(batch_id, user_id, signature_type)`.
- الحراسة `qa_signature` تمنع الاعتماد/الإغلاق دون توقيع.

## 4.7 الانحرافات

- `DeviationController` ينشئ الانحراف ويسجّله في سجل التدقيق.
- `resolve()` يتطلب `notes` إلزامياً.
- انحراف مفتوح يمنع انتقال `qc → qa_review` (ضمن `qcPassed()`).

## 4.8 الواجهات (20 قالب Blade — RTL)

| الوحدة | القوالب |
|---|---|
| المصادقة | `auth/login` |
| لوحة التحكم | `dashboard` |
| المنتجات | `products/index, form` |
| المواد | `materials/index, form` |
| المعدات | `equipment/index, form` |
| الدفعات | `batches/index, form, show` (خطوات + QC + توقيع + انتقالات) |
| الانحرافات | `deviations/index, form` |
| المستخدمون والأدوار | `users/index, form, roles` |
| التقارير | `reports/index` |
| التدقيق | `audit/index` |
| الهيكل العام | `layouts/app` (شريط جانبي حسب الصلاحيات) |

---

# الفصل الخامس: الاختبار والنتائج

## 5.1 منهجية الاختبار

- **اختبارات Feature (PHPUnit/Pest):** 4 ملفات، 26 حالة، 72 تأكيداً (assertion) — تعمل على MySQL مخصص `ebr_db_test`.
- **تحقق يدوي E2E:** عبر HTTP حقيقي بجلسات منفصلة (operator → qc → qa).
- **فحوصات الجودة:** Pint (تنسيق الشيفرة)، `php -l` (فحص الصياغة).
- **أمر التشغيل:** `composer test` (يمسح كاش الإعداد تلقائياً قبل الاختبار).

## 5.2 نتائج اختبارات Feature (26/26 ناجحة)

| # | الوحدة | حالة الاختبار | النتيجة |
|---|---|---|---|
| 1 | Auth | تسجيل دخول ناجح + تسجيل خروج | ✅ PASS |
| 2 | Auth | رفض دخول بكلمة مرور خاطئة | ✅ PASS |
| 3 | Auth | إعادة توجيه الضيف بعيداً عن dashboard | ✅ PASS |
| 4 | RBAC | operator لا يستطيع إدارة المستخدمين | ✅ PASS |
| 5 | RBAC | admin يستطيع إدارة المستخدمين | ✅ PASS |
| 6 | RBAC | qa لا يعدّل المنتجات لكن يعرضها | ✅ PASS |
| 7 | Auth | حساب معطّل لا يسجّل الدخول | ✅ PASS |
| 8 | Batch | إنشاء Batch مع قالب خطوات تلقائي (5) | ✅ PASS |
| 9 | Workflow | منع القفز draft→qc مباشرة | ✅ PASS |
| 10 | Workflow | التدفق الكامل draft→...→closed | ✅ PASS |
| 11 | Workflow | منع إرسال qa مع انحراف مفتوح | ✅ PASS |
| 12 | RBAC | منع operator من مسار اعتماد QA | ✅ PASS |
| 13 | Workflow | on_hold يمنع التعديل حتى الاستئناف | ✅ PASS |
| 14 | Deviation | operator ينشئ انحرافاً | ✅ PASS |
| 15 | Deviation | operator يحل انحرافاً مفتوحاً | ✅ PASS |
| 16 | Deviation | الحل يتطلب notes | ✅ PASS |
| 17 | RBAC | الضيف لا يصل للانحرافات | ✅ PASS |
| 18 | RBAC | qa بلا صلاحية manage لا يحل الانحراف | ✅ PASS |
| 19 | Users | admin ينشئ مستخدماً | ✅ PASS |
| 20 | RBAC | admin يحدّث صلاحيات الدور | ✅ PASS |
| 21 | RBAC | operator لا يصل لإدارة المستخدمين (403) | ✅ PASS |
| 22 | Users | صفحة الأدوار تعرض كل الأدوار مع صلاحياتها | ✅ PASS |
| 23 | Users | admin يفعّل/يعطّل حساب مستخدم | ✅ PASS |
| 24 | RBAC | الضيف لا يصل للتقارير | ✅ PASS |
| 25 | RBAC | operator بلا صلاحية reports يُمنع (403) | ✅ PASS |
| 26 | Reports | admin يعرض التقارير ولوحة التحكم | ✅ PASS |

**النتيجة: 26/26 ناجحة — 72 تأكيداً.**

## 5.3 الاختبار اليدوي الشامل (E2E)

التدفق الكامل بجلسات حقيقية عبر HTTP:

```
operator:  إنشاء BATCH-2026-0011 → draft → in_progress
           إكمال 5 خطوات عمل → in_progress → qc
qc:        إضافة نتيجة فحص (pass) → qc → qa_review
qa:        توقيع إلكتروني (اعتماد) → qa_review → approved → closed
```

النتائج المؤكدة في قاعدة البيانات:

| المؤشر | القيمة |
|---|---|
| حالة الدفعة النهائية | closed |
| خطوات مكتملة | 5/5 |
| نتائج QC | 1 (ناجحة) |
| توقيعات إلكترونية | 1 |
| سجل التدقيق | create (1) + status_change (2) + complete (1) |

كما أُثبت أن محاولة القفز `draft → qc` مباشرة تُرفض (تبقى الحالة draft) — تأكيد فعلي لصلابة قواعد الحراسة الخادمية.

## 5.4 فحوصات الجودة

| الفحص | النتيجة |
|---|---|
| `composer test` | 26/26 passed |
| Pint (تنسيق الشيفرة) | applied — 8 ملفات |
| `php -l` (فحص الصياغة) | نظيف لكل app/routes/database/tests |
| فحص الاستجابة | كل الصفحات ترد 200 |
| كاش الإعدادات | view/route/config مبني |

## 5.5 النتائج والتحليل

1. **قابلية الأتمتة:** سجل التحضيرة الورقي (خطوات + توقيعات + انحرافات) اكتمل إلكترونياً بنفس الانضباط التنظيمي.
2. **الحوكمة:** نظام صلاحيات دقيق + سجل تدقيق غير قابل للتعديل يحقق متطلبات التتبّع.
3. **النزاهة:** القفزات غير القانونية مرفوضة خادمياً، والتحقق يدوياً أثبت ذلك على المستوى الحقيقي.
4. **قابلية التطوير:** النموذج الأكاديمي قابل للتوسع نحو التوافق التنظيمي (FDA/GMP/21 CFR Part 11) بصلاحيات قابلة للضبط.

## 5.6 الأعمال المستقبلية

- توقيع إلكتروني بمفتاح خاص + طابع زمني (تمهيد نحو 21 CFR Part 11).
- تقارير تصدير PDF/Excel مع المعادلات الاحصائية.
- نسخ احتياطية مجدولة وتكامل مع أنظمة ERP/LIMS.
- واجهات API لاحتمال التكامل مستقبلاً.
