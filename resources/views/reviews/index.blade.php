@extends('layouts.app')

@section('title', 'Ulasan Saya - SECONDTECH')

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('orders.index') }}" class="text-sm text-blue-700 hover:underline">← Pesanan Saya</a>
            <h1 class="mt-2 text-2xl font-bold">Ulasan Saya</h1>
            <p class="mt-1 text-gray-600">Lihat ulasan yang Anda tulis dan ulasan yang diterima dari pembeli.</p>
        </div>
        <a href="{{ route('catalog.index') }}" class="rounded border px-4 py-2 text-sm hover:bg-gray-50">Ke Beranda</a>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="rounded-xl border bg-white p-5">
            <div class="flex items-center justify-between gap-3">
                <div><h2 class="font-bold">Ulasan yang saya tulis</h2><p class="mt-1 text-sm text-gray-500">Penilaian Anda untuk produk yang dibeli.</p></div>
                <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">{{ $writtenReviews->total() }}</span>
            </div>
            <div class="mt-4 space-y-3">
                @forelse ($writtenReviews as $review)
                    <a href="{{ route('products.show', $review->product) }}" class="block rounded-lg border p-4 transition hover:border-blue-400 hover:bg-blue-50/30">
                        <div class="flex items-start justify-between gap-3"><div><p class="font-semibold">{{ $review->product?->name ?? 'Produk tidak tersedia' }}</p><p class="mt-1 text-sm text-gray-500">Penjual: {{ $review->seller?->name ?? '-' }}</p></div><span class="shrink-0 text-yellow-500">{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</span></div>
                        <p class="mt-3 text-sm text-gray-700">{{ $review->comment ?: 'Tanpa komentar.' }}</p>
                        <p class="mt-2 text-xs text-gray-400">{{ $review->created_at->translatedFormat('d M Y') }}</p>
                    </a>
                @empty
                    <p class="rounded-lg border border-dashed p-6 text-center text-sm text-gray-500">Belum ada ulasan yang Anda tulis. Ulasan tersedia setelah pesanan selesai.</p>
                @endforelse
            </div>
            <div class="mt-5">{{ $writtenReviews->links() }}</div>
        </section>

        <section class="rounded-xl border bg-white p-5">
            <div class="flex items-center justify-between gap-3">
                <div><h2 class="font-bold">Ulasan untuk saya</h2><p class="mt-1 text-sm text-gray-500">Penilaian pembeli atas produk yang Anda jual.</p></div>
                <span class="rounded-full bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700">{{ $receivedReviews->total() }}</span>
            </div>
            <div class="mt-4 space-y-3">
                @forelse ($receivedReviews as $review)
                    <a href="{{ route('products.show', $review->product) }}" class="block rounded-lg border p-4 transition hover:border-blue-400 hover:bg-blue-50/30">
                        <div class="flex items-start justify-between gap-3"><div><p class="font-semibold">{{ $review->product?->name ?? 'Produk tidak tersedia' }}</p><p class="mt-1 text-sm text-gray-500">Pembeli: {{ $review->buyer?->name ?? '-' }}</p></div><span class="shrink-0 text-yellow-500">{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</span></div>
                        <p class="mt-3 text-sm text-gray-700">{{ $review->comment ?: 'Tanpa komentar.' }}</p>
                        <p class="mt-2 text-xs text-gray-400">{{ $review->created_at->translatedFormat('d M Y') }}</p>
                    </a>
                @empty
                    <p class="rounded-lg border border-dashed p-6 text-center text-sm text-gray-500">Belum ada ulasan dari pembeli.</p>
                @endforelse
            </div>
            <div class="mt-5">{{ $receivedReviews->links() }}</div>
        </section>
    </div>
@endsection
