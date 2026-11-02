<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;

class CategoryController extends Controller
{
    /**
     * GET /api/v1/categories
     * همه دسته‌ها، فعال و غیرفعال (فروشگاه خودش دسته‌های غیرفعال را پنهان می‌کند).
     * تعداد دسته‌ها کم است، پس صفحه‌بندی لازم نیست.
     */
    public function index()
    {
        return response()->json([
            'success' => true,
            'data' => CategoryResource::collection(Category::orderBy('id')->get()),
        ]);
    }
}