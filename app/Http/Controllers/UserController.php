<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private readonly AuditTrailService $audit) {}

    public function index(): View
    {
        return view('users.index', ['users' => User::with('role')->latest()->paginate(20)]);
    }

    public function create(): View
    {
        return view('users.form', ['user' => null, 'roles' => Role::all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        try {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role_id' => $data['role_id'],
                'is_active' => true,
            ]);
            $this->audit->record($user, 'create', 'تم إنشاء مستخدم');
            Log::info('user.created', ['id' => $user->id]);

            return redirect()->route('users.index')->with('success', 'تم إنشاء المستخدم');
        } catch (\Throwable $e) {
            Log::error('user.create_failed', ['error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'تعذر إنشاء المستخدم');
        }
    }

    public function edit(User $user): View
    {
        return view('users.form', ['user' => $user, 'roles' => Role::all()]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8'],
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        try {
            $old = $user->only(['name', 'email', 'role_id']);
            $payload = [
                'name' => $data['name'],
                'email' => $data['email'],
                'role_id' => $data['role_id'],
            ];
            if (! empty($data['password'])) {
                $payload['password'] = $data['password'];
            }
            $user->update($payload);
            $this->audit->record($user, 'update', 'تم تعديل المستخدم', $old, $payload);
            Log::info('user.updated', ['id' => $user->id]);

            return redirect()->route('users.index')->with('success', 'تم تحديث المستخدم');
        } catch (\Throwable $e) {
            Log::error('user.update_failed', ['id' => $user->id, 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'تعذر تحديث المستخدم');
        }
    }

    public function toggle(User $user): RedirectResponse
    {
        try {
            $user->update(['is_active' => ! $user->is_active]);
            $this->audit->record($user, 'update', $user->is_active ? 'تم تفعيل الحساب' : 'تم تعطيل الحساب');
            Log::info('user.toggled', ['id' => $user->id, 'active' => $user->is_active]);

            return back()->with('success', $user->is_active ? 'تم تفعيل الحساب' : 'تم تعطيل الحساب');
        } catch (\Throwable $e) {
            Log::error('user.toggle_failed', ['id' => $user->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر تغيير الحالة');
        }
    }

    public function roles(): View
    {
        return view('users.roles', ['roles' => Role::with('permissions')->get()]);
    }

    public function updateRolePermissions(Request $request, Role $role): RedirectResponse
    {
        $data = $request->validate(['permissions' => ['array']]);

        try {
            $ids = Permission::whereIn('name', $data['permissions'] ?? [])->pluck('id');
            $role->permissions()->sync($ids);
            $this->audit->record($role, 'update', 'تم تعديل صلاحيات الدور');
            Log::info('role.permissions_updated', ['role_id' => $role->id]);

            return back()->with('success', 'تم تحديث صلاحيات الدور');
        } catch (\Throwable $e) {
            Log::error('role.permissions_failed', ['role_id' => $role->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر تحديث الصلاحيات');
        }
    }
}
