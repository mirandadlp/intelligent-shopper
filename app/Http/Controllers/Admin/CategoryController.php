<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(): Response
    {
        $all = Category::withCount('products')->orderBy('sort_order')->orderBy('name')->get();
        $tree = $all->whereNull('parent_id')->values()->map(fn ($c) => $this->present($c) + [
            'children' => $all->where('parent_id', $c->id)->values()->map(fn ($s) => $this->present($s)),
        ]);

        return Inertia::render('Admin/Categories', [
            'tree' => $tree,
            'parents' => $all->whereNull('parent_id')->values()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name]),
        ]);
    }

    protected function present(Category $c): array
    {
        return ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug, 'icon' => $c->icon, 'parent_id' => $c->parent_id,
            'sort_order' => $c->sort_order, 'is_active' => $c->is_active, 'products_count' => $c->products_count];
    }

    protected function rules(?Category $category = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id', Rule::notIn(array_filter([$category?->id]))],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9\-]+$/'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'is_active' => ['boolean'],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules());
        $data['slug'] = $this->uniqueSlug($data['name'], $data['parent_id'] ?? null);
        Category::create($data + ['sort_order' => $data['sort_order'] ?? 0, 'is_active' => $data['is_active'] ?? true]);

        return back()->with('success', 'Category created.');
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate($this->rules($category));
        // Only two levels: a category with children cannot become a subcategory
        if (! empty($data['parent_id']) && $category->children()->exists()) {
            return back()->with('error', 'A category with subcategories cannot be moved under another category.');
        }
        if ($data['name'] !== $category->name) {
            $data['slug'] = $this->uniqueSlug($data['name'], $data['parent_id'] ?? null, $category->id);
        }
        $category->update($data + ['sort_order' => $data['sort_order'] ?? 0]);

        return back()->with('success', 'Category updated.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $ids = $category->selfAndDescendantIds();
        $affected = Product::whereIn('category_id', $ids)->count();
        // Products in a deleted category become uncategorized (categories.category_id is nullOnDelete)
        Product::whereIn('category_id', $ids)->update(['category_id' => null]);
        $category->delete();

        return back()->with('success', 'Category deleted.'.($affected ? " {$affected} product(s) are now uncategorized." : ''));
    }

    protected function uniqueSlug(string $name, ?int $parentId, ?int $ignoreId = null): string
    {
        $prefix = $parentId ? Category::find($parentId)?->name.' ' : '';
        $base = Str::slug($prefix.$name) ?: 'category';
        $slug = $base;
        $i = 2;
        while (Category::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
