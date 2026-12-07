<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Seller\ProductController as SellerProductController;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    /** @var array<string, array<int, string>> */
    private const NAVIGATION_GROUPS = [
        'mobile' => ['smartphone', 'tablet'],
        'components' => ['komponen-gpu', 'aksesoris'],
        'media' => ['audio-headphone', 'kamera'],
    ];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'category_slug' => ['nullable', 'string', 'max:100', 'exists:categories,slug'],
            'category_group' => ['nullable', 'string', 'in:mobile,components,media'],
            'min_price' => ['nullable', 'integer', 'min:0'],
            'max_price' => ['nullable', 'integer', 'min:0'],
            'condition' => ['nullable', 'string', 'max:50'],
            'location' => ['nullable', 'string', 'max:100'],
        ]);

        $products = Product::query()
            ->purchasable()
            ->with(['category', 'seller'])
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters): void {
                $query->where(function ($search) use ($filters): void {
                    $search->where('name', 'like', '%'.$filters['q'].'%')
                        ->orWhere('description', 'like', '%'.$filters['q'].'%');
                });
            })
            ->when(filled($filters['category'] ?? null), fn ($query) => $query->where('category_id', $filters['category']))
            ->when(filled($filters['category_slug'] ?? null), function ($query) use ($filters): void {
                $query->whereHas('category', fn ($category) => $category->where('slug', $filters['category_slug']));
            })
            ->when(filled($filters['category_group'] ?? null), function ($query) use ($filters): void {
                $query->whereHas('category', fn ($category) => $category->whereIn('slug', self::NAVIGATION_GROUPS[$filters['category_group']]));
            })
            ->when(filled($filters['min_price'] ?? null), fn ($query) => $query->where('price', '>=', $filters['min_price']))
            ->when(filled($filters['max_price'] ?? null), fn ($query) => $query->where('price', '<=', $filters['max_price']))
            ->when(filled($filters['condition'] ?? null), fn ($query) => $query->where('condition', $filters['condition']))
            ->when(filled($filters['location'] ?? null), fn ($query) => $query->where('location', 'like', '%'.$filters['location'].'%'))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('catalog.index', [
            'products' => $products,
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->get(),
            'conditions' => SellerProductController::CONDITIONS,
            'filters' => $filters,
        ]);
    }

    public function show(Product $product): View
    {
        $isOwner = auth()->check() && auth()->id() === $product->user_id;
        // Listing yang sudah terjual tetap dapat dibuka agar pembeli dapat
        // melihat riwayat transaksi dan ulasan produk. Produk reserved/hidden
        // tetap hanya dapat dilihat oleh pemiliknya.
        abort_unless(in_array($product->status, ['active', 'sold'], true) || $isOwner, 404);

        $product->load(['category', 'seller', 'images', 'reviews.buyer']);

        return view('catalog.show', [
            'product' => $product,
            'isOwner' => $isOwner,
            'reviewCount' => $product->reviews->count(),
            'avgRating' => round((float) $product->reviews->avg('rating'), 1),
            'sellerRating' => round((float) $product->seller?->reviewsReceived()->avg('rating'), 1),
            'sellerReviewCount' => $product->seller?->reviewsReceived()->count() ?? 0,
        ]);
    }
}
