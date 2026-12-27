/* ظاهر پنل. قبل از رسم صفحه، رنگ انتخابی مرورگر را برگردان. */
(() => {
    'use strict';
    const root = document.documentElement;
    const key = 'warehouse.appearance';
    const system = window.matchMedia('(prefers-color-scheme: dark)');
    const themeColor = document.querySelector('meta[name="theme-color"]');
    let button;
    let preference;

    function apply() {
        const dark = preference ? preference === 'dark' : system.matches;
        root.dataset.bsTheme = dark ? 'dark' : 'light';
        themeColor?.setAttribute('content', dark ? '#101a29' : '#3151c3');
        if (button) {
            button.title = dark ? 'تغییر به حالت روشن' : 'تغییر به حالت تیره';
            button.setAttribute('aria-label', button.title);
        }
    }

    function readTheme() {
        try {
            const saved = localStorage.getItem(key);
            preference = ['light', 'dark'].includes(saved) ? saved : null;
        } catch { /* مرورگر ممکن است ذخیره‌سازی را مسدود کند. */ }
        apply();
    }
    readTheme();
    window.addEventListener('beforeprint', () => { root.dataset.bsTheme = 'light'; });
    window.addEventListener('afterprint', apply);
    system.addEventListener?.('change', apply);
    window.addEventListener('storage', e => {
        if (e.key === key || e.key === null) readTheme();
    });
    window.addEventListener('pageshow', e => { if (e.persisted) readTheme(); });

    // از همان نشان وضعیت سمت سرور استفاده می‌کنیم، بدون محاسبهٔ مجدد موجودی.
    function decorateList() {
        const page = document.body.dataset.page;
        const lists = ['products.index', 'stock.index', 'documents.index', 'reservations.index', 'movements.index'];
        if (!lists.includes(page)) return;
        const table = document.querySelector('.table-modern');
        const headers = table?.tHead?.rows[0]?.cells;
        if (!headers || !table.tBodies[0]) return;
        const fields = Array.from(headers, th => th.textContent.trim());
        const status = page === 'movements.index' ? 2 : fields.length - 2;
        for (const row of table.tBodies[0].rows) {
            if (row.cells.length !== fields.length) continue;
            const badge = row.cells[status].querySelector('.badge-soft');
            if (!badge) continue;
            const tone = badge.className.match(/\bbadge-(\w+)-soft\b/);
            if (!tone) continue;
            row.dataset.tone = tone[1];
            badge.classList.add('state-label');
            Array.from(row.cells).forEach((td, i) => { td.dataset.caption = fields[i]; });
        }
        table.classList.add('status-list');
    }

    document.addEventListener('DOMContentLoaded', () => {
        button = document.querySelector('[data-theme-switch]');
        if (button) {
            button.hidden = false;
            apply();
            let timer;
            button.addEventListener('click', () => {
                root.classList.add('theme-changing');
                preference = root.dataset.bsTheme === 'dark' ? 'light' : 'dark';
                apply();
                try { localStorage.setItem(key, preference); } catch { /* انتخاب برای این صفحه حفظ می‌شود. */ }
                clearTimeout(timer);
                timer = setTimeout(() => root.classList.remove('theme-changing'), 360);
            });
        }
        decorateList();
    });
})();
