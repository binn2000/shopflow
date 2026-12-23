<?php

namespace App\Http\Controllers\Web\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Storefront\Catalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShopController extends Controller
{
    public function __construct(private readonly Catalog $catalog) {}

    public function index(Request $request): View
    {
        $store = $this->store($request);
        $term = mb_substr((string) $request->query('q', ''), 0, 100);
        $category = (int) $request->query('category', '0');

        $products = $this->catalog->products($store)
            ->search($term)
            ->when($category > 0, fn ($q) => $q->where('category_id', $category))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        // Sold out = no option left to order, counting goods held for other web orders.
        $variants = $products->getCollection()->flatMap(fn (Product $p) => $p->variants->each->setRelation('product', $p));
        $left = $this->catalog->available($store, $variants);
        $soldOut = $products->getCollection()
            ->filter(fn (Product $p) => $p->variants->every(fn ($v) => $left[$v->id] === 0))
            ->modelKeys();

        return view('web.shop.index', [
            'products' => $products,
            'soldOut' => $soldOut,
            'categories' => Category::query()->where('company_id', $store->company_id)->where('is_active', true)->orderBy('name')->get(),
            'term' => $term,
            'category' => $category,
        ]);
    }

    public function show(Request $request, int $product): View
    {
        $store = $this->store($request);
        $found = $this->find($store, $product);

        return view('web.shop.show', [
            'product' => $found,
            'available' => $this->catalog->available($store, $found->variants->each->setRelation('product', $found)),
        ]);
    }

    /** Pictures are stored privately; only those of products on sale are served. */
    public function image(Request $request, int $product): StreamedResponse
    {
        $path = $this->find($this->store($request), $product)->image_path;
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: ['Cache-Control' => 'public, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function find(Store $store, int $id): Product
    {
        return $this->catalog->products($store)->findOrFail($id);
    }

    private function store(Request $request): Store
    {
        /** @var Store $store */
        $store = $request->attributes->get('shop');

        return $store;
    }
}
