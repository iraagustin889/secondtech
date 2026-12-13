@extends('layouts.app')

@section('title', 'Pesanan '.$order->order_number)

@section('content')
    @php
        $viewerIsBuyer = auth()->id() === $order->buyer_id;
        $viewerIsSeller = $order->orderItems->contains(fn ($item) => $item->product?->user_id === auth()->id());
        $viewerIsAdmin = auth()->user()->isAdmin();
        $paymentMethodLabel = $order->payment?->methodLabel() ?? '-';
        $orderStatusLabel = match ($order->status->value) {
            'pending_payment' => 'Menunggu pembayaran QRIS',
            'paid' => $order->shipping_method?->value === 'expedition' ? 'QRIS dibayar — menunggu penjual memproses' : 'QRIS dibayar — tunggu jadwal pertemuan',
            'cod_requested' => 'Menunggu jadwal COD',
            'cod_agreed' => 'Jadwal serah-terima disepakati',
            'completed' => 'Transaksi selesai',
            default => str_replace('_', ' ', $order->status->value),
        };
    @endphp

    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div><p class="text-sm text-gray-500">Pesanan</p><h1 class="text-2xl font-bold">{{ $order->order_number ?? '#'.$order->id }}</h1><p class="mt-1 text-gray-600">Dibuat {{ $order->created_at->format('d M Y H:i') }}</p></div>
        <span class="rounded-full bg-blue-50 px-3 py-1 text-sm font-medium text-blue-800">{{ $orderStatusLabel }}</span>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="space-y-6 lg:col-span-2">
            <div class="rounded-xl border bg-white p-5">
                <h2 class="font-bold">Produk</h2>
                @foreach ($order->orderItems as $item)
                    <div class="mt-4 flex justify-between gap-4 border-t pt-4"><div><p class="font-medium">{{ $item->product?->name ?? 'Produk tidak tersedia' }}</p><p class="text-sm text-gray-600">{{ $item->qty }} × Rp {{ number_format($item->price_snapshot, 0, ',', '.') }}</p></div><p class="font-semibold">Rp {{ number_format($item->qty * $item->price_snapshot, 0, ',', '.') }}</p></div>
                @endforeach
            </div>

            <div class="rounded-xl border bg-white p-5">
                <h2 class="font-bold">Serah-terima barang</h2>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Metode</dt><dd class="font-medium">{{ $order->shipping_method?->value === 'cod' ? 'Bertemu langsung' : 'Ekspedisi' }}</dd></div>
                    <div><dt class="text-gray-500">Status</dt><dd class="font-medium">{{ str_replace('_', ' ', $order->shipping?->status->value ?? '-') }}</dd></div>
                    @if ($order->shipping?->method->value === 'expedition')
                        <div><dt class="text-gray-500">Layanan</dt><dd class="font-medium">{{ strtoupper($order->shipping->courier ?? '-') }} {{ $order->shipping->service }}</dd></div>
                        <div><dt class="text-gray-500">Resi</dt><dd class="font-medium">{{ $order->shipping->resi ?? 'Belum diinput penjual' }}</dd></div>
                        @if ($order->shipping?->resi)<div class="sm:col-span-2"><a class="text-blue-700 underline" href="{{ route('orders.tracking', $order) }}">Lacak pengiriman</a></div>@endif
                    @else
                        <div><dt class="text-gray-500">Lokasi serah-terima</dt><dd class="font-medium">{{ $order->shipping?->cod_location ?? 'Menunggu jadwal dari penjual' }}</dd></div>
                        <div><dt class="text-gray-500">Waktu pertemuan</dt><dd class="font-medium">{{ $order->shipping?->cod_meeting_at?->format('d M Y H:i') ?? '-' }}</dd></div>
                    @endif
                </dl>
                @if ($viewerIsBuyer || ($viewerIsSeller && $order->shipping_method?->value === 'expedition'))
                    <div class="mt-5 border-t pt-4"><p class="text-sm font-medium">Tujuan</p><p class="mt-1 text-sm text-gray-700">{{ $order->recipient_name }} · {{ $order->recipient_phone }}<br>{{ $order->recipient_address }}<br>{{ $order->recipient_location }}</p></div>
                @endif
            </div>
        </section>

        <aside class="space-y-6">
            @if ($viewerIsBuyer || $viewerIsSeller)
                <form method="POST" action="{{ route('chats.start.order', $order) }}">
                    @csrf
                    <button class="w-full rounded border border-blue-600 px-4 py-2 font-medium text-blue-700 hover:bg-blue-50">
                        {{ $viewerIsBuyer ? 'Chat penjual' : 'Chat pembeli' }}
                    </button>
                </form>
            @endif

            <section class="rounded-xl border bg-white p-5">
                <h2 class="font-bold">Rincian pembayaran</h2>
                <dl class="mt-4 space-y-2 text-sm"><div class="flex justify-between"><dt>Subtotal</dt><dd>Rp {{ number_format($order->subtotal, 0, ',', '.') }}</dd></div><div class="flex justify-between"><dt>Biaya pengiriman</dt><dd>Rp {{ number_format($order->shipping_cost, 0, ',', '.') }}</dd></div><div class="flex justify-between"><dt>Biaya layanan</dt><dd>Rp {{ number_format($order->service_fee, 0, ',', '.') }}</dd></div><div class="flex justify-between border-t pt-2 text-base font-bold"><dt>Total</dt><dd>Rp {{ number_format($order->total, 0, ',', '.') }}</dd></div></dl>
                <p class="mt-4 text-sm text-gray-600">{{ $order->payment?->method === 'cod' ? 'COD — dibayar tunai langsung saat bertemu, tanpa biaya layanan.' : 'QRIS Universal · Status: '.str_replace('_', ' ', $order->payment?->status->value ?? '-') }}</p>
                @if ($order->payment?->gateway === 'local_demo')
                    <p class="mt-2 rounded bg-violet-50 p-2 text-sm text-violet-800">Pembayaran demo lokal. Tidak ada uang yang dibayarkan atau ditahan.</p>
                @elseif ($order->payment?->status?->value === 'paid' && ! $order->payment?->released_at)
                    <p class="mt-2 rounded bg-blue-50 p-2 text-sm text-blue-800">Dana ditahan aman oleh rekber lokal sampai pembeli mengonfirmasi pesanan selesai.</p>
                @elseif ($order->payment?->released_at && $order->payment?->method === 'cod')
                    <p class="mt-2 rounded bg-green-50 p-2 text-sm text-green-800">Transaksi COD telah selesai dan pembayaran dilakukan langsung kepada penjual.</p>
                @elseif ($order->payment?->released_at)
                    <p class="mt-2 rounded bg-green-50 p-2 text-sm text-green-800">Transaksi selesai dan dana telah dilepas kepada penjual.</p>
                @elseif ($order->payment?->status?->value === 'refunded')
                    <p class="mt-2 rounded bg-amber-50 p-2 text-sm text-amber-800">Dana telah dikembalikan melalui alur pengembalian lokal.</p>
                @endif
                @if ($order->payment?->failure_reason)
                    <p class="mt-2 rounded bg-red-50 p-2 text-sm text-red-700">Keterangan pembayaran: {{ $order->payment->failure_reason }}</p>
                @endif
            </section>

            @if ($viewerIsBuyer && $order->status->value === 'pending_payment' && $order->payment?->method === 'qris' && $canCompleteDemoPayment && blank($order->payment?->gateway))
                <section class="rounded-xl border border-violet-200 bg-violet-50 p-5 text-center">
                    <h2 class="font-bold text-violet-900">QRIS demo lokal</h2>
                    <p class="mt-2 text-sm text-violet-800">Ilustrasi untuk presentasi. Tidak dapat dipindai atau digunakan untuk membayar.</p>
                    <svg class="mx-auto mt-4 h-40 w-40 rounded-lg bg-white p-3" viewBox="0 0 100 100" role="img" aria-label="Ilustrasi kode QR demo, tidak dapat dipindai">
                        <rect width="100" height="100" fill="white"/>
                        <path fill="#172033" fill-rule="evenodd" d="M2 2h28v28H2zm5 5v18h18V7zm5 5h8v8h-8z M70 2h28v28H70zm5 5v18h18V7zm5 5h8v8h-8z M2 70h28v28H2zm5 5v18h18V75zm5 5h8v8h-8z M36 4h8v8h-8zm12 0h8v16h-8zm12 8h6v12h-6z M35 24h9v10h-9zm14 1h10v8H49zm15 6h7v9h-7z M3 36h11v8H3zm16 0h9v12h-9zm14 3h8v7h-8zm13-1h13v9H46zm18 7h10v10H64zm14-9h18v8H78z M3 49h10v10H3zm17 5h11v10H20zm15-3h8v14h-8zm12 2h12v8H47zm31-3h8v13h-8zm12 0h7v8h-7z M35 70h10v9H35zm15-3h8v10h-8zm13-6h10v14H63zm15 8h18v8H78z M35 85h8v12h-8zm14-3h13v7H49zm0 12h8v4h-8zm15-13h8v16h-8zm13 2h8v8h-8zm12-1h8v16h-8z"/>
                        <rect x="20" y="41" width="60" height="18" rx="3" fill="white"/><text x="50" y="53" text-anchor="middle" font-size="12" font-weight="bold" fill="#b91c1c">DEMO</text>
                    </svg>
                    <p class="mt-3 font-bold text-violet-900">Rp {{ number_format($order->total, 0, ',', '.') }}</p>
                    <form method="POST" action="{{ route('orders.payment.demo-complete', $order) }}" class="mt-3">
                        @csrf
                        <button class="w-full rounded bg-violet-700 px-4 py-2 font-medium text-white hover:bg-violet-800">Simulasikan pembayaran berhasil</button>
                    </form>
                    <p class="mt-2 text-xs text-violet-800">Klik tombol untuk melanjutkan audit. Tidak ada uang yang diproses.</p>
                </section>
            @elseif ($viewerIsBuyer && $order->status->value === 'pending_payment' && $order->payment?->method !== 'cod' && $midtransConfigured)
                <section class="rounded-xl border border-blue-200 bg-white p-5">
                    <h2 class="font-bold">Bayar dengan QRIS Universal</h2>
                    <p class="mt-2 text-sm text-gray-600">Lanjutkan ke QRIS. Status pembayaran hanya berubah setelah notifikasi pembayaran tervalidasi.</p>
                    <form method="POST" action="{{ route('orders.payment.gateway', $order) }}" class="mt-3">
                        @csrf
                        <button class="w-full rounded bg-blue-600 px-4 py-2 font-medium text-white">{{ $order->payment?->gateway_redirect_url ? 'Lanjutkan pembayaran QRIS' : 'Tampilkan QRIS' }}</button>
                    </form>
                    @if ($order->payment?->gateway === 'midtrans' && $order->payment?->gateway_order_id)
                        <form method="POST" action="{{ route('orders.payment.sync', $order) }}" class="mt-2">
                            @csrf
                            <button class="w-full rounded border border-blue-600 px-4 py-2 text-sm font-medium text-blue-700 hover:bg-blue-50">Saya sudah bayar — cek status Midtrans</button>
                        </form>
                        <form method="POST" action="{{ route('orders.payment.gateway.restart', $order) }}" class="mt-2">
                            @csrf
                            <button class="w-full rounded border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Buat QRIS baru</button>
                        </form>
                        <p class="mt-2 text-xs text-gray-500">Gunakan setelah menyelesaikan QRIS Sandbox. Ini mengecek Midtrans langsung bila webhook localhost belum tersedia.</p>
                    @endif
                </section>
            @elseif ($viewerIsBuyer && $order->status->value === 'pending_payment' && $order->payment?->method === 'qris')
                <section class="rounded-xl border border-amber-200 bg-amber-50 p-5">
                    <h2 class="font-bold text-amber-900">QRIS belum diaktifkan</h2>
                    <p class="mt-2 text-sm text-amber-800">Admin perlu mengisi MIDTRANS_SERVER_KEY di file .env untuk membuat QRIS resmi. Pembayaran tidak akan diproses sebagai simulasi.</p>
                </section>
            @endif

            @if ($viewerIsBuyer && $order->status->value === 'pending_payment' && $order->payment?->method === 'qris' && $canCompleteDemoPayment && filled($order->payment?->gateway))
                <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">Pesanan ini sudah memiliki transaksi gateway. Buat pesanan baru untuk menggunakan QRIS demo.</p>
            @endif

            @if ($viewerIsAdmin && $order->status->value === 'pending_payment' && $order->payment?->status->value === 'submitted')
                <form method="POST" action="{{ route('admin.orders.payment.confirm', $order) }}">@csrf<button class="w-full rounded bg-green-600 px-4 py-2 font-medium text-white">Konfirmasi pembayaran</button></form>
            @endif

            @if ($viewerIsBuyer && in_array($order->status->value, ['pending_payment', 'cod_requested', 'paid'], true))
                <section class="rounded-xl border border-red-200 bg-white p-5">
                    <h2 class="font-bold text-red-800">Batalkan pesanan</h2>
                    <p class="mt-1 text-sm text-gray-600">Pesanan hanya bisa dibatalkan sebelum penjual mulai memprosesnya. Bila sudah dibayar, dana lokal dikembalikan otomatis.</p>
                    <form method="POST" action="{{ route('orders.cancel', $order) }}" class="mt-3 space-y-3">@csrf
                        <select name="reason" class="w-full rounded border border-red-200 px-3 py-2 text-sm" required><option value="">Pilih alasan pembatalan</option><option>Berubah pikiran</option><option>Alamat atau data penerima salah</option><option>Ingin mengganti metode pembayaran</option><option>Penjual tidak merespons</option><option>Lainnya</option></select>
                        <textarea name="note" rows="2" class="w-full rounded border border-red-200 px-3 py-2 text-sm" placeholder="Catatan tambahan (opsional)"></textarea>
                        <button class="w-full rounded border border-red-300 px-4 py-2 font-medium text-red-700 hover:bg-red-50">Batalkan pesanan</button>
                    </form>
                </section>
            @endif

            @if ($order->status->value === 'cancelled')
                <section class="rounded-xl border border-slate-200 bg-white p-5 text-sm"><h2 class="font-bold">Pesanan dibatalkan</h2><p class="mt-2 text-slate-600">Alasan: {{ $order->cancellation_reason ?? '-' }}</p>@if($order->cancellation_note)<p class="mt-1 text-slate-600">Catatan: {{ $order->cancellation_note }}</p>@endif</section>
            @endif

            @if ($viewerIsSeller && $order->status->value === 'paid' && $order->shipping_method?->value !== 'cod')
                <form method="POST" action="{{ route('seller.orders.process', $order) }}">@csrf<button class="w-full rounded bg-blue-600 px-4 py-2 font-medium text-white">Proses pesanan</button></form>
            @endif

            @if ($viewerIsSeller && $order->status->value === 'processing' && $order->shipping_method?->value === 'expedition')
                <section class="rounded-xl border bg-white p-5"><h2 class="font-bold">Masukkan nomor resi</h2><form method="POST" action="{{ route('seller.orders.ship', $order) }}" class="mt-3 space-y-3">@csrf<input name="resi" class="w-full rounded border px-3 py-2" placeholder="Nomor resi" required><button class="w-full rounded bg-blue-600 px-4 py-2 font-medium text-white">Tandai dikirim</button></form></section>
            @endif

            @if ($viewerIsSeller && in_array($order->status->value, ['cod_requested', 'paid'], true) && $order->shipping_method?->value === 'cod')
                <section class="rounded-xl border bg-white p-5"><h2 class="font-bold">Atur jadwal serah-terima</h2><p class="mt-1 text-sm text-gray-600">Sepakati lokasi aman dan waktu pertemuan dengan pembeli lewat chat.</p><form method="POST" action="{{ route('seller.orders.cod.agree', $order) }}" class="mt-3 space-y-3">@csrf<textarea name="cod_location" class="w-full rounded border px-3 py-2" placeholder="Lokasi serah-terima" required></textarea><input type="datetime-local" name="cod_meeting_at" class="w-full rounded border px-3 py-2" required><button class="w-full rounded bg-blue-600 px-4 py-2 font-medium text-white">Simpan jadwal</button></form></section>
            @endif

            @if ($order->status->value === 'cod_agreed' && $viewerIsBuyer)
                <form method="POST" action="{{ route('orders.cod.confirm', $order) }}">@csrf<button class="w-full rounded bg-green-600 px-4 py-2 font-medium text-white">{{ $order->payment?->method === 'cod' ? 'Saya sudah menerima & membayar tunai' : 'Saya sudah menerima barang' }}</button></form>
            @endif
            @if ($order->status->value === 'cod_agreed' && $viewerIsSeller)
                <form method="POST" action="{{ route('seller.orders.cod.confirm', $order) }}">@csrf<button class="w-full rounded bg-green-600 px-4 py-2 font-medium text-white">Konfirmasi serah-terima barang</button></form>
            @endif
            @if ($viewerIsBuyer && in_array($order->status->value, ['shipped', 'received'], true))
                <form method="POST" action="{{ route('orders.received', $order) }}">
                    @csrf
                    <button class="w-full rounded bg-green-600 px-4 py-2 font-medium text-white">Barang sudah saya terima</button>
                </form>
            @endif
            @if ($viewerIsBuyer && $order->payment?->method === 'qris' && $order->payment?->status?->value === 'paid' && in_array($order->status->value, ['paid', 'processing', 'cod_agreed', 'shipped', 'received'], true) && ! $order->refundRequest)
                <section class="rounded-xl border border-amber-200 bg-amber-50 p-5">
                    <h2 class="font-bold text-amber-900">Ajukan pengembalian</h2>
                    <p class="mt-1 text-sm text-amber-800">Laporkan masalah sebelum atau sesudah serah-terima. Dana QRIS tetap ditahan selama admin memeriksa pengajuan.</p>
                    <form method="POST" action="{{ route('orders.refund-requests.store', $order) }}" enctype="multipart/form-data" class="mt-3 space-y-3">@csrf
                        <select name="reason" class="w-full rounded border border-amber-200 px-3 py-2 text-sm" required><option value="">Pilih alasan</option><option>Barang tidak sesuai</option><option>Barang rusak</option><option>Barang tidak sampai</option><option>Lainnya</option></select>
                        <textarea name="description" rows="3" class="w-full rounded border border-amber-200 px-3 py-2 text-sm" placeholder="Jelaskan masalah minimal 10 karakter" required></textarea>
                        <div><label class="mb-1 block text-xs font-semibold text-amber-900">Foto bukti (opsional, maksimal 5 MB)</label><input type="file" name="evidence" accept="image/jpeg,image/png,image/webp" class="block w-full text-xs text-amber-900">@error('evidence')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror</div>
                        <button class="w-full rounded bg-amber-600 px-4 py-2 font-medium text-white hover:bg-amber-700">Kirim pengajuan</button>
                    </form>
                </section>
            @endif
            @if ($order->refundRequest)
                <section class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm"><h2 class="font-bold text-amber-900">Pengajuan pengembalian</h2><p class="mt-2 font-medium">{{ $order->refundRequest->reason }} · {{ str_replace('_', ' ', $order->refundRequest->status->value) }}</p><p class="mt-1 whitespace-pre-line text-amber-900">{{ $order->refundRequest->description }}</p>@if($order->refundRequest->evidence_path)<a class="mt-3 block text-sm font-medium text-amber-900 underline" href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($order->refundRequest->evidence_path) }}" target="_blank" rel="noopener">Lihat foto bukti</a>@endif @if($order->refundRequest->resolution_note)<p class="mt-2 text-amber-800">Catatan admin: {{ $order->refundRequest->resolution_note }}</p>@endif</section>
            @endif
            @if ($viewerIsBuyer && $order->status->value === 'completed')
            @if ($order->review)
            <section class="rounded-xl border bg-white p-5">
            <h2 class="font-bold">Ulasan Anda</h2>
            <p class="mt-2 text-yellow-500">{{ str_repeat('★', $order->review->rating) }}{{ str_repeat('☆', 5 - $order->review->rating) }}</p>
            <p class="mt-1 text-sm text-gray-700">{{ $order->review->comment ?: '-' }}</p>
            @if ($order->review->photo)
           <img src="{{ asset('storage/'.$order->review->photo) }}" alt="Foto ulasan" class="mt-2 max-h-48 rounded border">
           @endif
          </section>
    @else
        <section class="rounded-xl border bg-white p-5">
            <h2 class="font-bold">Beri ulasan</h2>
            <form method="POST" action="{{ route('orders.review.store', $order) }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                @csrf
                <div>
                    <label class="block text-sm">Rating</label>
                    <select name="rating" class="mt-1 w-full rounded border px-3 py-2" required>
                        <option value="">-- Pilih --</option>
                        @for ($i = 5; $i >= 1; $i--)
                            <option value="{{ $i }}" @selected(old('rating') == $i)>{{ $i }} {{ str_repeat('★', $i) }}</option>
                        @endfor
                    </select>
                    @error('rating')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm">Komentar (opsional)</label>
                    <textarea name="comment" rows="3" class="mt-1 w-full rounded border px-3 py-2">{{ old('comment') }}</textarea>
                    @error('comment')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                   <label class="block text-sm">Foto (opsional, maks 2 MB)</label>
                   <input type="file" name="photo" accept="image/*" class="mt-1 w-full rounded border px-3 py-2 text-sm">
                   @error('photo')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <button class="w-full rounded bg-blue-600 px-4 py-2 font-medium text-white">Kirim ulasan</button>
            </form>
        </section>
    @endif
@endif
            
        </aside>
    </div>
        <script>
        document.querySelectorAll('aside form').forEach(function (form) {
            form.addEventListener('submit', function () {
                const btn = form.querySelector('button:not([type="button"])');
                if (!btn) return;
                // tunda sedikit supaya data form tetap terkirim, lalu kunci tombolnya
                setTimeout(function () {
                    btn.disabled = true;
                    btn.classList.add('opacity-60', 'cursor-not-allowed');
                }, 0);
            });
        });

        // kalau pengguna menekan tombol Back, tombol dibuka lagi
        window.addEventListener('pageshow', function (e) {
            if (e.persisted) {
                document.querySelectorAll('aside form button').forEach(function (b) {
                    b.disabled = false;
                    b.classList.remove('opacity-60', 'cursor-not-allowed');
                });
            }
        });
    </script>
@endsection
