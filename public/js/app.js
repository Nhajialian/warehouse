document.addEventListener('DOMContentLoaded', () => {
    // باز و بسته کردن منوی کناری در موبایل
    const sidebar = document.querySelector('.sidebar');
    const backdrop = document.querySelector('.sidebar-backdrop');
    const setSidebar = (open) => {
        sidebar?.classList.toggle('open', open);
        backdrop?.classList.toggle('show', open);
    };
    document.querySelectorAll('[data-sidebar-toggle]').forEach(btn =>
        btn.addEventListener('click', () => setSidebar(!sidebar.classList.contains('open'))));
    backdrop?.addEventListener('click', () => setSidebar(false));

    // نمایش و پنهان کردن رمز عبور: <button data-toggle-password="#id">
    document.querySelectorAll('[data-toggle-password]').forEach(btn => {
        btn.addEventListener('click', () => {
            const input = document.querySelector(btn.dataset.togglePassword);
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    });

    // تأیید قبل از عملیات حساس: <form data-confirm="مطمئنی؟">
    document.querySelectorAll('form[data-confirm]').forEach(form => {
        form.addEventListener('submit', (e) => {
            if (!confirm(form.dataset.confirm)) e.preventDefault();
        });
    });

    // جلوگیری از ثبت دوباره فرم با کلیک پشت‌سرهم (مهم برای عملیات موجودی)
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', () => {
            if (form.dataset.confirm) return;
            form.querySelectorAll('button[type=submit]').forEach(b => {
                setTimeout(() => { b.disabled = true; }, 0);
            });
        });
    });

    // بسته شدن خودکار پیام‌های موفقیت بعد از ۵ ثانیه
    document.querySelectorAll('[data-autodismiss]').forEach(el => {
        setTimeout(() => bootstrap.Alert.getOrCreateInstance(el).close(), 5000);
    });
});