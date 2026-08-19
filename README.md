# EBR System — نظام السجل التحضيرة الإلكتروني (Electronic Batch Record)

نظام إدارة سجلات التحضيرة (Batch Records) يحوّل السجل الورقي إلى **سجل تحضيرة إلكتروني (EBR)** يغطي دورة حياة التشغيلة الكاملة من الإنشاء حتى الإغلاق: تحقق من المواد والمعدات، تنفيذ الخطوات، ضوابط أثناء التشغيل (IPC)، فحوصات الجودة (QC)، الانحرافات، الموازنة، مراجعة QA، التوقيع الإلكتروني، والسجل النهائي القابل للطباعة — مع سجل تدقيق شامل لكل عملية حرجة.

> **نطاق المشروع:** نموذج أكاديمي قابل للتطوير — **ليس** نظاماً جاهزاً للاعتماد التنظيمي (GMP / 21 CFR Part 11 / CSV). راجع [النطاق الأكاديمي](#academic-scope) و[القيود](#limitations).

---

## المحتويات

- [الغرض من المشروع](#objective)
- [المعمارية](#architecture)
- [المكدس التقني](#tech-stack)
- [الوحدات](#modules)
- [الأدوار والصلاحيات](#roles)
- [سير العمل](#workflow)
- [قاعدة البيانات](#database)
- [التثبيت](#installation)
- [الاختبار](#testing)
- [الأمان](#security)
- [سجل التدقيق](#audit-trail)
- [التوقيع الإلكتروني](#electronic-signature)
- [السجل النهائي](#final-batch-record)
- [النطاق الأكاديمي](#academic-scope)
- [القيود](#limitations)

---

## الغرض من المشروع (Objective)

أتمتة سجل التحضيرة الورقي وتحويله إلى سجل إلكتروني موثّق، بحيث تُسجَّل كل عملية تحضيرية:

1. إنشاء التشغيلة (Batch) مع لقطة ثابتة (Snapshot) للمنتج والخطوات.
2. التحقق من المواد الخام وصرفها (ضمن حدود tolerance).
3. التحقق من المعدات واعتمادها للاستخدام (نشطة + مؤهلة + معايرة سارية).
4. تأكيد جاهزية الخط (Line Clearance) من Operator واعتمادها من QA.
5. تنفيذ خطوات التصنيع بالتسلسل مع قيم فعلية وفحص النطاقات (OOS).
6. تسجيل الضوابط أثناء التشغيل (IPC) ومقارنتها بمعايير القبول.
7. إدخال نتائج فحوصات الجودة (QC) ومراجعتها.
8. إدارة الانحرافات بدورة كاملة (فتح → تحقيق → حل → مراجعة → إغلاق).
9. موازنة الكميات (Reconciliation) وحساب الفروق خادمياً.
10. مراجعة Batch محسوبة خادمياً من سجلات حقيقية (وليس مربعات اختيار يدوية).
11. اعتماد QA بتوقيع إلكتروني وتحقق من كلمة المرور.
12. إصدار **السجل الإلكتروني النهائي** الموحّد القابل للطباعة.

كل عملية حرجة تُسجَّل في **سجل تدقيق (Audit Trail)** داخل نفس المعاملة، ولا يوجد أي مسار لتعديل أو حذف السجلات التاريخية.

---

## المعمارية (Architecture)

```
Frontend: HTML5/CSS3/JS + Bootstrap 5.3.8 RTL (أصول محلية في public/vendor) — بدون Node/Vite/jQuery
        ↓ HTTP + CSRF
Laravel 13 Backend
  Routes (web.php) → Middleware [auth, permission:<name>, workflow] → Controllers (رقيقة)
  → Services (منطق الأعمال في DB::transaction) → Models (Eloquent) → MySQL 8.4.11
  AuditTrailService: سجل تدقيق polymorphic داخل نفس المعاملة
  ElectronicSignatureService: توقيع إلكتروني سياقي مرتبط بدور/صلاحية/مرحلة العمل
```

**مبدأ الفصل:** Controllers رقيقة · Services تحمل كل التحقق والحسابات الخادمية · Models مسؤولة عن البيانات والعلاقات فقط. لا Repository Pattern ولا كاش مخصص — بنية بسيطة قابلة للصيانة.

**الحماية متعددة الطبقات:** كل route خلف `auth` + `permission:<name>` + `WorkflowGuard` (يمنع التعديل أثناء `on_hold`). كل الحسابات الحساسة (نتائج OOS، IPC، الموازنة، أعلام الجاهزية، توقيع المراجعة، ختم مراجعة QC) تُحسب **خادمياً فقط** ولا تُقبل من الطلب — تزوير الـ Request لا يغيّر النتيجة.

---

## المكدس التقني (Tech Stack)

| المكوّن | النسخة | ملاحظة |
|---|---|---|
| PHP | 8.5.9 | ZTS x64 — دعم نشط |
| Laravel | ^13.0 | الإصدار المدعوم الوحيد (12 = نهاية الدعم 13-Aug-2026) |
| MySQL | 8.4.11 (LTS) | دعم حتى 2032 |
| Bootstrap | 5.3.8 | RTL أصلي، بدون jQuery |
| Composer | 2.x | إدارة الحزم |
| PHPUnit | 12.x | إطار الاختبارات |

**ممنوع (EOL/Deprecated):** PHP ≤8.3 · Laravel ≤12 · MySQL 5.7/8.0 · Bootstrap ≤4 · jQuery plugins · Node/Vite.

---

## الوحدات (Modules)

Auth & Dashboard · **RBAC** (Users/Roles/Permissions) · **Products** · **Raw Materials** · **Equipment** · **Batches** (قالب 5 خطوات تلقائي + لقطة Snapshot) · **Batch Materials** (تحقق + صرف + tolerance) · **Batch Equipment** (تحقق + اعتماد) · **Line Clearance** · **Batch Step Execution** (قيم فعلية + OOS + تسلسل إلزامي) · **IPC** · **QC Results + Review** · **Deviations** (SOC كاملة) · **Reconciliation** · **Batch Review** (محسوبة خادمياً) · **Final Electronic Batch Record** (عرض + طباعة) · **Audit Trail** (قراءة فقط) · **Reports** (batches / qc / deviations).

---

## الأدوار والصلاحيات (Roles)

نموذج: **دور واحد لكل مستخدم** — `users.role_id → roles → role_permission → permissions` (**22 صلاحية**، 4 أدوار).

| الدور | الصلاحيات |
|---|---|
| **Operator** | عرض المنتجات/المواد/المعدات · batches view/create/execute · deviations view/manage · materials.verify · equipment.verify · ipc.manage · line_clearance.confirm |
| **QC** | عرض المنتجات/المواد/المعدات · batches view/execute · batches.qc · deviations view/manage · ipc.manage |
| **QA** | عرض المنتجات/المواد/المعدات · batches view/execute · batches.approve · batches.review · line_clearance.verify · deviations view/manage (المراجعة/الإغلاق QA-only) · audit.view · reports.view |
| **Admin** | كل الصلاحيات تقنياً (إدارة النظام) — **لكن ممنوع خادمياً** من تنفيذ خطوات التصنيع، فحوصات QC ومراجعتها، واعتماد QA |

يُفرَض الفصل **خادمياً** في الخدمات والسياسات (وليس فقط بإخفاء الأزرار): خطوات التصنيع فقط في `in_progress` وبصلاحية `batches.execute`، مراجعة QC بدور QC، اعتماد QA بدور QA عبر `BatchReviewPolicy`/`WorkflowService::batchReviewCompleted`، ومراجعة/إغلاق الانحرافات عبر `DeviationService::REVIEWER_ROLES=['qa']` + `DeviationPolicy`.

---

## سير العمل (Workflow)

```
Draft ─► In Progress ─► QC ─► QA Review ─► Approved ─► Closed
   │            │          │  │        │
   └────────────┴──────► On Hold ◄──────┴──► Rejected ─► (حالة نهائية)
```

| الانتقال | الشرط (Guard خادمي) |
|---|---|
| Draft → InProgress | بيانات المنتج/الكمية/تاريخ التصنيع مكتملة |
| InProgress → QC | كل الخطوات مكتملة بتنفيذ within + مواد محقّقة (والصرف ضمن tolerance) + معدات محقّقة (نشطة+مؤهلة+معايرة سارية) + Line Clearance معتمدة |
| QC → QAReview | **كل** متطلبات QC للمنتج مغطاة (قيمة فعلية + PASS + مراجعة كاملة) + IPC كاملة بلا FAIL + لا انحراف مفتوح |
| QAReview → Approved | مراجعة Batch محسوبة (كل الأعلام صحيحة) + توقيع اعتماد من QA |
| Approved → Closed | توقيع اعتماد موجود + دور QA |
| أي → OnHold | **سبب إلزامي** (خادمي، يُخزَّن في سجل التدقيق) |
| OnHold → سابق | استئناف بعد حل السبب |
| QC/QAReview → Rejected | سبب + توثيق |

كل Guard يُعاد حسابه خادمياً من سجلات DB الفعلية — تزوير flags أو تغيير status مباشرة عبر HTTP لا يتجاوز الحماية.

---

## قاعدة البيانات (Database)

- **28 جدولاً** في `ebr_db` (InnoDB, `utf8mb4_unicode_ci`): users, roles, permissions, role_permission, products, raw_materials, equipment, batches, batch_materials, batch_equipment, workflow_steps, batch_step_executions, line_clearances, ipc_controls, qc_results, deviations, batch_reviews, batch_reconciliations, electronic_signatures, audit_trails + الجداول الإطارية (cache, jobs, sessions, …).
- **14 هجرة:** 3 Laravel افتراضية + 11 EBR (`2026_08_12_000001` … `2026_08_15_000011`).
- **قيود Unique:** `batch_number` · `deviation_code` · `roles.name` · `permissions.name` · `products.code` · `raw_materials.code` · `equipment.code` · `users.email` · **`electronic_signatures` فهرس فريد سياقي `(batch_id, user_id, signature_type, signable_type, signable_id)`** (P9.5 — يحل محل الفهرس الضيق القديم `(batch_id, user_id, signature_type)`) · **P10 (4):** `batch_materials(batch_id, raw_material_id)` · `batch_equipment(batch_id, equipment_id)` · `workflow_steps(batch_id, step_number)` · `line_clearances(batch_id)` — بينما `batch_reviews`/`batch_reconciliations` بلا قيد (أسطر متعددة مشروعة).
- **تطوير:** `ebr_db` · **اختبار:** `ebr_db_test` (منصوص عليه في `phpunit.xml`) — كلاهما MySQL حقيقي.

توجد MySQL يدوياً عبر `C:\mysql\start_mysql.bat` (ليست خدمة Windows) في بيئة التطوير الحالية:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ebr_db
DB_USERNAME=root
DB_PASSWORD=root
```

ملاحظة على Windows PowerShell: عند استخدام `mysql` مباشرةً استخدم `--host=127.0.0.1` بصيغة `=`.

---

## التثبيت (Installation)

المتطلبات: PHP 8.5+ في PATH، Composer 2، MySQL 8.4، سطر أوامر PowerShell.

```powershell
# 1) نسخ الإعدادات
cp .env.example .env
#    (عدّل إعدادات قاعدة البيانات في .env)

# 2) تثبيت الحزم
composer install

# 3) توليد المفتاح
php artisan key:generate

# 4) إنشاء قاعدة البيانات وتشغيل الهجرات + البذرة
php artisan migrate
php artisan db:seed

# 5) رابط التخزين (للأصول)
php artisan storage:link

# 6) بناء الكاش (اختياري)
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 7) تشغيل الخادم
php artisan serve
# → http://127.0.0.1:8000
```

**حسابات تجريبية (من الـ Seeder، كلها بكلمة مرور `password`):**

| البريد | الدور |
|---|---|
| admin@ebr.local | مدير النظام |
| operator@ebr.local | المشغّل |
| qc@ebr.local | مراقب الجودة |
| qa@ebr.local | ضمان الجودة |

---

## الاختبار (Testing)

```powershell
composer test                              # يمسح الكاش تلقائياً ثم يشغّل php artisan test على ebr_db_test
php artisan test                           # تشغيل مباشر
vendor\bin\phpunit --no-coverage --testdox  # تشغيل مباشر مع testdox
php -l <file>                              # فحص صياغة PHP
vendor\bin\pint --test                     # فحص أسلوب الكود (Laravel Pint)
php artisan view:cache                     # التحقق من ترجمة Blade
php artisan view:clear
```

**Baseline الحالي (POST P10):** **238 اختباراً / 699 تأكيداً / 0 فشل / 0 تخطٍّ** — كلها خضراء على MySQL حقيقي (`ebr_db_test`) عبر `RefreshDatabase` (لا pdo_sqlite). ملاحظة: لا تستخدم `php artisan test` مباشرة بعد `config:cache` — استخدم `composer test` الذي يمسح الكاش أولاً.

---

## الأمان (Security)

- كل route خلف `auth` + `permission:<name>` + `WorkflowGuard`.
- **حسابات خادمية فقط** لا تُقبل من الطلب: OOS (`validation_status`)، IPC (`result`)، الموازنة (`difference`/`result`)، أعلام جاهزية المراجعة، ختم مراجعة QC (`reviewed_by/at`)، ونوع التوقيع الإلكتروني.
- **RBAC صارم:** Admin لا ينفّذ عمليات تشغيلية مهما كانت صلاحياته (فحص الدور في الخدمات/السياسات، وليس إخفاء أزرار فقط).
- `WorkflowGuard` يمنع التعديل أثناء `on_hold` (HTTP 409) وبعد `closed`.
- المسار `batches/{batch}/record` محمي بـ Gate (admin/qa/qc أو منشئ السجل).
- تذكير: `APP_DEBUG=true` في `.env` — بيئة تطوير محلية فقط.

---

## سجل التدقيق (Audit Trail)

- `AuditTrailService` — polymorphic (`entity_type`/`entity_id`) يُسجَّل **داخل نفس المعاملة** مع العملية.
- يغطي: إنشاء Batch، تغييرات الحالة، المواد/المعدات، Line Clearance، تنفيذ الخطوات (مع `step_oos`)، IPC، QC، الانحرافات، الموازنة، المراجعة، التوقيعات.
- **لا يوجد route** لتعديل أو حذف سجلات التدقيق — قراءة فقط عبر `GET /audit`.

---

## التوقيع الإلكتروني (Electronic Signature)

`ElectronicSignatureService` — مسار وحيد لإنشاء التوقيعات، مع مصفوفة تحقق خادمية لكل نوع:

| النوع | الدور | الصلاحية | السياق (signable) | حالة التشغيلة | حالة التكامل |
|---|---|---|---|---|---|
| `execution` | operator | batches.execute | BatchStepExecution | in_progress | مطبق + اختبار خدمة فقط |
| `qc` | qc | batches.qc | QcResult | qc | مطبق + اختبار خدمة فقط |
| `approval` | qa | batches.review | BatchReview | qa_review | **مربوط بالإنتاج** |
| `rejection` | qa | batches.review | BatchReview | qa_review | مطبق + اختبار خدمة فقط |
| `deviation_closure` | qa | deviations.manage | Deviation | أي حالة | **مربوط بالإنتاج** |
| `batch_closure` | qa | batches.review | Batch | approved | **مربوط بالإنتاج** |

- **مربوط بالإنتاج:** `approval` (مراجعة Batch) · `batch_closure` (إغلاق السجل) · `deviation_closure` (إغلاق انحراف مرتبط بتشغيلة).
- **`execution` / `qc` / `rejection`** مدعومة في الخدمة ومختبرة **لكنها غير مربوطة بعد بأي تدفق HTTP** — لا تُعرض كوظيفة إنتاجية.
- **الحماية:** نوع التوقيع لا يُؤخذ من الطلب · السياق يُربط فعلياً (منع التوقيع عبر تشغيلة أخرى) · إعادة تحقق كلمة المرور `Hash::check` · منع الازدواج (فحص خدمة + فهرس Unique سياقي في DB) · تدقيق `sign` داخل المعاملة · أي فشل يُلغي المعاملة.
- Administrator مستبعد من كل الأنواع — لا يوقّع عمليات تشغيلية.

---

## السجل النهائي (Final Batch Record)

السجل النهائي وثيقة موحّدة من **14 قسماً** (بيانات التحضيرة، لقطة المنتج، المواد، المعدات، جاهزية الخط، خطوات التصنيع والتنفيذ، IPC، QC، الانحرافات، الموازنة، مراجعة Batch، التوقيعات، ملخص التدقيق — وراء `audit.view`، الحالة النهائية). يعتمد **لقطة الإنشاء الثابتة** (`batches.snapshot`) وليس master data الحية، ويصبح `FINALIZED` فقط عند اكتمال المراجعة والاعتماد والتوقيع. يُتاح من `GET /batches/{batch}/record` ونسخة طباعة من `.../record/print`.

---

## النطاق الأكاديمي (Academic Scope)

النظام نموذج أكاديمي تعليمي قابل للتطوير مبني على:

- أفضل الممارسات (Services، Middleware، Policies، DB Transactions، اختبارات Feature).
- سجل تدقيق كامل لكل العمليات الحرجة.
- حسابات خادمية لا تُقبل من الطلب (OOS، IPC، الموازنة، الجاهزية، توقيع المراجعة).
- واجهة عربية RTL احترافية على Bootstrap 5.3.8 المحلي.

**التحقق:** `composer test` (238/699) · `php -l` · `vendor\bin\pint --test` · `php artisan view:cache` · `php artisan migrate:status`. تفاصيل المراحل والنتائج في [`PROJECT_MAP.md`](PROJECT_MAP.md) ومرجع التوثيق النهائي في [`docs/TRACEABILITY_FINAL.md`](docs/TRACEABILITY_FINAL.md).

---

## القيود (Limitations)

1. **لا يُدّعى الامتثال** لـ GMP / 21 CFR Part 11 / CSV — التوقيع الإلكتروني هنا نموذج تحقّق (مستخدم + دور + صلاحية + ربط سياقي + كلمة مرور) وليس توقيعاً رقماً معتمداً (لا توقيع مزدوج، لا أرشفة خارجية، لا خدمة زمن موثوقة، لا إدارة مفاتيح).
2. `APP_DEBUG=true` في `.env` — بيئة تطوير محلية فقط، يُغلَق قبل أي إنتاج.
3. لا ERP/LIMS/IoT/AI — النطاق EBR فقط (AI = Future Enhancement).
4. توليد `batch_number`/`deviation_code` من قاعدة البيانات محمي بقيود Unique — بدون بنية مسلسلات منفصلة.
5. أنواع التوقيع `execution`/`qc`/`rejection` مطبقة في الخدمة لكنها غير مربوطة بعد بتدفقات الإنتاج.
6. لا موافقات متعددة المستويات ولا توقيع مزدوج.
#   E B R _ S Y S T E M  
 