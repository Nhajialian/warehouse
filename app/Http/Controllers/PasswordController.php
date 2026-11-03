<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    // نمایش فرم تغییر رمز عبور
    public function edit()
    {
        return view('auth.password');
    }

    // ذخیره رمز جدید کاربر واردشده
    public function update(Request $request)
    {
        $validated = $request->validate([
            // قانون current_password خود لاراول: رمز فعلی را با هش ذخیره‌شده‌ی همین کاربر مقایسه می‌کند
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)],
        ], [
            'current_password.required' => 'رمز عبور فعلی را وارد کنید.',
            'current_password.current_password' => 'رمز عبور فعلی درست نیست.',
            'password.required' => 'رمز عبور جدید را وارد کنید.',
            'password.confirmed' => 'تکرار رمز عبور جدید با خودش یکی نیست.',
            'password.different' => 'رمز جدید باید با رمز فعلی فرق داشته باشد.',
            'password.min' => 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.',
        ]);

        // رمز به‌صورت خودکار هش می‌شود، چون در مدل User برای password نوع 'hashed' تعریف شده است
        $request->user()->update(['password' => $validated['password']]);

        return redirect()->route('password.edit')->with('success', 'رمز عبور با موفقیت تغییر کرد.');
    }
}