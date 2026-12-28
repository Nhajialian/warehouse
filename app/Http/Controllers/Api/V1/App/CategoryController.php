<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\AppCategoryRequest;
use App\Models\Category;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $manager = $request->user()->role->name === 'warehouse_manager';
        $categories = Category::withCount('products')->orderBy('name')->get();

        return response()->json([
            'success' => true,
            'data' => $categories->map(fn (Category $c) => $this->data($c, $manager))->values(),
        ]);
    }

    public function store(AppCategoryRequest $request): JsonResponse
    {
        return $this->save($request->validated() + ['is_active' => true]);
    }

    public function update(AppCategoryRequest $request, string $category): JsonResponse
    {
        return $this->save($request->validated(), $category);
    }

    private function save(array $input, ?string $id = null): JsonResponse
    {
        try {
            $category = DB::transaction(function () use ($input, $id) {
                $category = $id === null ? new Category : Category::lockForUpdate()->findOrFail($id);
                $category->fill($input);

                // خود مدل، وضعیت کالاهای وابسته و رویدادهای همگام‌سازی را ثبت می‌کند.
                if ($category->isDirty()) {
                    $category->save();
                }

                return $category->loadCount('products');
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if (! isset($input['name']) || ! Category::where('name', $input['name'])
                ->when($id !== null, fn ($query) => $query->whereKeyNot($id))->exists()) {
                throw $e;
            }
            throw ValidationException::withMessages(['name' => 'دسته‌ای با این نام وجود دارد.']);
        }

        return response()->json(['success' => true, 'data' => $this->data($category, true)], $id === null ? 201 : 200);
    }

    private function data(Category $category, bool $manager): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'is_active' => (bool) $category->is_active,
            'products_count' => $category->products_count,
        ] + ($manager ? ['description' => $category->description] : []);
    }
}
