<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    private const SORT_OPTIONS = ['nombre', 'precio-asc', 'precio-desc'];

    // Todos los productos
    public function index(Request $request): View
    {
        return $this->listing($request, null);
    }

    // Productos de una categoría (y de sus subcategorías activas)
    public function category(Request $request, string $slug): View
    {
        $category = Category::where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        return $this->listing($request, $category);
    }

    // Ficha de un producto. Si no es visible, 404.
    public function show(string $slug): View
    {
        $product = $this->visibleProducts()
            ->where('slug', $slug)
            ->with([
                'category',
                'images',
                'preparationTypes' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order'),
            ])
            ->firstOrFail();

        $related = $this->visibleProducts()
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->with(['category', 'images'])
            ->orderBy('name')
            ->limit(4)
            ->get();

        return view('catalog.show', [
            'product' => $product,
            'related' => $related,
        ]);
    }

    private function listing(Request $request, ?Category $category): View
    {
        $search = trim((string) $request->query('q', ''));

        $sort = (string) $request->query('orden', 'nombre');
        if (! in_array($sort, self::SORT_OPTIONS, true)) {
            $sort = 'nombre';
        }

        $query = $this->visibleProducts()->with(['category', 'images']);

        if ($category !== null) {
            $categoryIds = $category->children()
                ->where('is_active', true)
                ->pluck('id')
                ->push($category->id);

            $query->whereIn('category_id', $categoryIds);
        }

        if ($search !== '') {
            // Se escapan % y _ para que se busquen como texto normal
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search) . '%';

            $query->where(fn ($q) => $q
                ->where('name', 'ilike', $like)
                ->orWhere('short_description', 'ilike', $like));
        }

        // Precio con IVA = precio neto × (1 + IVA / 100)
        match ($sort) {
            'precio-asc' => $query->orderByRaw('price_net * (1 + vat_rate / 100) asc'),
            'precio-desc' => $query->orderByRaw('price_net * (1 + vat_rate / 100) desc'),
            default => $query->orderBy('name'),
        };

        $query->orderBy('id');

        return view('catalog.index', [
            'category' => $category,
            'products' => $query->paginate(12)->withQueryString(),
            'categories' => Category::whereNull('parent_id')
                ->where('is_active', true)
                ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('name')])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'search' => $search,
            'sort' => $sort,
        ]);
    }

    // Productos que se pueden ver en la web: activos, no borrados (lo hace el borrado lógico)
    // y de una categoría activa
    private function visibleProducts()
    {
        return Product::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true));
    }
}