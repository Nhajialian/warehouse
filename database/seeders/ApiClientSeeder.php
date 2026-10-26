<?php

namespace Database\Seeders;

use App\Models\ApiClient;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ApiClientSeeder extends Seeder
{
    public function run(): void
    {
        // اگر فروشگاه قبلاً ساخته شده، توکنش را عوض نمی‌کنیم (وگرنه توکن قبلی از کار می‌افتد)
        if (ApiClient::where('name', 'online-store')->exists()) {
            $this->command?->info('مشتری API «online-store» از قبل وجود دارد؛ توکن تغییر نکرد.');
            return;
        }

        // توکن تصادفی ۶۴ کاراکتری. فقط هش آن ذخیره می‌شود و خود توکن هیچ‌جا ذخیره نمی‌شود.
        $plainToken = Str::random(64);

        ApiClient::create([
            'name' => 'online-store',
            'token_hash' => hash('sha256', $plainToken),
            'webhook_url' => null,   // آدرس API فروشگاه؛ بعداً که مشخص شد پر می‌شود
            'webhook_token' => null,
            'is_active' => true,
        ]);

        // فقط همین یک بار نمایش داده می‌شود؛ باید آن را جایی امن یادداشت کنید
        $this->command?->warn('توکن API فروشگاه (فقط همین یک بار نمایش داده می‌شود):');
        $this->command?->line($plainToken);
    }
}