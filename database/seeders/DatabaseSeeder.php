<?php

namespace Database\Seeders;

use App\Models\Equipment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::beginTransaction();
        try {
            $permissions = [
                ['products.view', 'عرض المنتجات', 'products'],
                ['products.manage', 'إدارة المنتجات', 'products'],
                ['materials.view', 'عرض المواد الخام', 'materials'],
                ['materials.manage', 'إدارة المواد الخام', 'materials'],
                ['equipment.view', 'عرض المعدات', 'equipment'],
                ['equipment.manage', 'إدارة المعدات', 'equipment'],
                ['batches.view', 'عرض سجلات التحضيرة', 'batches'],
                ['batches.create', 'إنشاء سجل تحضيرة', 'batches'],
                ['batches.execute', 'تنفيذ خطوات التحضيرة', 'batches'],
                ['batches.qc', 'إدخال نتائج QC', 'qc'],
                ['batches.approve', 'مراجعة واعتماد QA', 'qa'],
                ['deviations.view', 'عرض الانحرافات', 'deviations'],
                ['deviations.manage', 'إدارة الانحرافات', 'deviations'],
                ['materials.verify', 'تحقق من المواد وصرفها', 'materials'],
                ['equipment.verify', 'التحقق من المعدات', 'equipment'],
                ['ipc.manage', 'إدخال ضوابط أثناء التشغيل', 'ipc'],
                ['batches.review', 'مراجعة Batch (QA)', 'qa'],
                ['line_clearance.confirm', 'تأكيد جاهزية الخط', 'batches'],
                ['line_clearance.verify', 'اعتماد جاهزية الخط (QA)', 'qa'],
                ['audit.view', 'عرض سجل التدقيق', 'audit'],
                ['reports.view', 'عرض التقارير', 'reports'],
                ['users.manage', 'إدارة المستخدمين والأدوار', 'users'],
            ];

            $permModels = [];
            foreach ($permissions as [$name, $label, $group]) {
                $permModels[$name] = Permission::updateOrCreate(['name' => $name], ['label' => $label, 'group' => $group]);
            }

            $roles = [
                'admin' => 'مدير النظام',
                'operator' => 'المشغّل',
                'qc' => 'مراقب الجودة',
                'qa' => 'ضمان الجودة',
            ];
            foreach ($roles as $name => $label) {
                Role::updateOrCreate(['name' => $name], ['label' => $label, 'description' => $label]);
            }

            $all = array_keys($permModels);
            $operator = array_intersect($all, [
                'products.view', 'materials.view', 'equipment.view',
                'batches.view', 'batches.create', 'batches.execute', 'deviations.view', 'deviations.manage',
                'materials.verify', 'equipment.verify', 'ipc.manage', 'line_clearance.confirm',
            ]);
            $qc = array_intersect($all, [
                'products.view', 'materials.view', 'equipment.view', 'batches.view', 'batches.execute', 'batches.qc',
                'deviations.view', 'deviations.manage', 'ipc.manage',
            ]);
            $qa = array_intersect($all, [
                'products.view', 'materials.view', 'equipment.view', 'batches.view', 'batches.execute', 'batches.approve',
                'deviations.view', 'deviations.manage', 'audit.view', 'reports.view', 'batches.review', 'line_clearance.verify',
            ]);

            $assign = fn (string $role, array $perms) => Role::where('name', $role)->first()->permissions()->sync(array_map(
                fn ($p) => $permModels[$p]->id,
                $perms
            ));

            $assign('admin', $all);
            $assign('operator', $operator);
            $assign('qc', $qc);
            $assign('qa', $qa);

            $admin = User::updateOrCreate(
                ['email' => 'admin@ebr.local'],
                ['name' => 'مدير النظام', 'password' => 'password', 'role_id' => Role::where('name', 'admin')->first()->id, 'is_active' => true]
            );
            $admin->markEmailAsVerified();

            foreach (['operator@ebr.local' => 'operator', 'qc@ebr.local' => 'qc', 'qa@ebr.local' => 'qa'] as $email => $role) {
                $u = User::updateOrCreate(
                    ['email' => $email],
                    ['name' => $role, 'password' => 'password', 'role_id' => Role::where('name', $role)->first()->id, 'is_active' => true]
                );
                $u->markEmailAsVerified();
            }

            Product::updateOrCreate(['code' => 'PROD-001'], [
                'name' => 'أقراص باراسيتامول 500mg',
                'dosage_form' => 'أقراص',
                'strength' => '500mg',
                'unit' => 'علبة',
                'qc_requirements' => [
                    ['test_name' => 'محتوى المادة الفعالة', 'specification' => '95-105%', 'method' => 'HPLC'],
                    ['test_name' => 'مظهر', 'specification' => 'أقراص بيضاء سليمة'],
                    ['test_name' => 'وزن القرص', 'specification' => '500mg ± 5%'],
                ],
            ]);
            RawMaterial::updateOrCreate(['code' => 'RM-001'], [
                'name' => 'باراسيتامول', 'supplier' => 'شركة الكيميائيات', 'quantity' => 500,
                'unit' => 'kg', 'lot_number' => 'LOT-2026-001', 'expiry_date' => now()->addYears(2)->toDateString(),
            ]);
            RawMaterial::updateOrCreate(['code' => 'RM-002'], [
                'name' => 'نشا الذرة', 'supplier' => 'شركة المواد الغذائية', 'quantity' => 300,
                'unit' => 'kg', 'lot_number' => 'LOT-2026-002', 'expiry_date' => now()->addYears(2)->toDateString(),
            ]);
            Equipment::updateOrCreate(['code' => 'EQ-001'], [
                'name' => 'خلاط دوائي', 'type' => 'خلاط', 'location' => 'الخط 1',
                'calibration_due_date' => now()->addMonths(6), 'qualification_status' => 'qualified',
            ]);
            Equipment::updateOrCreate(['code' => 'EQ-002'], [
                'name' => 'مكبس أقراص', 'type' => 'مكبس', 'location' => 'الخط 1',
                'calibration_due_date' => now()->addMonths(6), 'qualification_status' => 'qualified',
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }
}
