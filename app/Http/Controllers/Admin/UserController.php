<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CobroPacifico;
use App\Models\EnvioLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        $users = User::with('roles')->get();
        return view('admin.usuarios.index', compact('users'));
    }

    public function create()
    {
        $roles = Role::all();
        return view('admin.usuarios.create', compact('roles'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'active' => 'nullable|boolean',
            'force_password_change' => 'nullable|boolean',
            'roles' => 'required|array',
            'roles.*' => 'exists:roles,id',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'active' => $request->boolean('active', true),
        ]);

        $user->storePasswordHistory();

        if (!($validated['force_password_change'] ?? true)) {
            $user->password_changed_at = now();
            $user->save();
        }

        $user->roles()->attach($validated['roles']);

        return redirect()->route('admin.usuarios.index')
            ->with('success', "Usuario '{$user->name}' creado exitosamente.");
    }

    public function edit(User $usuario)
    {
        $roles = Role::all();
        $userRoles = $usuario->roles->pluck('id')->toArray();
        return view('admin.usuarios.edit', compact('usuario', 'roles', 'userRoles'));
    }

    public function update(Request $request, User $usuario)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($usuario->id)],
            'password' => 'nullable|string|min:8|confirmed',
            'active' => 'nullable|boolean',
            'force_password_change' => 'nullable|boolean',
            'roles' => 'required|array',
            'roles.*' => 'exists:roles,id',
        ]);

        if ($usuario->id === auth()->id() && !$request->boolean('active')) {
            return back()->withInput()->with('error', 'No puedes inactivar tu propia cuenta.');
        }

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'active' => $request->boolean('active'),
        ];

        if (!empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $data['password_changed_at'] = ($validated['force_password_change'] ?? false) ? null : now();

        $usuario->update($data);

        if (!empty($validated['password'])) {
            $usuario->storePasswordHistory();
        }

        $usuario->roles()->sync($validated['roles']);

        return redirect()->route('admin.usuarios.index')
            ->with('success', "Usuario '{$usuario->name}' actualizado exitosamente.");
    }

    public function destroy(User $usuario)
    {
        if ($usuario->id === auth()->id()) {
            return redirect()->route('admin.usuarios.index')
                ->with('error', 'No puedes eliminarte a ti mismo.');
        }

        $cobros = CobroPacifico::where('created_by', $usuario->id)
            ->orWhere('updated_by', $usuario->id)
            ->count();
        $envios = EnvioLog::where('created_by', $usuario->id)
            ->orWhere('updated_by', $usuario->id)
            ->count();

        if ($cobros > 0 || $envios > 0) {
            return redirect()->route('admin.usuarios.index')
                ->with('error', "No se puede eliminar al usuario '{$usuario->name}': tiene registros asociados ({$cobros} cobros, {$envios} envíos). En su lugar, inactívalo desde la edición.");
        }

        $usuario->delete();

        return redirect()->route('admin.usuarios.index')
            ->with('success', 'Usuario eliminado exitosamente.');
    }
}
