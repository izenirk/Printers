<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\FilterProps;
use App\Support\PaginationPerPage;
use App\Support\SpaPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/** Раздел управления пользователями: доступен senior, изменение только роли. */
class UserManagementController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->isSenior(), 403);

        $query = User::query();

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('login', 'like', "%{$search}%");
            });
        }

        $filterRole = (string) $request->input('filter_role', '');
        if ($filterRole === 'senior') {
            $query->where('role', true);
        } elseif ($filterRole === 'employee') {
            $query->where('role', false);
        }

        $perPage = PaginationPerPage::resolve($request, 20);
        $users = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate($perPage)
            ->through(function (User $u) {
                return [
                    'id' => $u->id,
                    'full_name' => $u->full_name,
                    'login' => $u->login,
                    'is_senior' => (bool) $u->role,
                ];
            })
            ->withQueryString();

        return SpaPage::render('Users/Index', [
            'users' => $users,
            'filters' => FilterProps::strings($request, [
                'search',
                'filter_role',
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255', Rule::unique('users', 'login')],
            'last_name' => ['required', 'string', 'max:255'],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'role' => ['required', Rule::in(['0', '1', 0, 1, true, false])],
        ], [
            'login.required' => 'Укажите логин.',
            'login.unique' => 'Пользователь с таким логином уже существует.',
            'last_name.required' => 'Укажите фамилию.',
            'first_name.required' => 'Укажите имя.',
            'role.required' => 'Выберите роль.',
        ]);

        $isSenior = in_array($data['role'], ['1', 1, true], true);

        $user = User::create([
            'login' => trim($data['login']),
            'last_name' => trim($data['last_name']),
            'first_name' => trim($data['first_name']),
            'middle_name' => filled($data['middle_name'] ?? null) ? trim($data['middle_name']) : null,
            'role' => $isSenior ? 1 : 0,
        ]);

        try {
            activity()
                ->causedBy(auth()->user())
                ->performedOn($user)
                ->log('Добавлен сотрудник');
        } catch (\Throwable) {
        }

        return response()->json([
            'redirect' => route('users.index'),
            'flash' => ['success' => 'Сотрудник добавлен.'],
        ]);
    }

    public function updateRole(Request $request, User $user)
    {
        abort_unless($request->user()?->isSenior(), 403);

        $data = $request->validate([
            'role' => ['required', 'boolean'],
        ]);

        $user->update([
            'role' => (bool) $data['role'],
        ]);

        return redirect()
            ->route('users.index')
            ->with('success', 'Роль пользователя обновлена.');
    }
}

