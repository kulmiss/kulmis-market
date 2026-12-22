<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\Activity;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Category::query()->withCount('products')->orderBy('position')->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $category = Category::query()->create($this->validated($request));
        Activity::log('category.created', $category);

        return response()->json(['data' => $category], 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $category->update($this->validated($request, $category));
        Activity::log('category.updated', $category);

        return response()->json(['data' => $category]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'alpha_dash', 'max:140', Rule::unique('categories', 'slug')->ignore($category?->id)],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id', Rule::notIn([$category?->id])],
            'description' => ['nullable', 'string', 'max:5000'],
            'position' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);
        // A name used before (or in Amharic) still gets its own address, never a crash on a duplicate.
        // An empty link box makes the link from the name, as before (the category itself doesn't count as taken).
        $data['slug'] ??= Slug::unique(Slug::from($data['name'], 'category'),
            fn (string $s) => Category::query()->where('slug', $s)->when($category, fn ($q, $c) => $q->whereKeyNot($c->id))->exists());

        return $data;
    }
}
