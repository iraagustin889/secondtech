@extends('layouts.admin')

@section('title', 'Kelola Kategori')
@section('heading', 'Kelola Kategori')

@section('content')
<div class="max-w-4xl">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold">Kelola Kategori</h2>
            <p class="mt-1 text-sm text-gray-600">Tambah dan atur kategori produk marketplace.</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="rounded border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
            ← Kembali ke Dashboard
        </a>
    </div>

    {{-- Pesan sukses setelah tambah/ubah status --}}
    @if (session('success'))
        <div class="mb-4 p-3 rounded bg-green-100 text-green-800">
            {{ session('success') }}
        </div>
    @endif

    {{-- Pesan error validasi --}}
    @if ($errors->any())
        <div class="mb-4 p-3 rounded bg-red-100 text-red-800">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    {{-- Form tambah kategori --}}
    <form method="POST" action="{{ route('admin.categories.store') }}" class="flex gap-2 mb-6">
        @csrf
        <input type="text" name="name" value="{{ old('name') }}"
               placeholder="Nama kategori baru"
               class="flex-1 border rounded px-3 py-2 bg-white">
        <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Tambah
        </button>
    </form>

    {{-- Tabel daftar kategori --}}
    <div class="overflow-x-auto rounded-lg border bg-white shadow-sm">
        <table class="w-full text-left">
            <thead class="bg-gray-100">
                <tr>
                    <th class="p-3">Nama</th>
                    <th class="p-3">Jumlah Produk</th>
                    <th class="p-3">Status</th>
                    <th class="p-3">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($categories as $category)
                    <tr class="border-t">
                        <td class="p-3">{{ $category->name }}</td>
                        <td class="p-3">{{ $category->products_count }}</td>
                        <td class="p-3">
                            @if ($category->is_active)
                                <span class="text-green-700">Aktif</span>
                            @else
                                <span class="text-red-700">Nonaktif</span>
                            @endif
                        </td>
                        <td class="p-3">
                            {{-- Form kecil untuk ubah status (pakai PATCH) --}}
                            <form method="POST" action="{{ route('admin.categories.toggle', $category) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="text-blue-600 underline">
                                    {{ $category->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="p-6 text-center text-gray-500">Belum ada kategori.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
