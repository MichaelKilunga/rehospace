<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Owner only: roles, each with a level (none / view / edit) per admin area. */
class RolesController extends Controller
{
    public function index()
    {
        return view('admin.roles', ['roles' => Role::withCount('users')->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $role = Role::create($this->validated($request));
        AuditLog::record('role.added', $role->name, $role->permissions);

        return redirect('/admin/roles#role-'.$role->id)->with('status', 'Role "'.$role->name.'" added.');
    }

    public function update(Request $request, Role $role)
    {
        $role->update($this->validated($request, $role));
        AuditLog::record('role.updated', $role->name, $role->permissions + ['require_totp' => $role->require_totp]);

        return redirect('/admin/roles#role-'.$role->id)->with('status', 'Role "'.$role->name.'" saved. It applies from each person\'s next click.');
    }

    public function destroy(Role $role)
    {
        if ($role->users()->exists()) {
            return back()->with('error', 'Move the people in "'.$role->name.'" to another role first.');
        }
        AuditLog::record('role.deleted', $role->name);
        $role->delete();

        return redirect('/admin/roles')->with('status', 'Role deleted.');
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:200'],
        ];
        foreach (array_keys(Access::AREAS) as $area) {
            $rules["levels.$area"] = ['nullable', Rule::in(Access::LEVELS)];
        }
        $data = $request->validate($rules);
        $levels = [];
        foreach (array_keys(Access::AREAS) as $area) {
            $level = $data['levels'][$area] ?? 'none';
            $levels[$area] = in_array($area, Access::VIEW_ONLY, true) && $level === 'edit' ? 'view' : $level;
        }

        return ['name' => $data['name'], 'description' => $data['description'] ?? null, 'permissions' => $levels, 'require_totp' => $request->boolean('require_totp')];
    }
}
