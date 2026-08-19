# مرجع التوثيق النهائي — EBR-System (TRACEABILITY_FINAL)

> **الإصدار:** 1.1 · **التاريخ:** 2026-08-15 · **الحالة:** GREEN — ما بعد P10
> **Baseline:** **238 اختباراً / 699 تأكيداً / 0 فشل / 0 تخطٍّ** · Pint نظيف · `php -l` نظيف (103 ملف) · Blade compiles · فهرس التوقيع السياقي مثبت + 4 فهارس Unique جديدة (P10) في DB.

هذا المرجع هو **الأثر الوحيد الكامل** بين المكوّنات: (1) نموذج البيانات النهائي ERD، (2) مصفوفة الاختبار الكاملة (238 حالة)، (3) مصفوفة التتبع إلى أقسام الأطروحة، (4) مصفوفة التوقيع الإلكتروني ووضع التكامل، (5) قيود وأعمال مستقبلية. تكمّله: [`../README.md`](../README.md) (نظرة المشروع) و[`../PROJECT_MAP.md`](../PROJECT_MAP.md) (سجل مراحل P0–P10).

---

## 1. نظرة عامة

| البند | القيمة |
|---|---|
| الاسم | EBR System — نظام السجل التحضيرة الإلكتروني |
| المكدس | Laravel ^13 · PHP 8.5.9 · MySQL 8.4.11 (LTS) · Bootstrap 5.3.8 RTL محلي |
| قاعدة البيانات | `ebr_db` (تطوير) / `ebr_db_test` (اختبار، منصوص عليه في `phpunit.xml`) |
| الجداول | **28** (19 EBR + 8 Laravel + 1 `migrations`) |
| الصلاحيات / الأدوار | **22 صلاحية** / **4 أدوار** (operator, qc, qa, admin) |
| الاختبارات | **238 / 699** في 18 ملف Feature على MySQL حقيقي (RefreshDatabase) |
| الواجهات | 20+ قالب Blade عربي RTL (أصول محلية في `public/vendor`، بدون Node/Vite/jQuery) |

---

## 2. نموذج البيانات النهائي (ERD) — 28 جدولاً

### 2.1 جدول الحصر

| المجموعة | الجداول | العدد |
|---|---|---|
| **EBR — أساسي** | `roles` · `permissions` · `role_permission` | 3 |
| **EBR — بيانات رئيسية** | `products` · `raw_materials` · `equipment` | 3 |
| **EBR — دورة Batch** | `batches` · `workflow_steps` · `qc_results` · `deviations` | 4 |
| **EBR — تفعيل الدورة** | `batch_materials` · `batch_equipment` · `batch_step_executions` · `line_clearances` · `ipc_controls` | 5 |
| **EBR — المراجعة والختم** | `batch_reviews` · `batch_reconciliations` | 2 |
| **EBR — التدقيق والتوقيع** | `audit_trails` · `electronic_signatures` | 2 |
| **Laravel Framework** | `users` (+`role_id`) · `password_reset_tokens` · `sessions` · `cache` · `cache_locks` · `jobs` · `job_batches` · `failed_jobs` | 8 |
| **صيانة** | `migrations` | 1 |
| | **المجموع** | **28** |

### 2.2 العلاقات الرئيسية

```
roles 1─∞ users (role_id)          roles ∞─∞ permissions (role_permission)
products 1─∞ batches (product_id)  batches 1─∞ workflow_steps (step_number 1..5)
batches 1─∞ batch_materials → raw_materials (material_id)
batches 1─∞ batch_equipment  → equipment (equipment_id)
batches 1─1  line_clearances        batches 1─∞ batch_step_executions → workflow_steps
batches 1─∞ ipc_controls            batches 1─∞ qc_results
batches 1─∞ deviations (polymorphic source: step_execution / material / equipment)
batches 1─∞ batch_reviews (QA)      batches 1─1 batch_reconciliations
electronic_signatures: (1) signable morph (batch / batch_review / batch_step_execution / qc_result / deviation) + batch_id
audit_trails: polymorphic entity (أي كيان) + user_id + action
batches.snapshot: لقطة JSON ثابتة للمنتج/الخطوات عند الإنشاء (لا تعتمد master data الحية)
```

### 2.3 قيود UNIQUE الفاعلة

| الجدول | القيد | ملاحظة |
|---|---|---|
| `batches` | `batches_batch_number_unique` | توليد آمن من DB |
| `deviations` | `deviations_deviation_code_unique` | توليد آمن من DB |
| `roles` / `permissions` / `products` / `raw_materials` / `equipment` / `users` | فريد على `name` / `code` / `email` | |
| **`electronic_signatures`** | **`electronic_signatures_contextual_unique` (P9.5)** | **فهرس فريد سياقي 5 أعمدة: `(batch_id, user_id, signature_type, signable_type, signable_id)` — بدايته `batch_id` (متوافق مع قاعدة FK index، MySQL 1553)** — حل محل الفهرس الضيق القديم `(batch_id, user_id, signature_type)` |
| **`batch_materials`** | **`batch_materials_batch_material_unique` (P10)** | فريد `(batch_id, raw_material_id)` — مادة واحدة لكل تشغيلة |
| **`batch_equipment`** | **`batch_equipment_batch_equipment_unique` (P10)** | فريد `(batch_id, equipment_id)` — معدة واحدة لكل تشغيلة |
| **`workflow_steps`** | **`workflow_steps_batch_step_unique` (P10)** | فريد `(batch_id, step_number)` — رقم خطوة واحد لكل تشغيلة |
| **`line_clearances`** | **`line_clearances_batch_unique` (P10)** | فريد `batch_id` — سجل جاهزية خط واحد لكل تشغيلة |
| `batch_reviews` / `batch_reconciliations` | **بدون قيد (بقصد)** | أسطر تاريخية متعددة مشروعة (إعادة مراجعة / إعادة تسجيل) |

> **التحقق المباشر (2026-08-14):** `SHOW INDEX FROM ebr_db.electronic_signatures` يُظهر فهرس `electronic_signatures_contextual_unique` وحيداً وفريداً (Non_unique=0) بالأعمدة الخمسة بالترتيب أعلاه، والفهرس القديم غير موجود، ولا صفوف توقيع مكررة.
> **التحقق المباشر (2026-08-15):** فحص تكرار على `ebr_db` الحية قبل إنشاء قيود P10 — صفر تكرار في `batch_materials`/`batch_equipment`/`workflow_steps`/`line_clearances` · `SHOW INDEX` يؤكد الفهارس الأربعة الجديدة (Non_unique=0) · Migration `2026_08_15_000011_ebr_unique_constraints.php` منفّذة (Ran) على `ebr_db` و`ebr_db_test`.

---

## 3. مصفوفة الاختبار الكاملة (238 / 699)

> التنفيذ: `composer test` · `php artisan test` · `vendor\bin\phpunit --no-coverage --testdox` — على MySQL حقيقي (`ebr_db_test`) مع `RefreshDatabase`، بدون pdo_sqlite.
> **التسمية:** `[FILE-01]..[FILE-n]` بترتيب ظهور الاختبار في الملف.

### 3.1 `AuthRbacTest` — 7 (المصادقة والصلاحيات الأساسية)

| المعرّف | الاختبار |
|---|---|
| AUTH-01 | test_login_success_and_logout |
| AUTH-02 | test_login_fails_with_wrong_credentials |
| AUTH-03 | test_guest_is_redirected_from_dashboard |
| AUTH-04 | test_operator_cannot_access_user_management |
| AUTH-05 | test_admin_can_access_user_management |
| AUTH-06 | test_qa_cannot_access_products_management_but_can_view |
| AUTH-07 | test_inactive_user_cannot_login |

### 3.2 `RbacManagementTest` — 9 (إدارة المستخدمين/الأدوار)

| المعرّف | الاختبار |
|---|---|
| RBM-01 | test_admin_can_create_user |
| RBM-02 | test_admin_can_update_role_permissions |
| RBM-03 | test_admin_updating_user_without_new_password_keeps_login_working |
| RBM-04 | test_operator_cannot_manage_users |
| RBM-05 | test_roles_page_shows_all_roles_with_permissions |
| RBM-06 | test_admin_can_toggle_user_active_state |
| RBM-07 | test_guest_cannot_access_reports |
| RBM-08 | test_operator_without_reports_permission_gets_forbidden |
| RBM-09 | test_admin_can_view_reports_and_dashboard |

### 3.3 `RbacHardeningTest` — 17 (فصل المهام الخادمي: Admin لا ينفّذ عمليات تشغيلية)

| المعرّف | الاختبار |
|---|---|
| RBH-01 | test_admin_cannot_execute_manufacturing_step |
| RBH-02 | test_operator_can_execute_manufacturing_step |
| RBH-03 | test_admin_cannot_add_batch_material |
| RBH-04 | test_admin_cannot_verify_batch_material |
| RBH-05 | test_admin_cannot_dispense_batch_material |
| RBH-06 | test_admin_cannot_add_batch_equipment |
| RBH-07 | test_admin_cannot_verify_batch_equipment |
| RBH-08 | test_admin_cannot_confirm_line_clearance |
| RBH-09 | test_admin_cannot_verify_line_clearance |
| RBH-10 | test_admin_cannot_record_ipc |
| RBH-11 | test_admin_cannot_store_qc_result |
| RBH-12 | test_qc_can_store_qc_result |
| RBH-13 | test_admin_cannot_review_qc_result |
| RBH-14 | test_qc_can_review_qc_result |
| RBH-15 | test_admin_cannot_create_any_signature_type |
| RBH-16 | test_admin_cannot_transition_batch |
| RBH-17 | test_operator_can_transition_draft_to_in_progress |

### 3.4 `BatchWorkflowTest` — 11 (سير عمل Batch)

| المعرّف | الاختبار |
|---|---|
| BWF-01 | test_operator_can_create_batch_with_auto_step_template |
| BWF-02 | test_operator_cannot_jump_from_draft_directly_to_qc |
| BWF-03 | test_full_flow_draft_to_closed |
| BWF-04 | test_qc_cannot_send_to_qa_with_open_deviation |
| BWF-05 | test_reviewed_fail_result_still_blocks_transition_to_qa |
| BWF-06 | test_operator_cannot_access_qa_approval_route |
| BWF-07 | test_on_hold_blocks_mutations_until_resumed |
| BWF-08 | test_step_cannot_be_completed_when_batch_closed |
| BWF-09 | test_qc_result_cannot_be_added_when_batch_draft |
| BWF-10 | test_signature_cannot_be_created_when_batch_draft |
| BWF-11 | test_delete_audit_not_recorded_when_product_in_use |

### 3.5 `EbrEnhancementSchemaTest` — 9 (المخطط المُحسَّن والعلاقات)

| المعرّف | الاختبار |
|---|---|
| SCH-01 | test_enhancement_tables_exist |
| SCH-02 | test_enhancement_columns_exist |
| SCH-03 | test_batch_snapshot_captured_on_creation |
| SCH-04 | test_batch_step_execution_relations |
| SCH-05 | test_line_clearance_relations_and_default_state |
| SCH-06 | test_ipc_control_relations |
| SCH-07 | test_deviation_can_relate_to_step_material_or_equipment |
| SCH-08 | test_signature_can_bind_to_deviation_closure_context |
| SCH-09 | test_material_verification_and_dispensing_fields |

### 3.6 `MaterialVerificationTest` — 14 (المواد: تحقق + صرف + tolerance)

| المعرّف | الاختبار |
|---|---|
| MTV-01 | test_operator_can_add_material_to_batch |
| MTV-02 | test_operator_cannot_add_material_to_draft_batch |
| MTV-03 | test_operator_can_verify_material_with_matching_lot |
| MTV-04 | test_verify_rejects_wrong_lot |
| MTV-05 | test_verify_rejects_inactive_material |
| MTV-06 | test_verify_rejects_expired_material |
| MTV-07 | test_dispense_requires_verified_material |
| MTV-08 | test_dispense_rejects_zero_or_negative_quantity |
| MTV-09 | test_dispense_within_tolerance_succeeds |
| MTV-10 | test_out_of_tolerance_dispense_blocks_transition_to_qc |
| MTV-11 | test_transition_to_qc_blocked_until_materials_verified |
| MTV-12 | test_operator_cannot_dispense_when_batch_not_in_progress |
| MTV-13 | test_qc_cannot_verify_materials |
| MTV-14 | test_guest_cannot_add_material |

### 3.7 `EquipmentVerificationTest` — 12 (المعدات: تحقق + اعتماد)

| المعرّف | الاختبار |
|---|---|
| EQV-01 | test_operator_can_add_required_equipment_to_batch |
| EQV-02 | test_operator_can_verify_equipment_happy_path |
| EQV-03 | test_equipment_that_does_not_exist_cannot_be_added |
| EQV-04 | test_verify_rejects_inactive_equipment |
| EQV-05 | test_verify_rejects_not_qualified_equipment |
| EQV-06 | test_verify_rejects_expired_calibration |
| EQV-07 | test_transition_to_qc_blocked_with_unverified_equipment |
| EQV-08 | test_transition_blocked_when_forged_verified_flag_but_equipment_invalid |
| EQV-09 | test_transition_allowed_after_all_conditions_met |
| EQV-10 | test_operator_without_equipment_verify_permission_cannot_verify |
| EQV-11 | test_guest_cannot_verify_equipment |
| EQV-12 | test_verify_not_allowed_when_batch_not_in_progress |

### 3.8 `LineClearanceTest` — 13 (جاهزية الخط)

| المعرّف | الاختبار |
|---|---|
| LNC-01 | test_line_clearance_auto_created_with_batch_template |
| LNC-02 | test_line_clearance_bound_to_correct_batch |
| LNC-03 | test_operator_can_confirm_line_clearance_with_complete_checklist |
| LNC-04 | test_confirm_rejects_incomplete_checklist |
| LNC-05 | test_confirm_rejects_invalid_checklist_keys |
| LNC-06 | test_qa_can_verify_and_approve_confirmed_line_clearance |
| LNC-07 | test_verify_requires_confirmation_first |
| LNC-08 | test_transition_to_qc_blocked_without_line_clearance_approval |
| LNC-09 | test_transition_blocked_when_line_clearance_status_forged |
| LNC-10 | test_operator_cannot_verify_line_clearance |
| LNC-11 | test_qa_cannot_confirm_line_clearance |
| LNC-12 | test_guest_cannot_confirm_line_clearance |
| LNC-13 | test_full_flow_allows_transition_after_materials_equipment_and_line_clearance |

### 3.9 `StepExecutionTest` — 17 (تنفيذ الخطوات + OOS + التسلسل)

| المعرّف | الاختبار |
|---|---|
| STE-01 | test_operator_can_execute_step_within_range_and_creates_execution |
| STE-02 | test_step_without_acceptance_range_is_within |
| STE-03 | test_steps_must_be_executed_in_sequence |
| STE-04 | test_execution_requires_batch_in_progress |
| STE-05 | test_validation_oos_below_minimum_blocks_step |
| STE-06 | test_validation_oos_above_maximum |
| STE-07 | test_validation_status_cannot_be_forged |
| STE-08 | test_actual_value_required_when_acceptance_range_defined |
| STE-09 | test_oos_execution_does_not_create_deviation |
| STE-10 | test_oos_execution_blocks_transition_to_qc |
| STE-11 | test_equipment_must_be_bound_to_batch |
| STE-12 | test_equipment_must_be_verified_for_batch |
| STE-13 | test_equipment_state_rechecked_server_side |
| STE-14 | test_completed_step_cannot_be_executed_again |
| STE-15 | test_user_without_permission_cannot_execute |
| STE-16 | test_guest_cannot_execute_step |
| STE-17 | test_full_flow_within_executions_allows_qc |

### 3.10 `IpcControlTest` — 17 (الضوابط أثناء التشغيل IPC)

| المعرّف | الاختبار |
|---|---|
| IPC-01 | test_batch_creation_populates_default_ipc_requirements |
| IPC-02 | test_operator_records_ipc_within_range_and_gets_pass |
| IPC-03 | test_actual_value_out_of_range_marks_fail |
| IPC-04 | test_forged_result_pass_is_overridden_server_side |
| IPC-05 | test_parameter_must_be_required_by_selected_step |
| IPC-06 | test_ipc_step_must_belong_to_batch |
| IPC-07 | test_actual_value_required_when_range_defined |
| IPC-08 | test_ipc_cannot_be_recorded_outside_in_progress |
| IPC-09 | test_ipc_fail_does_not_create_deviation_automatically |
| IPC-10 | test_ipc_audit_recorded_with_result_and_user |
| IPC-11 | test_missing_required_ipc_blocks_transition_to_qa |
| IPC-12 | test_ipc_fail_blocks_transition_to_qa |
| IPC-13 | test_all_required_ipcs_pass_allows_transition_to_qa |
| IPC-14 | test_batch_level_ipc_fail_blocks_transition_to_qa |
| IPC-15 | test_batch_level_ipc_without_limits_is_pass |
| IPC-16 | test_user_without_ipc_manage_permission_cannot_record |
| IPC-17 | test_guest_cannot_record_ipc |

### 3.11 `QcReviewTest` — 6 (مراجعة نتائج QC — ختم خادمي)

| المعرّف | الاختبار |
|---|---|
| QCR-01 | test_qc_can_review_result |
| QCR-02 | test_review_stamps_are_never_taken_from_request |
| QCR-03 | test_result_cannot_be_reviewed_twice |
| QCR-04 | test_cannot_review_result_of_other_batch |
| QCR-05 | test_cannot_review_when_batch_not_in_qc |
| QCR-06 | test_operator_cannot_review_result |

### 3.12 `DeviationTest` — 19 (الانحرافات SOC كاملة)

| المعرّف | الاختبار |
|---|---|
| DEV-01 | test_operator_can_create_deviation |
| DEV-02 | test_operator_can_resolve_open_deviation |
| DEV-03 | test_resolution_requires_notes |
| DEV-04 | test_guest_cannot_access_deviations |
| DEV-05 | test_operator_can_investigate_open_deviation |
| DEV-06 | test_investigation_requires_notes |
| DEV-07 | test_deviation_cannot_be_reviewed_before_resolution |
| DEV-08 | test_qa_can_review_resolved_deviation |
| DEV-09 | test_operator_cannot_review_deviation |
| DEV-10 | test_admin_cannot_review_deviation |
| DEV-11 | test_admin_cannot_close_deviation |
| DEV-12 | test_qa_with_permission_can_review_deviation |
| DEV-13 | test_deviation_cannot_be_linked_to_source_of_other_batch |
| DEV-14 | test_source_binding_adopts_source_batch_when_none_selected |
| DEV-15 | test_resolved_deviation_cannot_be_closed_before_review |
| DEV-16 | test_qa_without_manage_permission_cannot_resolve |
| DEV-17 | test_operator_can_close_reviewed_deviation |
| DEV-18 | test_open_deviation_cannot_be_closed_directly |
| DEV-19 | test_qc_can_send_to_qa_after_deviation_closed |

### 3.13 `BatchReviewTest` — 27 (مراجعة QA + اعتماد محسوب خادمياً)

| المعرّف | الاختبار |
|---|---|
| BRV-01 | test_qa_can_view_review_dashboard_with_computed_summary |
| BRV-02 | test_full_flow_review_approve_then_close |
| BRV-03 | test_approve_requires_correct_password |
| BRV-04 | test_operator_cannot_view_review_dashboard |
| BRV-05 | test_qc_cannot_view_review_dashboard |
| BRV-06 | test_admin_has_no_review_policy_so_cannot_approve |
| BRV-07 | test_guest_is_redirected_to_login |
| BRV-08 | test_approval_blocked_outside_qa_review_status |
| BRV-09 | test_qa_cannot_bypass_review_via_transition |
| BRV-10 | test_approval_blocked_when_material_rejected |
| BRV-11 | test_approval_blocked_when_equipment_rejected |
| BRV-12 | test_approval_blocked_when_step_execution_oos |
| BRV-13 | test_approval_blocked_when_ipc_fail |
| BRV-14 | test_approval_blocked_when_qc_result_unreviewed |
| BRV-15 | test_approval_blocked_with_open_deviation |
| BRV-16 | test_approval_blocked_when_audit_event_missing |
| BRV-17 | test_approval_blocked_when_reconciliation_flagged |
| BRV-18 | test_approval_blocked_when_reconciliation_forged |
| BRV-19 | test_reject_requires_notes |
| BRV-20 | test_reject_marks_batch_rejected_with_review_record |
| BRV-21 | test_reject_requires_password |
| BRV-22 | test_reject_wrong_password_rolls_back_everything |
| BRV-23 | test_operator_cannot_reject |
| BRV-24 | test_qc_cannot_reject |
| BRV-25 | test_admin_cannot_reject |
| BRV-26 | test_reject_ignores_forged_signature_type |
| BRV-27 | test_duplicate_rejection_signature_for_same_review_blocked |

### 3.14 `BatchRecordTest` — 10 (السجل الإلكتروني النهائي)

| المعرّف | الاختبار |
|---|---|
| REC-01 | test_guest_cannot_access_final_record |
| REC-02 | test_operator_cannot_view_another_operators_batch_record |
| REC-03 | test_operator_can_view_own_batch_record |
| REC-04 | test_record_shows_not_finalized_before_approval |
| REC-05 | test_final_record_available_after_approval |
| REC-06 | test_full_end_to_end_final_record_after_closure |
| REC-07 | test_final_record_uses_product_snapshot_not_live_master_data |
| REC-08 | test_record_audit_summary_only_for_audit_permission |
| REC-09 | test_print_route_returns_printable_document |
| REC-10 | test_closed_batch_cannot_be_modified |

### 3.15 `ElectronicSignatureTest` — 37 (التوقيع الإلكتروني — نواة P9.4/P9.5)

| المعرّف | الاختبار |
|---|---|
| SIG-01 | test_approval_signature_created_with_context |
| SIG-02 | test_default_purpose_applied_when_omitted |
| SIG-03 | test_execution_signature_requires_operator_and_step_context |
| SIG-04 | test_qc_signature_requires_qc_and_result_context |
| SIG-05 | test_batch_closure_signature_created_for_approved_batch |
| SIG-06 | test_deviation_closure_signature_created |
| SIG-07 | test_invalid_signature_type_rejected |
| SIG-08 | test_signable_type_mismatch_rejected |
| SIG-09 | test_wrong_role_rejected |
| SIG-10 | test_admin_role_rejected_even_with_all_permissions |
| SIG-11 | test_missing_permission_rejected |
| SIG-12 | test_wrong_password_rejected |
| SIG-13 | test_cross_batch_context_rejected |
| SIG-14 | test_wrong_workflow_state_rejected |
| SIG-15 | test_batch_closure_wrong_state_rejected |
| SIG-16 | test_batch_closure_wrong_role_rejected |
| SIG-17 | test_deviation_closure_wrong_role_rejected |
| SIG-18 | test_duplicate_context_rejected |
| SIG-19 | test_same_signature_type_for_distinct_signables_is_distinct_context |
| SIG-20 | test_qa_can_sign_approval_via_http_with_context |
| SIG-21 | test_http_sign_ignores_forged_signature_type |
| SIG-22 | test_http_sign_duplicate_blocked |
| SIG-23 | test_http_sign_wrong_password_blocked |
| SIG-24 | test_operator_cannot_access_sign_route |
| SIG-25 | test_admin_cannot_create_signature |
| SIG-26 | test_batch_closure_signature_created_on_transition |
| SIG-27 | test_transition_to_closed_requires_password |
| SIG-28 | test_transition_to_closed_with_wrong_password_blocked |
| SIG-29 | test_deviation_close_via_http_creates_closure_signature |
| SIG-30 | test_deviation_close_with_wrong_password_rolls_back |
| SIG-31 | test_deviation_close_without_batch_context_closes_unsigned |
| SIG-32 | test_same_qa_can_close_two_deviations_in_same_batch |
| SIG-33 | test_same_qa_cannot_sign_same_deviation_twice |
| SIG-34 | test_same_user_cannot_duplicate_signature_for_same_step_execution |
| SIG-35 | test_same_qc_cannot_sign_same_qc_result_twice |
| SIG-36 | test_different_qas_may_sign_same_approval_context |
| SIG-37 | test_database_unique_index_enforces_contextual_uniqueness |

### 3.16 `ReportTest` — 6 (التقارير)

| المعرّف | الاختبار |
|---|---|
| RPT-01 | test_guests_are_redirected_to_login |
| RPT-02 | test_operator_without_reports_permission_is_denied |
| RPT-03 | test_admin_can_view_batch_summary_report |
| RPT-04 | test_batch_summary_report_filters |
| RPT-05 | test_qc_summary_report |
| RPT-06 | test_deviation_summary_report |

### 3.17 `EbrUniqueConstraintsTest` — 7 (قيود Unique على مستوى DB — P10)

| المعرّف | الاختبار |
|---|---|
| UQ-01 | test_unique_indexes_exist_for_all_four_constraints |
| UQ-02 | test_duplicate_batch_material_rejected_by_database |
| UQ-03 | test_duplicate_batch_equipment_rejected_by_database |
| UQ-04 | test_duplicate_workflow_step_number_rejected_by_database |
| UQ-05 | test_duplicate_line_clearance_rejected_by_database |
| UQ-06 | test_batch_reviews_remain_multi_row_capable |
| UQ-07 | test_batch_reconciliations_remain_multi_row_capable |

### 3.18 الإجمالي

| الملف | العدد | المجموع التراكمي |
|---|---|---|
| AuthRbacTest | 7 | 7 |
| RbacManagementTest | 9 | 16 |
| RbacHardeningTest | 17 | 33 |
| BatchWorkflowTest | 11 | 44 |
| EbrEnhancementSchemaTest | 9 | 53 |
| MaterialVerificationTest | 14 | 67 |
| EquipmentVerificationTest | 12 | 79 |
| LineClearanceTest | 13 | 92 |
| StepExecutionTest | 17 | 109 |
| IpcControlTest | 17 | 126 |
| QcReviewTest | 6 | 132 |
| DeviationTest | 19 | 151 |
| BatchReviewTest | 27 | 178 |
| BatchRecordTest | 10 | 188 |
| ElectronicSignatureTest | 37 | 225 |
| ReportTest | 6 | 231 |
| EbrUniqueConstraintsTest | 7 | **238** |

---

## 4. مصفوفة التتبع إلى الأطروحة (Traceability)

> مرجع الأطروحة: [`final_report_ch3_4_5.md`](final_report_ch3_4_5.md).

| المكوّن | قسم الأطروحة | الوحدة التنفيذية | اختبارات التغطية |
|---|---|---|---|
| المصادقة + الأدوار | 3.4 · 4.3 | `app/Http/Controllers/Auth` · `database/seeders/DatabaseSeeder.php` | AUTH-01..07 · RBM-01..06 |
| نموذج RBAC (22 صلاحية / 4 أدوار) | 3.5 | `app/Models/Role` + `RolePermission` · Middleware `CheckPermission` | AUTH-04..06 · RBM-02,05 · RBH-01..17 |
| فصل المهام (Admin محروم خادمياً) | 3.5 | Policies + Services (فحص الدور/الصلاحية في الخدمة) | RBH-01..17 · BRV-06 · SIG-10,25 |
| دورة حياة Batch (حالات + تحوّلات) | 3.6 · 3.7 · 4.4 | `app/Models/Batch` (WorkflowGuard) · `app/Services/BatchService` | BWF-01..11 · STE-04 · LNC-08,13 · MTV-11 |
| تتبع نموذج البيانات ERD | 3.9 | `database/migrations/2026_08_12_*` | SCH-01..09 |
| لقطة المنتج الثابتة (Snapshot) | 3.9 · 4.8 | `batches.snapshot` + `app/Services/BatchSnapshotService` | SCH-03 · REC-07 |
| المواد (تحقق + صرف + tolerance) | 3.2 · 4.4 | `app/Services/BatchMaterialService` | MTV-01..14 |
| المعدات (تحقق + اعتماد) | 3.2 · 4.4 | `app/Services/BatchEquipmentService` | EQV-01..12 |
| جاهزية الخط (Line Clearance) | 3.2 · 4.4 | `app/Services/LineClearanceService` | LNC-01..13 |
| تنفيذ الخطوات + OOS | 3.2 · 4.4 | `app/Services/StepExecutionService` | STE-01..17 |
| الضوابط أثناء التشغيل IPC | 3.2 · 4.4 | `app/Services/IpcControlService` | IPC-01..17 |
| نتائج ومراجعة QC (ختم خادمي) | 3.2 · 4.4 | `app/Services/QcResultService` | QCR-01..06 · BWF-05 |
| الانحرافات SOC | 3.2 · 4.7 | `app/Services/DeviationService` (REVIEWER_ROLES=['qa']) | DEV-01..19 |
| المراجعة الخادمية + الاعتماد QA | 3.2 · 4.4 | `app/Services/WorkflowService::batchReviewCompleted` · `BatchReviewPolicy` | BRV-01..27 |
| الموازنة Reconciliation | 3.2 | `app/Services/ReconciliationService` (حساب خادمي) | BRV-17,18 |
| سجل التدقيق | 3.2 · 4.5 | `app/Services/AuditTrailService` (نفس المعاملة، polymorphic) | BWF-11 · IPC-10 · BRV-16 |
| التوقيع الإلكتروني | 3.2 · 4.6 · 5.2 | `app/Services/ElectronicSignatureService` + مهايئ P9.5 + ربط الرفض (P10) | SIG-01..37 · RBH-15 · BRV-21..27 |
| سلامة البيانات على مستوى DB (قيود Unique) | 5.2 | Migration `2026_08_15_000011_ebr_unique_constraints.php` (P10) | UQ-01..07 |
| السجل الإلكتروني النهائي | 4.8 | `app/Http/Controllers/BatchRecordController` + قوالب Blade | REC-01..10 |
| التقارير | 3.2 | `app/Http/Controllers/ReportController` | RPT-01..06 |
| الواجهات العربية RTL | 4.8 | `resources/views` (20+ قالب، Bootstrap RTL محلي) | عبر اختبارات HTTP (status/محتوى) |
| منهجية ونتائج الاختبار | 5.1 · 5.2 · 5.4 | `tests/Feature/*` + فحوصات Pint/PHP/Blade | المصفوفة الكاملة (القسم 3) |

---

## 5. مصفوفة التوقيع الإلكتروني ووضع التكامل

| النوع | الدور | الصلاحية | السياق (signable) | حالة التشغيلة | **التكامل الإنتاجي** |
|---|---|---|---|---|---|
| `execution` | operator | batches.execute | BatchStepExecution | in_progress | تطبيق + اختبار خدمة فقط |
| `qc` | qc | batches.qc | QcResult | qc | تطبيق + اختبار خدمة فقط |
| `approval` | qa | batches.review | BatchReview | qa_review | **مربوط بالإنتاج** |
| `rejection` | qa | batches.review | BatchReview | qa_review | **مربوط بالإنتاج** (P10) |
| `deviation_closure` | qa | deviations.manage | Deviation | أي حالة | **مربوط بالإنتاج** |
| `batch_closure` | qa | batches.review | Batch | approved | **مربوط بالإنتاج** |

**النقاط الحرجة:**
- `approval` → `BatchReviewController::approve` + (legacy) `BatchController::sign` — مطلوب لـ `batch_review_completed` و`FINALIZED`.
- `rejection` → `BatchReviewController::reject` (P10) — نوع التوقيع يحدده الخادم من العملية (لا يُؤخذ من الطلب، BRV-26)، كلمة المرور تُعاد عبر `Hash::check` (BRV-21/22)، التوقيع داخل نفس معاملة الرفض + Audit (BRV-20)، منع تكرار رفض لنفس المراجعة (BRV-27).
- `batch_closure` → `BatchController::transition` إلى `closed` مع كلمة مرور إلزامية (SIG-27/28).
- `deviation_closure` → `DeviationService::close` للانحرافات المرتبطة بتشغيلة (SIG-29/30/31).
- المسار الوحيد لإنشاء التوقيعات إنتاجياً: `ElectronicSignatureService` (لا `ElectronicSignature::create` خارجها — لا تجاوز).
- نوع التوقيع **لا يُؤخذ من الطلب** أبداً (SIG-21)؛ السياق يُربط فعلياً (SIG-13/19/32/33/34/35/36)؛ إعادة التحقق من كلمة المرور `Hash::check` (SIG-12/23)؛ منع الازدواج مزدوج: خدمة + **فهرس فريد سياقي في DB** (SIG-37، `SHOW INDEX` مؤكد)؛ كل شيء داخل معاملة واحدة (SIG-30).
- **`execution`/`qc` لا تُصنَّف كوظيفة إنتاجية** — مدعومة في الخدمة ومختبرة (SIG-03/04) ولم تُربط بعد بأي تدفق HTTP.

---

## 6. نتيجة التحقق النهائية (Verification — POST P10)

| الفحص | النتيجة |
|---|---|
| `composer test` (و`php artisan test`) | **238 / 699 / 0 فشل / 0 تخطٍّ** ✅ |
| `vendor\bin\pint --test` | نظيف ✅ |
| `php -l` (مشروعي، 103 ملف PHP) | نظيف ✅ |
| `php artisan view:cache` / `view:clear` | Blade compiles ✅ |
| `php artisan migrate:status` | P9.5 (`...000010...`) + P10 (`2026_08_15_000011...`) منفّذتان (Ran) ✅ |
| `SHOW INDEX ... electronic_signatures` | الفهرس السياقي `(batch_id,user_id,signature_type,signable_type,signable_id)` مثبت وفريد؛ القديم محذوف ✅ |
| `SHOW INDEX` للجداول الأربعة (P10) | `batch_materials`/`batch_equipment`/`workflow_steps`/`line_clearances` فهارس Unique مثبتة (Non_unique=0) بعد فحص صفر تكرار في `ebr_db` ✅ |
| `db:seed` إعادة مواءمة (2026-08-14) | 22 صلاحية / 4 أدوار (admin=22, operator=12, qa=12, qc=9) + البيانات القائمة سليمة ✅ |

---

## 7. القيود (Limitations)

1. **لا امتثال** لـ GMP / 21 CFR Part 11 / CSV — التوقيع هنا نموذج تحقّق (مستخدم + دور + صلاحية + ربط سياقي + كلمة مرور) وليس توقيعاً رقمياً معتمداً (لا توقيع مزدوج، لا أرشفة خارجية، لا خدمة زمن موثوقة، لا إدارة مفاتيح).
2. `APP_DEBUG=true` في `.env` — بيئة تطوير محلية فقط.
3. لا ERP/LIMS/IoT/AI — النطاق EBR فقط (AI = Future Enhancement).
4. نوعا التوقيع `execution`/`qc` مطبقان في الخدمة لكنهما غير مربوطين بعد بتدفقات الإنتاج.
5. `batch_reviews` و`batch_reconciliations` بلا قيد Unique على مستوى DB **بقصد** — الأسطر التاريخية المتعددة مشروعة (إعادة مراجعة / إعادة تسجيل)؛ الحماية ضد التكرار غير المشروع تطبيقية (مثل توقيع رفض مكرر لنفس المراجعة — BRV-27).
6. لا موافقات متعددة المستويات ولا توقيع مزدوج.

---

## 8. الأعمال المستقبلية (Future Enhancements)

- ربط `execution`/`qc` بتدفقات الإنتاج (خطوات، مراجعة QC).
- تحويل أعمدة الحالة إلى `ENUM` اختيارياً (حالياً `varchar` بحماية تطبيقية).
- ENUM نطاقات توقيع متعددة المستويات/توقيع مزدوج/أرشفة خارجية (خارج النطاق الحالي).
- AI Assistant = **Future Enhancement فقط** (لا Laravel AI SDK).

---

## 9. مراجع الملفات

| الملف | الدور |
|---|---|
| [`../README.md`](../README.md) | نظرة المشروع، التثبيت، التشغيل، الاختبار |
| [`../PROJECT_MAP.md`](../PROJECT_MAP.md) | سجل مراحل P0–P10، خطط متبقية، وصف معماري تفصيلي |
| [`final_report_ch3_4_5.md`](final_report_ch3_4_5.md) | الأطروحة (التحليل/التصميم، التنفيذ، الاختبار) — الأساس لهذه المصفوفة |
| [`../tests/Feature/*.php`](../tests/Feature) | 18 ملف اختبار (238 حالة) — المصدر الفعلي للقسم 3 |
| [`../database/migrations/2026_08_15_000011_ebr_unique_constraints.php`](../database/migrations) | مهايئ P10 (4 فهارس Unique) |
| [`../database/migrations/2026_08_14_000010_...php`](../database/migrations) | مهايئ P9.5 (الفهرس السياقي) |
