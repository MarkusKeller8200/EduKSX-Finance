<?php

namespace App\Http\Controllers\Admin;

use App\Access\SecondFactor;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenant;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Konten und Rollen der eigenen Organisation */
final class AccountController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/accounts', [
            'accounts' => User::query()->where('organization_id', Tenant::id())->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role()->value, 'role_label' => $u->role()->label(),
                'second_factor' => $u->hasSecondFactor(), 'disabled' => $u->disabled_at !== null,
                'last_login_at' => $u->last_login_at?->toIso8601String(), 'self' => $u->id === $request->user()?->getAuthIdentifier(),
            ]),
            'roles' => array_map(fn (Role $r) => ['value' => $r->value, 'label' => $r->label()], Role::cases()),
            'new_password' => $request->session()->get('new_password'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', Rule::unique(User::class, 'email')],
            'role' => ['required', Rule::enum(Role::class)],
        ]);
        $password = Str::password(20, symbols: false);
        DB::transaction(function () use ($data, $password) {
            $user = User::query()->create([
                'organization_id' => Tenant::id(), 'name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($password),
            ]);
            $user->forceFill(['one_time_password_at' => now()])->save();
            $this->assign($user, Role::from($data['role']));
        });

        return back()->with('success', 'Konto angelegt.')->with('new_password', ['email' => $data['email'], 'password' => $password]);
    }

    public function update(Request $request, string $account): RedirectResponse
    {
        $user = $this->find($account);
        $data = $request->validate(['role' => ['sometimes', Rule::enum(Role::class)], 'disabled' => ['sometimes', 'boolean']]);

        return $this->attempt(fn () => DB::transaction(function () use ($request, $user, $data) {
            if ($user->id === $request->user()?->getAuthIdentifier()) {
                throw new InvalidArgumentException('Die eigene Rolle und Sperre ändert eine andere Person mit der Rolle «Verwalten».');
            }
            if (isset($data['role'])) {
                $this->assign($user, Role::from($data['role']));
            }
            if (array_key_exists('disabled', $data)) {
                $user->forceFill(['disabled_at' => $data['disabled'] ? now() : null])->save();
                if ($data['disabled']) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                    SecondFactor::log('account.deactivated', $user, ['target' => $user->id], $request->user() instanceof User ? $request->user() : null);
                }
            }
        }), 'Konto gespeichert.');
    }

    public function resetPassword(Request $request, string $account): RedirectResponse
    {
        $user = $this->find($account);
        $password = Str::password(20, symbols: false);
        DB::transaction(function () use ($request, $user, $password) {
            $user->forceFill(['password' => Hash::make($password), 'one_time_password_at' => now()])->save();
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
            SecondFactor::log('password.reset', $user, ['target' => $user->id], $request->user() instanceof User ? $request->user() : null);
        });

        return back()->with('success', 'Neues Passwort gesetzt.')->with('new_password', ['email' => $user->email, 'password' => $password]);
    }

    public function resetSecondFactor(Request $request, string $account): RedirectResponse
    {
        $user = $this->find($account);

        return $this->attempt(function () use ($request, $user) {
            $by = $request->user();
            if ($by instanceof User && $by->id === $user->id) {
                throw new InvalidArgumentException('Den eigenen zweiten Faktor setzt eine andere Person zurück.');
            }
            SecondFactor::reset($user, $by instanceof User ? $by : null);
        }, 'Zweiter Faktor zurückgesetzt.');
    }

    private function find(string $id): User
    {
        return User::query()->where('organization_id', Tenant::id())->where('id', $id)->firstOrFail();
    }

    private function assign(User $user, Role $role): void
    {
        $before = $user->roleNames();
        DB::table('user_roles')->where('user_id', $user->id)->delete();
        foreach ($role->withIncluded() as $name) {
            DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => $name, 'created_at' => now(), 'created_by_id' => auth()->id()]);
        }
        $after = $user->roleNames();
        if ($before !== $after) {
            DataChanges::write('user_roles', $user->id, 'updated', ['role' => ['old' => implode(', ', $before), 'new' => implode(', ', $after)]], $user->organization_id);
        }
    }
}
