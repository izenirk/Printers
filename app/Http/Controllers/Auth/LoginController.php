<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\LdapUserImporter;
use App\Support\SpaPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Вход и выход: сессия/Sanctum, при необходимости синхронизация пользователя из LDAP. */
class LoginController extends Controller
{
    protected LdapUserImporter $ldapImporter;

    public function __construct(LdapUserImporter $ldapImporter)
    {
        $this->ldapImporter = $ldapImporter;
    }

    /**
     * JSON-страница авторизации (для SPA bootstrap).
     */
    public function showLoginForm(Request $request)
    {
        return SpaPage::render('Auth/Login');
    }

    /**
     * Обрабатывает попытку авторизации
     */
    public function login(Request $request)
    {
        $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
        ], [
            'login.required' => 'Поле логин обязательно для заполнения.',
            'password.required' => 'Поле пароль обязательно для заполнения.',
        ]);

        // Пытаемся синхронизировать пользователя из LDAP
        $user = $this->ldapImporter->syncUser($request->login, $request->password);

        if (! $user) {
            throw ValidationException::withMessages([
                'login' => ['Неверный логин, пароль или у вас нет доступа к системе.'],
            ]);
        }

        // Авторизуем пользователя
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        if ($request->expectsJson()) {
            $target = $request->session()->pull('url.intended', url('/dashboard'));

            return response()->json([
                'redirect' => $target,
                'flash' => ['success' => 'Добро пожаловать.'],
            ]);
        }

        return redirect()->intended(route('dashboard'))->with('success', 'Добро пожаловать.');
    }

    /**
     * Выход из системы
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json([
                'redirect' => url('/'),
                'flash' => ['success' => 'Вы вышли из системы.'],
            ]);
        }

        return redirect('/')->with('success', 'Вы вышли из системы.');
    }
}
