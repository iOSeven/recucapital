<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Module;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        $users = User::query()->with(['companies', 'modules'])->orderBy('name')->get();
        $editingUserId = request()->session()->getOldInput('record_id');

        return view('admin.users.index', [
            'users' => $users,
            'companies' => Company::query()->orderBy('name')->get(),
            'modules' => Module::query()->orderBy('name')->get(),
            'adminCount' => User::query()->where('role', 'admin')->count(),
            'editingUser' => $editingUserId ? $users->firstWhere('id', (int) $editingUserId) : null,
        ]);
    }

    public function create()
    {
        return view('admin.users.form', [
            'user' => new User,
            'companies' => Company::query()->orderBy('name')->get(),
            'modules' => Module::query()->orderBy('name')->get(),
            'formAction' => route('admin.users.store'),
            'formMethod' => 'POST',
            'title' => 'Crear usuario',
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateUser($request);

        DB::transaction(function () use ($validated): void {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);
            $user->forceFill(['role' => $validated['role']])->save();
            $this->syncAccess($user, $validated);
        });

        return redirect()->route('admin.users.index')->with('success', 'Usuario creado y permisos guardados.');
    }

    public function edit(User $user)
    {
        return view('admin.users.form', [
            'user' => $user->load(['companies', 'modules']),
            'companies' => Company::query()->orderBy('name')->get(),
            'modules' => Module::query()->orderBy('name')->get(),
            'formAction' => route('admin.users.update', $user),
            'formMethod' => 'PUT',
            'title' => 'Editar usuario',
        ]);
    }

    public function update(Request $request, User $user)
    {
        $validated = $this->validateUser($request, $user);

        DB::transaction(function () use ($validated, $user): void {
            $adminIds = User::query()
                ->where('role', 'admin')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($user->isAdmin() && $validated['role'] !== 'admin' && $adminIds->count() <= 1) {
                throw ValidationException::withMessages([
                    'role' => 'No puedes cambiar el rol del último administrador del sitio.',
                ]);
            }

            $attributes = [
                'name' => $validated['name'],
                'email' => $validated['email'],
            ];
            if (filled($validated['password'] ?? null)) {
                $attributes['password'] = $validated['password'];
            }

            $user->update($attributes);
            $user->forceFill(['role' => $validated['role']])->save();
            $this->syncAccess($user, $validated);
        });

        return redirect()->route('admin.users.index')->with('success', 'Usuario y permisos actualizados.');
    }

    public function destroy(Request $request, User $user)
    {
        DB::transaction(function () use ($request, $user): void {
            $adminIds = User::query()
                ->where('role', 'admin')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($request->user()->is($user)) {
                throw ValidationException::withMessages([
                    'user' => 'No puedes eliminar la cuenta con la que tienes iniciada la sesión.',
                ]);
            }

            if ($user->isAdmin() && $adminIds->count() <= 1) {
                throw ValidationException::withMessages([
                    'user' => 'No puedes eliminar al último administrador del sitio.',
                ]);
            }

            $user->delete();
        });

        return redirect()->route('admin.users.index')->with('success', "Se eliminó la cuenta de {$user->email}.");
    }

    private function validateUser(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
            'password' => [
                $user ? 'nullable' : 'required',
                Password::defaults(),
                'confirmed',
            ],
            'role' => ['required', Rule::in(['user', 'admin'])],
            'company_ids' => ['nullable', 'array'],
            'company_ids.*' => ['required', 'integer', 'distinct', 'exists:companies,id'],
            'module_ids' => ['nullable', 'array'],
            'module_ids.*' => ['required', 'integer', 'distinct', 'exists:modules,id'],
        ]);
    }

    private function syncAccess(User $user, array $validated): void
    {
        $user->companies()->sync($validated['company_ids'] ?? []);
        $moduleAccess = collect($validated['module_ids'] ?? [])
            ->mapWithKeys(fn (int|string $moduleId) => [(int) $moduleId => ['enabled' => true]])
            ->all();
        $user->modules()->sync($moduleAccess);
    }
}
