<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    // Daftar kondisi barang yang boleh dipilih (dipakai di form dan validasi)
    public const CONDITIONS = ['Seperti baru', 'Bekas baik', 'Bekas normal', 'Butuh perbaikan'];

    // Menampilkan daftar produk milik user yang sedang login
    public function index()
    {
        $products = auth()->user()
            ->products()
            ->with('category')
            ->latest()
            ->get();

        return view('seller.products.index', compact('products'));
    }

    // Menampilkan form tambah produk
    public function create()
    {
        return view('seller.products.create', [
            'categories' => $this->activeCategories(),
            'conditions' => self::CONDITIONS,
        ]);
    }

    // Menyimpan produk baru
    public function store(Request $request)
    {
        $data = $request->validate($this->rules(), $this->messages());

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('products', 'public');
        } else {
            unset($data['image']);
        }

        // Pemilik produk selalu user yang login (bukan dari input form)
        $data['user_id'] = auth()->id();

        $product = Product::create($data);
        $this->storeAdditionalImages($request, $product);

        return redirect()
            ->route('seller.products.index')
            ->with('success', 'Produk berhasil ditambahkan.');
    }

    // Menampilkan form edit produk
    public function edit(Product $product)
    {
        $this->authorizeOwner($product);
        $this->ensureEditable($product);

        // Kategori aktif, ditambah kategori produk ini sendiri
        // (supaya tetap muncul walaupun kategorinya sudah dinonaktifkan)
        $categories = Category::where('is_active', true)
            ->orWhere('id', $product->category_id)
            ->orderBy('name')
            ->get();

        return view('seller.products.edit', [
            'product' => $product,
            'categories' => $categories,
            'conditions' => self::CONDITIONS,
        ]);
    }

    // Menyimpan perubahan produk
    public function update(Request $request, Product $product)
    {
        // Cek pemilik DULU sebelum validasi
        $this->authorizeOwner($product);
        $this->ensureEditable($product);

        $rules = $this->rules();

        // Kalau kategori tidak diganti, jangan ditolak walau sudah nonaktif
        if ((int) $request->input('category_id') === $product->category_id) {
            $rules['category_id'] = ['required', Rule::exists('categories', 'id')];
        }

        $data = $request->validate($rules, $this->messages());

        if ($request->hasFile('image')) {
            // Hapus foto lama dari storage, lalu simpan yang baru
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $data['image'] = $request->file('image')->store('products', 'public');
        } else {
            unset($data['image']); // tidak upload foto baru, foto lama dipertahankan
        }

        // user_id tidak pernah diubah lewat form
        $product->update($data);
        $this->storeAdditionalImages($request, $product);

        return redirect()
            ->route('seller.products.index')
            ->with('success', 'Produk berhasil diperbarui.');
    }

    // Sembunyikan / tampilkan produk (tidak menghapus data)
    public function toggle(Product $product)
    {
        $this->authorizeOwner($product);
        $this->ensureEditable($product);

        $product->update([
            'status' => $product->status === 'active' ? 'hidden' : 'active',
        ]);

        return redirect()
            ->route('seller.products.index')
            ->with('success', $product->status === 'hidden'
                ? 'Produk disembunyikan.'
                : 'Produk ditampilkan kembali.');
    }

    // Hapus permanen, hanya kalau belum pernah dipesan
    public function destroy(Product $product)
    {
        $this->authorizeOwner($product);

        // order_items.product_id memakai restrictOnDelete,
        // jadi produk yang sudah pernah dipesan tidak boleh dihapus
        if ($product->orderItems()->exists()) {
            return redirect()
                ->route('seller.products.index')
                ->with('error', 'Produk sudah pernah dipesan dan tidak bisa dihapus. Gunakan Sembunyikan.');
        }

        $paths = $product->images()->pluck('path')->all();
        $paths[] = $product->image;

        $product->delete();

        // Hapus file foto setelah record berhasil dihapus
        $paths = array_values(array_unique(array_filter($paths)));
        if ($paths !== []) {
            Storage::disk('public')->delete($paths);
        }

        return redirect()
            ->route('seller.products.index')
            ->with('success', 'Produk berhasil dihapus.');
    }

    // Pagar kepemilikan: bukan pemilik = 403
    private function authorizeOwner(Product $product): void
    {
        abort_if($product->user_id !== auth()->id(), 403, 'Ini bukan produk Anda.');
    }

    private function ensureEditable(Product $product): void
    {
        abort_unless(in_array($product->status, ['active', 'hidden'], true), 422, 'Produk yang sudah dipesan tidak dapat diubah.');
    }

    private function activeCategories()
    {
        return Category::where('is_active', true)->orderBy('name')->get();
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'integer', 'min:1000'],
            'condition' => ['required', Rule::in(self::CONDITIONS)],
            'weight' => ['required', 'integer', 'min:1'],
            'location' => ['required', 'string', 'max:100'],
            'shipping_origin_id' => ['nullable', 'integer', 'min:1'],
            'stock' => ['required', 'integer', 'min:1'],

            'category_id' => [
                'required',
                Rule::exists('categories', 'id')->where('is_active', true),
            ],

            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    private function messages(): array
    {
        return [
            'name.required' => 'Nama produk wajib diisi.',
            'price.required' => 'Harga wajib diisi.',
            'price.integer' => 'Harga harus berupa angka bulat.',
            'price.min' => 'Harga minimal Rp 1.000.',
            'condition.required' => 'Kondisi wajib dipilih.',
            'condition.in' => 'Kondisi tidak valid.',
            'weight.required' => 'Berat wajib diisi.',
            'weight.min' => 'Berat minimal 1 gram.',
            'location.required' => 'Lokasi wajib diisi.',
            'stock.required' => 'Stok wajib diisi.',
            'stock.min' => 'Stok minimal 1.',
            'category_id.required' => 'Kategori wajib dipilih.',
            'category_id.exists' => 'Kategori tidak valid atau sudah nonaktif.',

            'image.image' => 'File harus berupa gambar.',
            'image.mimes' => 'Format foto harus jpg, jpeg, png, atau webp.',
            'image.max' => 'Ukuran foto maksimal 2 MB.',
            'images.max' => 'Maksimal unggah 5 foto produk.',
            'images.*.image' => 'Setiap file harus berupa gambar.',
            'images.*.mimes' => 'Format foto harus jpg, jpeg, png, atau webp.',
            'images.*.max' => 'Ukuran tiap foto maksimal 4 MB.',
        ];
    }

    private function storeAdditionalImages(Request $request, Product $product): void
    {
        $nextSortOrder = (int) $product->images()->max('sort_order') + 1;

        foreach ($request->file('images', []) as $file) {
            $path = $file->store('products', 'public');
            $product->images()->create([
                'path' => $path,
                'sort_order' => $nextSortOrder++,
            ]);

            if (blank($product->image)) {
                $product->update(['image' => $path]);
            }
        }
    }
}
