<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        return view('home', [
            // Categorías principales visibles
            'categories' => Category::whereNull('parent_id')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),

            // Productos destacados visibles
            'featured' => Product::where('is_active', true)
                ->where('is_featured', true)
                ->whereHas('category', fn ($query) => $query->where('is_active', true))
                ->with(['category', 'images'])
                ->orderBy('name')
                ->limit(8)
                ->get(),
        ]);
    }
}