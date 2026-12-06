<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use App\Models\Category;

/**
 * فهرست دسته‌بندی‌ها برای اپ (فقط خواندن).
 */
class CategoryController extends Controller
{
    /** GET /api/v1/app/categories */
    public function index()
    {
        $categories = Category::withCount('products')->orderBy('name')->get();

        return response()->json(['success' => true, 'data' => $categories->map(fn (Category $c) => [
            'id' => $c->id,
            'name' => $c->name,
            'is_active' => (bool) $c->is_active,
            'products_count' => $c->products_count,
        ])->values()]);
    }
}
