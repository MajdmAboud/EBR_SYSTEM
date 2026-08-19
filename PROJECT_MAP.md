# PROJECT_MAP — EBR System (Electronic Batch Record)

> المرجع: أطروحة "أتمتة سجل التحضيرة الورقي وتحويله إلى سجل تحضيرة إلكتروني (EBR)".
> النموذج أكاديمي قابل للتطوير — ليس نظاماً جاهزاً للاعتماد التنظيمي (FDA/GMP/21 CFR Part 11).

---

## [TECH_STACK] — Locked @ 2026-08-11

| المكوّن | النسخة | ملاحظة |
|---|---|---|
| PHP | 8.5.9 | دعم نشط حتى 2027 |
| Laravel | ^13.0 (13.25.0) | 13 = الوحيدة المدعومة؛ 12 انتهى دعم الأخطاء 13-Aug-2026 |
| MySQL | 8.4.11 (LTS) | دعم حتى 2032 |
| Bootstrap | 5.3.8 | RTL أصلي، بدون jQuery |
| Composer | 2.x (الأحدث) | مدير الحزم |

**ممنوع (EOL/Deprecated):** PHP ≤8.3 · Laravel ≤12 · MySQL 5.7/8.0 · Bootstrap ≤4 · jQuery plugins.

**قرارات بنائية:**
- دور واحد لكل مستخدم: `users.role_id` (FK) — نموذج `User→Role→Permission`.
- بدون Node/Vite: أصول Bootstrap محلية في `public/vendor/`.
- لا استخدام لـ Laravel AI SDK (AI = Future Enhancement فقط).
- الواجهة: عربية RTL، Responsive (حاسوب + لوحي).
- النطاق: EBR فقط. لا ERP/LIMS/IoT/AI.

### البيئة المثبتة فعلياً (2026-08-11) — Windows

| المكوّن | النسخة | الموقع |
|---|---|---|
| PHP 8.5.9 (ZTS x64, VS17) | 8.5.9 | `C:\php` (في PATH) |
| Composer | 2.10.2 | `C:\composer` (في PATH) |
| MySQL Community | 8.4.11 | `C:\mysql\mysql-8.4.11-winx64` (في PATH) |
| MySQL mode | غير خدمة Windows | تُشغَّل يدوياً عبر `C:\mysql\start_mysql.bat` |

**بيانات الاتصال (محلية للتطوير فقط):**
- قاعدة البيانات: `ebr_db` (utf8mb4_unicode_ci)
- المستخدم: `root` / `root` — والمستخدم `ebr` / `ebr_pass` (صلاحيات كاملة على ebr_db)
- المنفذ: 3306
- خادم التطبيق: `php artisan serve` (لا Apache/nginx)

---

## [SYSTEM_FLOW]

### دورة حياة Batch
```
Draft ─► In Progress ─► QC ─► QA Review ─► Approved ─► Closed
   │            │          │  │        │
   └────────────┴──────► On Hold ◄──────┴──► Rejected ─► Closed
```

| الانتقال | الشرط (Guard) | من يملكه |
|---|---|---|
| Draft → InProgress | بيانات المنتج/الحجم/التواريخ مكتملة | Operator/Admin |
| InProgress → QC | كل workflow_steps مكتملة + كل المواد محقّقة (والصرف ضمن tolerance إن وُجد) + كل المعدات محقّقة ومعتمدة (نشطة + مؤهلة + معايرة سارية) | Operator |
| QC → QAReview | ≥1 نتيجة QC، كل الاختبارات Pass، لا انحراف حر مفتوح | QC |
| QAReview → Approved | مراجعة QA + توقيع إلكتروني | QA |
| Approved → Closed | توقيع + اكتمال المراجعات | QA |
| أي → OnHold | سبب إلزامي | حسب الدور |
| OnHold → سابق | حل السبب | حسب الدور |
| QC/QAReview → Rejected | سبب + انحراف مسجل | QC/QA |

### أدوار
`Administrator` (إدارة النظام فقط — لا QC entry ولا QA approval) · `Operator` (إنشاء Batch، تنفيذ خطوات، مواد/معدات، انحرافات) · `QC` (نتائج + مراجعة QC) · `QA` (مراجعة، اعتماد، إغلاق، مراجعة انحرافات، Audit).

### نطاق الحماية
كل route خلف Middleware: `auth` + `permission:<name>` + `WorkflowGuard`. منع الوصول المباشر عبر URL (403).

---

## [ARCHITECTURE]

```
Frontend (HTML5/CSS3/JS + Bootstrap 5.3 RTL, أصول محلية)
        ↓ HTTP + CSRF
Laravel 13 Backend
  Routes → Middleware (auth/role/permission/workflow) → Controllers (رقيقة)
  → Services [WorkflowService, AuditTrailService, SignatureService, DeviationService]
  → Models (Eloquent) → MySQL 8.4
```

**الوحدات:** Auth · RBAC (Users/Roles/Permissions) · Products · Batches (+materials/equipment/steps/QC/deviations) · QA Review/Signature · Audit Trail · Reports.

**الكيانات (ERD):** users, roles, permissions, role_permission, products, batches, raw_materials, batch_materials, equipment, batch_equipment, workflow_steps, qc_results, deviations, audit_trails (polymorphic entity_type/entity_id), electronic_signatures.

### ERD النهائي (منفّذ في ebr_db — 2026-08-12)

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

إضافات Professional (P0): batch_step_executions (تنفيذ خطوة) · line_clearances (تأكيد/تحقق QA) · ipc_controls (ضوابط أثناء التشغيل) · batch_reviews (مراجعة محسوبة) · batch_reconciliations (موازنة) · batches.snapshot (لقطة المنتج/الخطوات) · electronic_signatures.signable (ربط سياقي) · deviations.relatable (ربط خطوة/مادة/معدات).
```

**ملاحظات ERD:**
- `role_permission` علاقة many-to-many بـ primary key مركّب `(role_id, permission_id)`.
- `users.role_id` FK → roles (دور واحد لكل مستخدم، nullOnDelete).
- `batches.status`: draft → in_progress → qc → qa_review → approved → closed (+ on_hold / rejected).
- `audit_trails` polymorphic — لا route للتعديل/الحذف.
- `electronic_signatures` unique **سياقي** (P9.5): `(batch_id, user_id, signature_type, signable_type, signable_id)` — يحل محل الفهرس الضيق القديم `(batch_id, user_id, signature_type)`.
- **قيود Unique جديدة (P10):** `batch_materials(batch_id, raw_material_id)` · `batch_equipment(batch_id, equipment_id)` · `workflow_steps(batch_id, step_number)` · `line_clearances(batch_id)` — أما `batch_reviews`/`batch_reconciliations` فبقيت بلا قيد (أسطر متعددة مشروعة).

**Logging:** `Log::` facade مباشر. WARNING/ERROR → daily file. DEBUG/INFO → queue (database). Audit Trail في DB داخل نفس المعاملة، بلا route للتعديل/الحذف.

---

## [ORPHANS & PENDING]

- [x] **P1-P5 منفّذة (2026-08-12):** Bootstrap RTL · حالتا OnHold/Rejected · تقييد Admin عن QC/approve · قالب خطوات تلقائي عند إنشاء Batch · Audit polymorphic.
- [x] **البيئة مثبتة:** PHP 8.5.9 + Composer 2.10.2 + MySQL 8.4.11 + `ebr_db` — تم التحقق (2026-08-11).
- [x] **المرحلة 2 مكتملة:** رسم ERD النهائي + migrations + Models (2026-08-12) — الموقع الجديد `C:\Users\ABO GHIMAR\Documents\EBR-System` (Laravel 13.25.0).
  - 6 ملفات migrations جديدة × 11 جدول EBR + تحديث `users` (role_id, full_name, is_active).
  - 23 جدول في `ebr_db`، 20 Foreign Key، كلها تحققت.
  - 14 Model مع العلاقات (ERD أدناه). Pint: passed.
- [x] **المرحلة 3 مكتملة (2026-08-12):** Auth + RBAC + كل الوحدات التنفيذية.
  - Auth/Login + Dashboard، Permissions/Roles/Users (Seeder: 16 صلاحية، 4 أدوار، 4 مستخدمين، `password`).
  - CRUD: Products, Materials, Equipment, Batches (+قالب 5 خطوات تلقائي), Deviations.
  - WorkflowService (transitions+guards)، AuditTrailService polymorphic، Middleware permission/workflow، signatures.
  - كل Views RTL على Bootstrap 5.3.8 محلي، `storage:link`، كاش views/routes/config مبني.
  - Serve تم التحقق: `/login` = 200، 3 أخطاء أُصلحت أثناء الاختبار (guard names، missing imports، صلاحية batches.execute لـ qc/qa).
- [x] **اختبارات Feature مكتملة (2026-08-12):** `tests/Feature` — **26/26 ناجحة (72 assertion)** على MySQL مخصص `ebr_db_test` (لا pdo_sqlite على PHP 8.5).
  - `AuthRbacTest` (6): login/logout، فشل الدخول، توجيه الضيف، قيود RBAC، حساب معطّل.
  - `BatchWorkflowTest` (7): إنشاء بقالب خطوات، منع قفزات الحالة، التدفق الكامل draft→closed، منع QA مع انحراف مفتوح، منع operator من الاعتماد، منع التعديل أثناء on_hold.
  - `DeviationTest` (5): إنشاء/حل الانحراف، إلزامية notes، منع الضيف، صلاحيات QA.
  - `RbacManagementTest` (8): إنشاء مستخدم، تحديث صلاحيات الأدوار، منع operator من إدارة المستخدمين، toggle الحساب، وصول التقارير.
- [x] **تحقق E2E يدوي عبر HTTP (2026-08-12):** التدفق الكامل بجلسات حقيقية منفصلة (operator→qc→qa):
  - `BATCH-2026-0011` وصل إلى **closed**: 5 خطوات مكتملة، نتيجة QC ناجحة، توقيع إلكتروني، والانتقالات draft→in_progress→qc→qa_review→approved→closed كلها 200.
  - كل صفحات admin (dashboard/users/roles/audit/reports/products/materials/equipment/batches/deviations) ترد 200.
  - درس: أزرار إكمال الخطوات تظهر فقط في حالة `in_progress` (حماية مطابقة لـ WorkflowGuard) — تأكيد فعلي لصلابة المنطق.
- [x] **جودة الشيفرة (2026-08-12):** Pint applied (8 ملفات)، `php -l` نظيف لـ app/routes/database/tests، الاختبارات خضراء بعد التنسيق.
- [x] **جدول Test Cases (2026-08-12):** 26 حالة — النتائج من التشغيل الفعلي عبر `composer test` (26/26 passed، 72 assertion).

| # | وحدة | حالة الاختبار | النتيجة |
|---|------|---------------|---------|
| 1 | Auth | تسجيل دخول ناجح + تسجيل خروج | ✅ PASS |
| 2 | Auth | رفض دخول بكلمة مرور خاطئة | ✅ PASS |
| 3 | Auth | إعادة توجيه الضيف بعيداً عن dashboard | ✅ PASS |
| 4 | RBAC | operator لا يستطيع إدارة المستخدمين | ✅ PASS |
| 5 | RBAC | admin يستطيع إدارة المستخدمين | ✅ PASS |
| 6 | RBAC | qa لا يعدّل المنتجات لكن يعرضها | ✅ PASS |
| 7 | Auth | حساب معطّل (is_active=0) لا يسجّل الدخول | ✅ PASS |
| 8 | Batch | operator ينشئ Batch مع قالب خطوات تلقائي (5) | ✅ PASS |
| 9 | Workflow | منع القفز draft→qc مباشرة | ✅ PASS |
| 10 | Workflow | التدفق الكامل draft→in_progress→qc→qa_review→approved→closed | ✅ PASS |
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
| 21 | RBAC | operator لا يصل لإدارة المستخدمين (HTTP 403) | ✅ PASS |
| 22 | Users | صفحة الأدوار تعرض كل الأدوار مع صلاحياتها | ✅ PASS |
| 23 | Users | admin يفعّل/يعطّل حساب مستخدم | ✅ PASS |
| 24 | RBAC | الضيف لا يصل للتقارير | ✅ PASS |
| 25 | RBAC | operator بلا صلاحية reports يُمنع (403) | ✅ PASS |
| 26 | Reports | admin يعرض التقارير ولوحة التحكم | ✅ PASS |
- [x] **واجهة التقرير النهائي (2026-08-12):** الفصول 3/4/5 مستخرجة من هذا الملف:
  - المصدر: `docs\final_report_ch3_4_5.md` · Word: `docs\final_report_ch3_4_5_rtl.docx` (يفتح في Word، 500 فقرة، RTL).
  - الفصل 3: التحليل والتصميم (متطلبات، RBAC، دورة حياة Batch، ERD، 23 جدولاً).
  - الفصل 4: التنفيذ (بيئة تقنية، هيكل، Auth/RBAC، WorkflowService، Audit، توقيعات، انحرافات، 20 قالب Blade).
  - الفصل 5: الاختبار والنتائج (26/26 حالة، E2E يدوي، فحوصات الجودة، الأعمال المستقبلية).
  - أداة التحويل: pandoc 3.10.1 (المسار `%LOCALAPPDATA%\Pandoc\pandoc.exe`).
- [x] **إعادة تصميم الواجهة (2026-08-12):** شريط جانبي أيمن ثابت + محتوى موسّط بعرض أقصى 1200px.
  - `layouts/app.blade.php`: الشريط يمين (أول عنصر في d-flex مع dir=rtl)، أقسام مجمعة (رئيسية/بيانات/تشغيل/متابعة/إدارة)، أيقونات SVG مضمّنة (بلا اعتماديات)، topbar بمعلومات المستخدم، ألوان احترافية (تدرج كحلي للشريط + بطاقات إحصائية متدرجة).
  - `dashboard.blade.php`: بطاقات إحصائية ملونة (stat-card) + زر "سجل جديد" في رأس الصفحة.
  - تم التحقق: كل الصفحات ترد 200، الشريط يمين، `composer test` 26/26 (No Regression).
- [x] **تقرير تدقيق (2026-08-12):** 4 مشاكل حرجة (H1-H4) + 7 متوسطة (M1-M7) + 4 منخفضة (L1-L4). المستخدم اختار النطاق **الحرجة فقط H1-H4**.
- [x] **إصلاح H1 (2026-08-12):** `UserController::update` — عدم كسر كلمة المرور عند التحديث بدون باسورد جديد. اختبار: `test_admin_updating_user_without_new_password_keeps_login_working`.
- [x] **إصلاح H2 (2026-08-12):** طريق مسدود الانحرافات — إضافة `DeviationController::close` + مسار `deviations.close` (مع فحص `resolved` فقط) + حالة `closed` في `qcPassed()`. اختبارات: إغلاق محلول، منع إغلاق مفتوح مباشرة، QC→QA بعد الإغلاق.
- [x] **إصلاح H3 (2026-08-12):** فحوصات حالة الدفعة خادمياً في `BatchController` — `completeStep` (in_progress فقط)، `storeQc` (qc فقط)، `sign` (execution→in_progress / qc→qc / approval+rejection→qa_review). اختبارات: منع إكمال خطوة بعد الإغلاق، منع QC في draft، منع التوقيع في draft.
- [x] **إصلاح H4 (2026-08-12):** نقل تسجيل audit بعد نجاح الحذف (لا سجل delete عند فشل الحذف) في `ProductController`/`MaterialController`/`EquipmentController`. اختبار: `test_delete_audit_not_recorded_when_product_in_use`.
- [x] **اختبارات الإصلاحات (2026-08-12):** **34/34 ناجحة (91 assertion)** عبر `composer test` بعد Pint و `php -l` نظيف — لا تراجع (26 أصلية + 8 حالات حماية جديدة).
- [ ] **ملاحظة تشغيل:** `composer test` يمسح الكاش تلقائياً قبل `php artisan test` (لا تستخدم `php artisan test` مباشرة بعد `config:cache`).
- [x] **P0 — الأساس المجالي (2026-08-12):** Migration `2026_08_12_000007_ebr_enhancements.php` (5 جداول: `batch_step_executions`, `line_clearances`, `ipc_controls`, `batch_reviews`, `batch_reconciliations` + أعمدة) · 5 Models جديدة · 9 Models مرقّاة · `BatchSnapshotService` (snapshot عند الإنشاء) · Seeder (+4 صلاحيات: `materials.verify`, `equipment.verify`, `ipc.manage`, `batches.review` + qc_requirements للمنتج) · `composer test` 43/43 (لا تراجع).
- [x] **P1 — تحقق المواد والصرف/الوزن (2026-08-12):** `MaterialVerificationService` (إضافة → تحقق بالـ lot/النشاط/الصلاحية → صرف بحساب `difference`/`difference_pct` وحدود tolerance) · `BatchMaterialController` (store/verify/dispense) · مسارات `batches.materials.*` (`permission:materials.verify` + `workflow:mutate`) · Guard `manufacturing_completed` (كل الخطوات + كل المواد محقّقة + الصرف ضمن tolerance إن وُجد) يحجب InProgress→QC · قسم "المواد: التحقق والصرف" في لوحة Batch.
  - **اختبارات `MaterialVerificationTest` (14):** إضافة مادة، منع الإضافة في draft، تحقق ناجح، رفض lot خاطئ، رفض مادة غير نشطة، رفض منتهية الصلاحية، منع الصرف قبل التحقق، رفض كمية ≤0، صرف ضمن tolerance، منع الانتقال عند صرف خارج tolerance، حجب الانتقال حتى التحقق، منع الصرف بعد الإغلاق، منع QC من التحقق (403)، منع الضيف.
  - **نتيجة:** `composer test` **57/57 (168 assertion)** · `php -l` نظيف · Pint نظيف. إصلاح 3 اختبارات علاقات في `EbrEnhancementSchemaTest` بإنشاء خطوة يدوياً (Batch المنشأ مباشرةً بلا قالب خطوات).
- [x] **P2 — التحقق من المعدات واعتمادها للاستخدام (2026-08-12):** تسلسل تحقق حقيقي خادمي في `EquipmentVerificationService` (الربط المطلوب → وجود المعدة → نشطة → مؤهلة → صلاحية المعايرة → Approved for Batch Use) مع رفض مسجَّل في `batch_equipment.verification_notes` + Audit (`equipment_add`/`equipment_verify`/`equipment_reject`) · `BatchEquipmentController` (store/verify) · مسارات `batches.equipment.*` (`permission:equipment.verify` + `workflow:mutate`) · قسم "المعدات: التحقق والاعتماد" في لوحة Batch.
  - **Migration:** `2026_08_12_000008_add_verification_notes_to_batch_equipment.php` (عمود `verification_notes` فقط — الحد الأدنى؛ `equipment` كان يملك `calibration_date/calibration_due_date/qualification_status`).
  - **Guard:** `manufacturing_completed` (نفسه، بلا State جديد) صار = الخطوات كاملة + المواد محقّقة + **`equipmentVerified`** الذي يعيد فحص الحالة خادمياً (verified + active + qualified + `isCalibrationValid`) — **لا يمكن تجاوزه بتزوير الـ flag** عبر Request يدوي.
  - **تغيير دلالي:** `Equipment::isCalibrationValid()` — غياب بيانات المعايرة = لا يمنع (الفحص مُتخطّى فقط إذا وُجدت `calibration_due_date`).
  - **اختبارات `EquipmentVerificationTest` (12):** إضافة معدّة، happy path كامل، معدّة غير موجودة (exists)، غير نشطة، غير مؤهلة، معايرة منتهية، حجب InProgress→QC بدون تحقق، **حجب الانتقال حتى مع تزوير `verified` لمعَدة غير صالحة (bypass عبر HTTP)**, السماح بعد استيفاء كل الشروط، Audit للتحقق، RBAC (QC → 403)، ضيف → login، رفض التحقق خارج in_progress.
  - **نتيجة:** `composer test` **69/69 (200 assertion)** · `php -l` نظيف · Pint نظيف — **لا تراجع** (57+12).
- [x] **P3 — Line Clearance (2026-08-12):** `LineClearanceService` (تأكيد Operator → اعتماد QA) · `LineClearanceController` (confirm/verify) · مسارات `batches.line-clearance.confirm|verify` (`line_clearance.confirm` + `line_clearance.verify`) · `LineClearance::defaultChecklist()` (5 عناصر أكاديمية بقيم checked حقيقية) + `isCompleteChecklist()` · إنشاء تلقائي لسجل pending عند `BatchController::store` · صلاحيتان جديدتان في Seeder · بطاقة في `show.blade.php`.
  - **Guard:** `manufacturing_completed` صار يشمل **`lineClearanceApproved`** الذي لا يثق بالـ status وحده — يعيد فحص checklist فعلياً + `confirmed_by/at` + `verified_by/at` (لا يمكن تجاوزه بتزوير الحالة).
  - **اختبارات `LineClearanceTest` (13):** إنشاء تلقائي للـ LC، الربط بالتشغيلة الصحيحة، تأكيد Operator بكامل القائمة، رفض قائمة ناقصة/مفاتيح مجهولة، اعتماد QA، اشتراط التأكيد أولاً، حجب InProgress→QC بدون اعتماد، **حجب الانتقال مع حالة LC مزوّرة**, منع operator من الاعتماد وQA من التأكيد (403)، ضيف → login، التدفق الكامل (مواد + معدات + LC + خطوات → QC).
- [x] **P4 — Batch Step Execution (2026-08-12):** `StepExecutionService` — **Process Parameter Validation / Acceptance Range Check**:
  - **مسار جديد:** استبدال `batches.steps.complete` (كان يكتفي بتغيير status) بـ `batches.steps.execute` → `BatchController::executeStep` → `StepExecutionService::execute` (ينشئ سجل `batch_step_executions` فعلياً). `permission:batches.execute` + `workflow:mutate`.
  - **`validation_status` يُحسب خادمياً فقط** في `computeValidation()` من `actual_value` مقابل `acceptance_min/max` للخطوة — لا يُقبل من الـ Request (اختبار تزوير: إرسال `validation_status=within` بقيمة خارج الحدود → يبقى `oos`). بدون نطاق قبول → `within` تلقائياً.
  - **OOS:** يُسجَّل كتنفيذ `oos` (مع Audit `step_oos` + Log warning) **دون إنشاء Deviation تلقائياً**، وتُترك الخطوة pending (Block)، ويُرمى خطأ واضح للمشغّل؛ الـ Guard لا يسمح بالانتقال إلى QC مع أي خطوة OOS/غير مكتملة.
  - **التسلسل إلزامي:** `assertSequence()` — كل خطوة تتطلب تنفيذ `within` للخطوات السابقة بالترتيب (منع skip).
  - **ربط المعدة خادمياً:** إن أُرسل `equipment_id` يجب أن يكون مرتبطاً بالتشغيلة + `verified` + إعادة فحص كاملة (active + qualified + معايرة سارية) — **تزوير flag المعدة لا يتجاوز الفحص**.
  - **Guard معزَّز:** `stepsCompleted` صار يتطلب لكل خطوة status=completed **و** وجود تنفيذ `within` حقيقي (لا يكفي تغيير status مباشرة).
  - **مستندات:** لا Migration جديدة (`batch_step_executions` موجودة منذ P0) · لا State جديد · `show.blade.php` = نموذج تنفيذ (القيمة الفعلية/درجة حرارة/مدخل/مخرج/دقائق/معدة/ملاحظات) + شارة نتيجة (ضمن/خارج الحدود) لكل خطوة.
  - **اختبارات `StepExecutionTest` (17):** تنفيذ ضمن النطاق + إنشاء execution + Audit، ضمن تلقائي بلا نطاق، إلزام التسلسل، منع التنفيذ خارج in_progress، OOS أدنى/أعلى الحد، **منع تزوير validation_status**, إلزامية القيمة عند وجود نطاق، OOS بلا Deviation تلقائي، OOS يحجب الانتقال إلى QC، رفض معدّة غير مرتبطة/غير محققة/حالة معدّة معاد فحصها خادمياً (تزوير flag)، منع إعادة تنفيذ خطوة مكتملة، RBAC (مستخدم بلا صلاحية → 403)، ضيف → login، التدفق الكامل (مواد + معدات + LC + كل الخطوات ضمن الحدود → QC).
  - **إصلاحات مصاحبة:** 4 اختبارات قديمة مكسورة أُصلحت (الانتقال إلى QC كان يتطلب LC اعتباراً من P3 — أُضيف LC للمسارات القديمة؛ واختبار ضيف LC كان يسرّب حالة auth من `actingAs` فكان يفحص توجيه تحقق لا توجيه دخول — أُضيف `auth()->logout()`).
  - **نتيجة:** `composer test` **99/99 (293 assertion)** · `php -l` نظيف · Pint نظيف — **لا تراجع** (82+17، مع إصلاح 4 اختبارات قديمة).
- [x] **P5 — In-Process Controls (IPC) (2026-08-13):** تسجيل قياس/فحص أثناء العملية ومقارنته بمعايير القبول — **مستقل منطقياً عن BatchStepExecution** (Execution = تنفيذ خطوة · IPC = ضابط أثناء التشغيل بحدوده الخاصة).
  - **طريقة تحديد IPC المطلوبة (تمت الموافقة بالاستفسار):** العمود `workflow_steps.ipc_requirements` (JSON، موجود منذ P0 وكان فارغاً) صار **مصدر الحقيقة** — يُملأ عند إنشاء Batch من `WorkflowStep::defaultIpcRequirements($stepNumber)` (قالب افتراضي لكل خطوة، بنفس نمط `LineClearance::defaultChecklist`): الخطوة 1 (حرارة الخلط 20–30 / زمن الخلط 15–25 د)، الخطوة 2 (ضغط التشكيل 4–6 kN)، الخطوة 3 (رطوبة الغرفة 30–50%). لا جدول جديد، لا صفحة Master Data — لا قاعدة تصميم جديدة.
  - **`IpcControlService::record()` — الحساب خادمي فقط:** `result` (pass/fail) يُحسب في `computeResult()` من `actual_value` مقابل min/max — **لا يُقبل من الـ Request** (اختبار تزوير: إرسال `result=pass` بقيمة خارج الحدود → يبقى `fail`). عند الربط بخطوة: المعلمة **يجب** أن تكون من `ipc_requirements` للخطوة وحدود القبول تُؤخذ من المتطلب (لا من الـ Request)؛ بدون حدود → pass تلقائي. بدون خطوة → IPC على مستوى التشغيلة مع حدود اختيارية.
  - **ربط صارم:** `workflow_step_id` يجب أن تخص نفس التشغيلة (خطأ بخلاف ذلك) · تسجيل IPC فقط أثناء `in_progress` · **FAIL لا ينشئ Deviation تلقائياً** (Log warning فقط) ولا يوجد أي Update/Delete route (السجل التاريخي محمي) — لا يمكن مسحه أو تحويله يدوياً لتجاوز الحاجز.
  - **Workflow Guard (بلا State جديد):** `qcPassed` صار يشمل **`ipcPassed()`** — كل خطوة بمتطلبات: لكل معلمة مطلوبة يجب وجود IPC مسجلة لها **بـ actual_value + result=pass**، **وأي** IPC مسجلة بـ `fail` على التشغيلة تحجب QC→QA Review (حتى لو وُجد pass لاحق لنفس المعلمة).
  - **RBAC:** مسار `POST batches/{batch}/ipc` → `IpcControlController::store` بـ `permission:ipc.manage` + `workflow:mutate` (خادمياً، لا إخفاء زر). `ipc.manage` موجودة لـ admin/operator/qc (بدون qa).
  - **Audit:** `ipc_record` عند كل تسجيل (entity=IpcControl, description تشمل المعلمة + النتيجة + الخطوة، new_values=result+actual_value) داخل نفس المعاملة (Transaction).
  - **الواجهة:** بطاقة "ضوابط أثناء التشغيل (IPC)" في `show.blade.php` — جدول المسجَّلات، جدول "متطلبات الضوابط المطلوبة" بحالة كل معلمة (مسجل ناجح/مسجل فاشل/غير مسجل)، ونموذج تسجيل (خطوة / اسم المعلمة / القيمة الفعلية / ملاحظات).
  - **اختبارات `IpcControlTest` (17):** تعبئة القالب الافتراضي عند الإنشاء، تسجيل ناجح + الربط الصحيح (batch/step/performer)، خارج الحدود → FAIL، **منع تزوير `result=pass`**, المعلمة يجب أن تكون من متطلبات الخطوة، خطوة من تشغيلة أخرى مرفوضة، إلزامية القيمة عند وجود حدود، منع التسجيل خارج in_progress، FAIL لا ينشئ Deviation، Audit (المستخدم+النتيجة+الخطوة)، IPC ناقصة تمنع الانتقال، FAIL يمنع الانتقال، كل IPC PASS يسمح بالانتقال، **FAIL على مستوى التشغيلة يمنع الانتقال**, IPC بلا حدود → pass، RBAC (qa → 403)، ضيف → login.
  - **افتراضات:** (1) FAIL يحجب بشكل صارم حتى بعد إغلاق Deviation — إزالة الحجب عبر الانحرافات لم تُطلب ولا تُنفَّذ (لاحقاً إن رغبت). (2) تسجيل IPC مسموح فقط في `in_progress` (IPC = أثناء العملية؛ الانتقال للخلف qc→in_progress غير متاح وليس ضمن النطاق). (3) مطابقة المعلمة بالاسم الحرفي معروضة في الواجهة.
  - **نتيجة:** `composer test` **116/116 (344 assertion)** · `php -l` نظيف · Pint نظيف · Blade compiles — **لا تراجع** (99+17).
- [x] **P6 — QC Review (2026-08-13):** مراجعة نتيجة فحص QC رسمية وخادمية في `QcReviewService::review` (ختم `reviewed_by/reviewed_at` من المستخدم الحالي والوقت فقط — **لا يُقبل من الـ Request**):
  - الشروط: النتيجة تخص نفس التشغيلة (غير ذلك 404) · الحالة `qc` فقط · الدور `qc`/`admin` + صلاحية `batches.qc` · لا إعادة مراجعة لنتيجة مراجعة.
  - مسار `POST batches/{batch}/qc/{result}/review` → `QcReviewController::review` بـ `permission:batches.qc` + `workflow:mutate`.
  - Audit `qc_review` داخل نفس المعاملة. **اختبارات `QcReviewTest` (6):** مراجعة ناجحة + Audit، رفض ختم مُزوَّر من الـ Request، منع إعادة المراجعة، رفض نتيجة من تشغيلة أخرى (404)، منع المراجعة خارج `qc`، منع operator (403).
- [x] **P7 — Batch Review (2026-08-13):** لوحة مراجعة QA تحسب جاهزية السجل **خادمياً** عبر `BatchReviewService::compute` — كل علم (مواد/معدات/خطوات/IPC/QC/انحرافات/تدقيق/موازنة) يُعاد حسابه من سجلات DB الفعلية، وليس من أي checkbox يدوي:
  - **`all_ok`** = كل الأعلام صحيحة؛ الموافقة مستحيلة مع أي علم خاطئ (حتى لو زُوِّرت حقول في DB).
  - **مسارات:** `GET batches/{batch}/review` (عرض)، `POST .../review/reconciliation` (موازنة)، `POST .../review/approve` (اعتماد بتحقق كلمة المرور + توقيع `approval` + مراجعة `review_summary`)، `POST .../review/reject` (رفض بملاحظات إلزامية).
  - **الحماية:** `BatchReviewPolicy` (دور `qa` + صلاحية `batches.review`) · Guard `batch_review_completed` يتطلب دور QA خادمياً (الإدارة لا تعتمد أبداً) + توقيع اعتماد موجود.
  - **اختبارات `BatchReviewTest` (27):** لوحة محسوبة، تدفق اعتماد→إغلاق، كلمة مرور خاطئة، RBAC (operator/qc/admin → 403)، منع الاعتماد خارج `qa_review`، منع تجاوز المراجعة عبر route الانتقال، حجب عند مادة مرفوضة/معدة مرفوضة/خطوة OOS/IPC FAIL/نتيجة QC غير مراجعة/انحراف مفتوح/حدث تدقيق مفقود/موازنة خارج الحدود/**موازنة مزوّرة**, رفض بلا ملاحظات، رفض يُسجل مراجعة مرفوضة + Audit + **توقيع `rejection`**, كلمة مرور الرفض إلزامية/خاطئة تلغي المعاملة, RBAC الرفض (operator/qc/admin → 403), رفض يتجاهل `signature_type` مُزوَّرًا, منع توقيع رفض مكرر لنفس المراجعة.
- [x] **P8 — Final Electronic Batch Record (2026-08-14):** السجل الإلكتروني النهائي الموحّد في `FinalBatchRecordService::document` — يقرأ فقط من DB + `batches.snapshot` (لقطة الإنشاء الثابتة، **لا** master data الحية) و**لا** من بيانات الطلب:
  - تحميل Eager شامل لكل العلاقات (بلا N+1) + `review::compute` (إعادة فحص الجاهزية) + `finalized()` (مراجعة معتمدة + حالة approved/closed + توقيع اعتماد + كل الأعلام صحيحة → `FINALIZED`) + `auditSummary()` (ملخص الأحداث الحرجة).
  - **مسارات:** `GET batches/{batch}/record` + `batches/{batch}/record/print` (نسخة طباعة بلا topbar). **Gate `view-batch-record`** (admin/qa/qc أو منشئ السجل).
  - **أقسام السجل النهائي (14):** بيانات التحضيرة · منتج التحضيرة (Snapshot) · المواد (التحقق والصرف) · المعدات · جاهزية الخط · خطوات التصنيع والتنفيذ · IPC · QC · الانحرافات · الموازنة · مراجعة Batch · التوقيعات · ملخص سجل التدقيق (وراء `audit.view`) · الحالة النهائية.
  - **اختبارات `BatchRecordTest` (9):** ضيف → login، منع operator من سجل مشغّل آخر (403)، عرض سجل خاص، NOT FINALIZED قبل الاعتماد، FINALIZED بعد الاعتماد، السجل الكامل بعد الإغلاق (كل الأقسام + بيانات حقيقية)، **لقطة المنتج لا تتغير بعد تعديل master data**, ملخص التدقيق فقط لمن يملك `audit.view`, نسخة الطباعة، منع أي تعديل على سجل closed.
- [x] **P9 — Reports (2026-08-14):** تقارير تجميعية في `ReportController` (فلاتر + Eager Loading): `reports.batches` (عدد/منتج/حالة/تاريخ) · `reports.qc` (نتائج QC حسب الحالة) · `reports.deviations` (حسب الحالة). كلها خلف `reports.view` (الضيف → login، بلا صلاحية → 403). **اختبارات `ReportTest` (5).**
- [x] **P9 — Final Hardening & Professionalization (2026-08-14):** هذه المرحلة — توثيق احترافي + إصلاح Pint + تحصين RBAC + تحصين التوقيع الإلكتروني (ربط سياقي signable) + تحصين سير العمل (سبب on_hold إلزامي + تغطية كاملة لمتطلبات QC) + سلامة توليد batch_number/deviation_code + إصلاح N+1 + اختبار E2E شامل + تحقق نهائي. التفاصيل في قسم `[P9_HARDENING]` أدناه.
- [x] **P9.4 — Electronic Signature Hardening (2026-08-14):** `ElectronicSignatureService` + مصفوفة 6 أنواع + إعادة تحقق كلمة المرور + ربط سياقي + منع مزدوج للازدواج. (انظر `[P9.4]`).
- [x] **P9.5 — Contextual Signature Uniqueness (2026-08-14):** Migration `..._000010_electronic_signatures_contextual_unique.php` — فهرس فريد سياقي 5 أعمدة يحل محل القديم الضيق. (انظر `[P9.5]`).
- [x] **Reconcile التطوير (2026-08-14):** `php artisan db:seed` — الصلاحيات 16 → **22** (4 أدوار، البيانات القائمة سليمة: users 4 · batches 2 · products 1 · materials 2 · equipment 2).
- [x] **توثيق نهائي (2026-08-14):** `docs/TRACEABILITY_FINAL.md` — ERD نهائي + مصفوفة 224 Test Case + تتبع إلى الأطروحة + مصفوفة توقيعات + قيود + مستقبلي. Baseline **224/667**.
- [x] **P10 — Rejection Signature Production Wiring (2026-08-15):** `BatchReviewController::reject` صار ينشئ توقيع `rejection` (نوعه محدد خادمياً، يتجاهل أي `signature_type` من الطلب) مع إعادة تحقق كلمة المرور داخل نفس معاملة الرفض + Audit `sign` — نموذج الرفض يعرض حقلي كلمة المرور والملاحظات. (انظر `[P10]`).
- [x] **P10 — DB Unique Constraints (2026-08-15):** Migration `2026_08_15_000011_ebr_unique_constraints.php` — 4 فهارس فريدة جديدة: `batch_materials(batch_id, raw_material_id)` · `batch_equipment(batch_id, equipment_id)` · `workflow_steps(batch_id, step_number)` · `line_clearances(batch_id)`. تم التحقق من صفر تكرار في `ebr_db` قبل إنشائها؛ `batch_reviews`/`batch_reconciliations` بقيت بلا قيد (أسطر متعددة مشروعة). (انظر `[P10]`).
- [x] **تحديث التوثيق النهائي (2026-08-15):** Baseline **238/699** (18 ملف Feature) — `BatchReviewTest` 27 + `EbrUniqueConstraintsTest` 7.

---

## [P9_HARDENING] — توثيق الحالة النهائية (2026-08-14)

### [ARCHITECTURE_CURRENT]

```
Frontend: HTML5/CSS3/JS + Bootstrap 5.3.8 RTL محلي (public/vendor) — بدون Node/Vite/jQuery
        ↓ HTTP + CSRF (Laravel تلقائياً لكل POST)
Laravel 13.25 — Routes → Middleware (auth / permission:<name> / workflow) → Controllers (رقيقة)
        → Services (منطق الأعمال) → Models (Eloquent) → MySQL 8.4.11 (utf8mb4)
Audit Trail: AuditTrailService (polymorphic, داخل نفس المعاملة) — بلا route للتعديل/الحذف
Logging: Log:: مباشرة (warning/error → daily; debug/info → database queue)
```

**الخدمات (12):** `WorkflowService` (انتقالات + Guards) · `AuditTrailService` · `BatchSnapshotService` (لقطة إنشاء ثابتة) · `MaterialVerificationService` · `EquipmentVerificationService` · `LineClearanceService` · `StepExecutionService` · `IpcControlService` · `QcReviewService` · `DeviationService` · `ReconciliationService` · `BatchReviewService` · `FinalBatchRecordService`.

**خط الفصل:** Controllers رقيقة → Services تحمل كل التحقق (داخل `DB::transaction`) → Models مسؤولة عن البيانات والعلاقات فقط. لا Repository Pattern، لا كاش مخصص، لا إعادة كتابة.

### [WORKFLOW] — دورة حياة Batch (نهائي)

```
Draft ─► In Progress ─► QC ─► QA Review ─► Approved ─► Closed
   │            │          │  │        │
   └────────────┴──────► On Hold ◄──────┴──► Rejected ─► (حالة نهائية)
```

| الانتقال | Guard (خادمي) | الوصف |
|---|---|---|
| Draft → InProgress | `batch_ready` | بيانات المنتج/الكمية/تاريخ التصنيع مطلوبة |
| InProgress → QC | `manufacturing_completed` | كل الخطوات مكتملة بتنفيذ within + مواد محقّقة (والصرف ضمن tolerance) + معدات محقّقة (نشطة+مؤهلة+معايرة سارية) + Line Clearance معتمدة + سبب on_hold إلزامي إن كان قادماً منها |
| QC → QAReview | `qc_passed` | **كل** متطلبات QC للمنتج مغطاة (نتيجة بقيمة فعلية + PASS + مراجعة كاملة) + IPC كاملة بلا FAIL + لا انحراف مفتوح |
| QAReview → Approved | `batch_review_completed` | مراجعة QA محسوبة (كل الأعلام صحيحة) + توقيع اعتماد + دور QA خادمياً |
| Approved → Closed | `qa_signature` | توقيع اعتماد موجود + دور QA |
| أي → OnHold | سبب إلزامي (خادمي) | يُخزَّن في audit + log |
| OnHold → سابق | بدون Guard | استئناف العمل |
| QC/QAReview → Rejected | سبب + (انحراف مسجل إن وُجد) | رفض |

### [RBAC] — الأدوار والصلاحيات (22 صلاحية، نهائي)

| الدور | صلاحيات |
|---|---|
| **admin** | كل الصلاحيات تقنياً (إدارة النظام) — لكن P9.3 يمنع تنفيذ التصنيع/QC/QA خادمياً عبر الحالة والتحقق من الدور (لا يكفي إخفاء الأزرار) |
| **operator** | products/materials/equipment view · batches view/create/execute · deviations view/manage · materials.verify · equipment.verify · ipc.manage · line_clearance.confirm |
| **qc** | products/materials/equipment view · batches view/execute · batches.qc · deviations view/manage · ipc.manage |
| **qa** | products/materials/equipment view · batches view/execute · batches.approve · batches.review · line_clearance.verify · deviations view/manage (المراجعة/الإغلاق QA-only عبر `REVIEWER_ROLES=['qa']` + Policy) · audit.view · reports.view |

**الفصل الوظيفي (P9.3):** Operator = تشغيل/مواد/معدات · QC = فحوصات ومراجعة QC · QA = مراجعة Batch/اعتماد/مراجعة انحرافات وإغلاقها · Admin = إدارة النظام فقط — لا خطوات تصنيع، لا نتائج QC، لا مراجعة QC، لا اعتماد QA. تُنفَّذ خادمياً في الخدمات/السياسات (الفحص يتجاوز رؤية الواجهة).

### [EBR_MODULES]

Auth · RBAC (Users/Roles/Permissions) · Dashboard · Products · Raw Materials · Equipment · Batches (إنشاء بقالب 5 خطوات تلقائي) · مواد التشغيلة (تحقق+صرف+tolerance) · معدات التشغيلة (تحقق+اعتماد) · Line Clearance (تأكيد/اعتماد) · تنفيذ الخطوات (قيم فعلية + OOS + تسلسل) · IPC · QC (نتائج + مراجعة) · Deviations (SOC كاملة) · Reconciliation · Batch Review · Final Electronic Batch Record (عرض + طباعة) · Audit Trail (قراءة فقط) · Reports.

### [DOMAIN_RELATIONSHIPS]

```
roles ─< role_permission >─ permissions
users.role_id → roles (دور واحد)
users ← batches.created_by | workflow_steps.performed_by | qc_results.tested_by
     ← deviations.reported_by/resolved_by/reviewed_by/closed_by | electronic_signatures.user_id | audit_trails.user_id

products ─< batches ─< batch_materials >─ raw_materials
                    ─< batch_equipment >─ equipment
                    ─< workflow_steps ─< batch_step_executions
                    ─< line_clearances (HasOne)
                    ─< ipc_controls (اختياري → workflow_step_id)
                    ─< qc_results
                    ─< deviations (relatable: polymorphic إلى Batch/BatchStepExecution/IpcControl/QcResult/BatchMaterial)
                    ─< batch_reviews (latestOfMany)
                    ─< batch_reconciliations (latestOfMany)
                    ─< electronic_signatures (unique سياقي P9.5: batch_id,user_id,signature_type,signable_type,signable_id) + signable morph

audit_trails: polymorphic (entity_type/entity_id) — أي جدول، بلا تعديل/حذف.
```

### [FINAL_RECORD]

السجل النهائي = وثيقة موحّدة من 14 قسماً (انظر P8 أعلاه). `FINALIZED` فقط عند: مراجعة Batch معتمدة + حالة approved/closed + توقيع اعتماد + كل الأعلام الحرجة صحيحة. السجل يعتمد لقطة المنتج (snapshot) وليس master data الحية — يضمن الثبات التاريخي.

### [KNOWN_SCOPE_LIMITATIONS] — نطاق أكاديمي

هذا النظام **نموذج أكاديمي قابل للتطوير** وليس نظاماً جاهزاً للاعتماد التنظيمي. قيود معلنة:
1. **لا ادعاء بالامتثال** لـ GMP / 21 CFR Part 11 / CSV (توقيع مزدوج، سجل تعديلات كامل، أرشفة، تجزئة، خدمة زمن موثوقة، إدارة مفاتيح، فحص امتثال — خارج النطاق).
2. كلمة مرور التوقيع تُستخدم للتحقق عبر `Auth::attempt` داخل الجلسة — لا تخزين/إرسال للكلمات مرور؛ الإبقاء على سياسة كلمات مرور مستقبلية.
3. `APP_DEBUG=true` في `.env` (تطوير محلي فقط) — يُغلَق قبل أي إنتاج.
4. `deviation_code` / `batch_number` تُولَّد من قاعدة البيانات (P9.6) وتحميها Unique Constraints — بدون مسلسلات منفصلة (لا infrastructure إضافية).
5. لا ERP/LIMS/IoT/AI خارج نطاق EBR.
6. الحد من N+1 تم في المسارات الحرجة (لوحة المراجعة، السجل النهائي) — النطاق المحلي كافٍ حالياً.
7. لا سير عمل موافقات متعددة المستويات ولا توقيع مزدوج.

### [P9.4] — Electronic Signature Hardening & Context Binding (2026-08-14)

`ElectronicSignatureService` — مسار وحيد لإنشاء التوقيعات (لا يوجد `ElectronicSignature::create` في أي Controller/Service خارج هذه الخدمة). كل نوع يُتحقق خادمياً من مصفوفة `(role + permission + signable context + workflow state + password re-auth)`:
- **نوع التوقيع لا يُؤخذ من الطلب** أبداً — يُحدَّد خادمياً من العملية الفعلية.
- **السياق يُربط فعلياً:** `signable_type/signable_id` (الـ Batch/المراجعة/الخطوة/النتيجة/الانحراف) + `batch_id` — الرفض عند أي تطابق عبر تشغيلة أخرى.
- **كلمة المرور** يُعاد التحقق منها عبر `Hash::check`.
- **المنع المزدوج للازدواج:** فحص سياقي في الخدمة + فهرس Unique في قاعدة البيانات.
- **التدقيق:** حدث `sign` داخل نفس المعاملة؛ أي فشل يُلغي المعاملة بالكامل.
- **المصفوفة (6 أنواع):** `execution` (operator/batches.execute/BatchStepExecution/in_progress) · `qc` (qc/batches.qc/QcResult/qc) · `approval` (qa/batches.review/BatchReview/qa_review) · `rejection` (qa/batches.review/BatchReview/qa_review) · `deviation_closure` (qa/deviations.manage/Deviation/أي حالة) · `batch_closure` (qa/batches.review/Batch/approved).

### [P9.5] — Contextual Signature DB Uniqueness (2026-08-14)

Migration `2026_08_14_000010_electronic_signatures_contextual_unique.php`: استبدال فهرس UNIQUE الضيق `(batch_id, user_id, signature_type)` بفهرس **سياقي** `(batch_id, user_id, signature_type, signable_type, signable_id)` — يبدأ بـ `batch_id` (قاعدة FK index، خطأ MySQL 1553). الغاية: نفس الـ QA يستطيع إغلاق **انحرافين مختلفين** على نفس التشغيلة، مع بقاء منع التوقيع المكرر على نفس العملية على مستوى الخدمة **وقاعدة البيانات**. تحقَّق اختباراً وقاعدة بياناتياً (SIG-32/SIG-37، 2 سجل توقيع في `ebr_db`).

### [SIGNATURE_MATRIX] — حالة التكامل الإنتاجي

| النوع | الحالة |
|---|---|
| `approval` | **مربوط بالإنتاج** — `BatchReviewController::approve` (الأساسي) + `BatchController::sign` (legacy) · مطلوب لـ `batch_review_completed` و`FINALIZED` |
| `batch_closure` | **مربوط بالإنتاج** — `BatchController::transition` عند `to=closed` (كلمة مرور إلزامية) |
| `deviation_closure` | **مربوط بالإنتاج** — `DeviationService::close` (للانحرافات المرتبطة بتشغيلة فقط) |
| `execution` | **مُطبق + اختبار خدمة فقط** — لا مسار إنتاجي بعد |
| `qc` | **مُطبق + اختبار خدمة فقط** — لا مسار إنتاجي بعد |
| `rejection` | **مربوط بالإنتاج** — `BatchReviewController::reject` (نوع التوقيع محدد خادمياً + كلمة مرور إلزامية + ملاحظات) |

> لا يُصنَّف `execution`/`qc` كوظيفة إنتاجية — هي مدعومة في الخدمة ومختبرة (SIG-03/SIG-04) لكنها لم تُربط بعد بأي تدفق HTTP.

### [P10] — Rejection Signature Wiring + DB Unique Constraints (2026-08-15)

1. **توقيع الرفض مربوط بالإنتاج:** `BatchReviewController::reject` ينشئ توقيع `rejection` عبر `ElectronicSignatureService` داخل نفس المعاملة (نوع التوقيع يحدده الخادم من العملية، ولا يُؤخذ من الطلب)، مع إعادة تحقق كلمة المرور (`Hash::check`) وملاحظات إلزامية. أي فشل (كلمة مرور خاطئة/نقص صلاحية) يُلغي المعاملة بالكامل — لا مراجعة مرفوضة بلا توقيع. نموذج `reject.blade.php` يعرض حقلي كلمة المرور والملاحظات.
2. **قيود Unique على مستوى DB (4):** `batch_materials(batch_id, raw_material_id)` · `batch_equipment(batch_id, equipment_id)` · `workflow_steps(batch_id, step_number)` · `line_clearances(batch_id)` — Migration `2026_08_15_000011_ebr_unique_constraints.php`. قبل إنشائها أُجري فحص تكرار على `ebr_db` الحية (صفر تكرار في الجداول الأربعة)، فالتطبيق على التطوير آمن. `batch_reviews`/`batch_reconciliations` بقيت بلا قيد: إعادة المراجعة / إعادة التسجيل أسطر تاريخية مشروعة.
3. **اختبارات `EbrUniqueConstraintsTest` (7):** وجود الفهارس الأربعة في Schema، رفض الإدخال المكرر من DB لكل الجداول الأربعة (23000)، وقدرة `batch_reviews`/`batch_reconciliations` على الأسطر المتعددة.

### [VERIFIED_BASELINE] — 2026-08-15 (POST P10)

- **اختبارات:** 238 / 699 assertion / 0 فشل / 0 تخطٍّ في 18 ملف Feature (`composer test` + `php artisan test` + `vendor\bin\phpunit --no-coverage --testdox`).
- **فحوصات ثابتة:** Pint نظيف · `php -l` نظيف · Blade compiles (view:cache).
- **قاعدة البيانات:** 28 جدولاً (ebr_db) · 22 صلاحية · 4 أدوار · فهرس `electronic_signatures_contextual_unique` مثبت · **4 فهارس Unique جديدة (P10) مثبتة** · الفهرس الضيق القديم محذوف · لا صفوف مكررة.
- **الوثائق النهائية:** ERD نهائي + مصفوفة Test Cases (238) + مصفوفة التتبع إلى الأطروحة + مصفوفة التوقيعات + القيود + المستقبلي — في `docs/TRACEABILITY_FINAL.md`.

### [FUTURE_FEATURES]

- ربط أنواع التوقيع `execution` / `qc` بتدفقات الإنتاج (خطوات، مراجعة QC).
- تحويل أعمدة الحالة إلى `ENUM` اختيارياً (حالياً `varchar` بحماية من التطبيق).
- رفع منصات ENUM/ENUM نطاقات توقيع متعددة المستويات/توقيع مزدوج/أرشفة خارجية (خارج النطاق الحالي).
- AI Assistant = **Future Enhancement فقط** (لا Laravel AI SDK). لا ERP/LIMS/IoT.

### [FINAL_STATUS]

**GREEN — baseline مؤكَّد (POST P10):** 238 / 699 · Pint نظيف · PHP نظيف · Blade نظيف · فهرس التوقيع السياقي مثبت · 4 فهارس Unique جديدة مثبتة · توقيع `rejection` مربوط بالإنتاج · لا مسار بديل لإنشاء التوقيعات.
