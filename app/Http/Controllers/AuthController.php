<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // is_active => true یعنی فقط کاربر فعال می‌تواند وارد شود
        if (Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            $request->session()->regenerate();   // شناسه نشست نو (امنیتی)
            return redirect()->intended(route('dashboard'));
        }

        // پیام عمدی مبهم است تا معلوم نشود ایمیل وجود دارد یا حساب غیرفعال است
        return back()
            ->withErrors(['email' => 'ایمیل یا رمز عبور نادرست است، یا حساب غیرفعال است.'])
            ->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}