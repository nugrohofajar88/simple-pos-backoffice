<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\Setting;
use App\Support\OrderCreationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Endpoint PUBLIK (tanpa auth:sanctum) khusus utk situs self-order pelanggan
 * (pesenkopi) - jangan taruh apa pun di sini yg butuh hak admin. Dibatasi
 * throttle ketat di routes/api.php krn siapa saja bisa akses tanpa token.
 */
class PublicOrderController extends Controller
{
    public function __construct(private readonly OrderCreationService $orders)
    {
    }

    /** Menu aktif, nested (kategori->produk->modifier). cost_price SENGAJA tidak diikutkan (data internal). */
    public function menu(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->with(['products' => fn ($q) => $q->where('is_active', true)
                ->orderBy('sort_order')
                ->with(['modifierGroups' => fn ($q2) => $q2->orderBy('sort_order')->with([
                    'options' => fn ($q3) => $q3->orderBy('sort_order'),
                ])])])
            ->get();

        return response()->json([
            'data' => [
                'categories' => $categories->map(fn (Category $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'products' => $c->products->map(fn (Product $p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'basePrice' => (int) $p->base_price,
                        'imageUrl' => $p->image_url,
                        'modifierGroups' => $p->modifierGroups->map(fn (ModifierGroup $g) => [
                            'id' => $g->id,
                            'name' => $g->name,
                            'selectionType' => $g->selection_type,
                            'isRequired' => (bool) $g->is_required,
                            'options' => $g->options->map(fn (ModifierOption $o) => [
                                'id' => $o->id,
                                'name' => $o->name,
                                'priceDelta' => (int) $o->price_delta,
                                'isDefault' => (bool) $o->is_default,
                            ]),
                        ]),
                    ]),
                ]),
            ],
        ]);
    }

    /**
     * Order tamu (self-order) TIDAK pernah disimpan ke DB - cuma dihitung
     * (harga/modifier divalidasi dari data server, bukan dipercaya dari client),
     * lalu diformat jadi pesan WA siap-kirim (link wa.me). Customer sendiri yang
     * kirim ke admin dari WA-nya, lalu admin nego langsung via chat (alamat,
     * shareloc, jumlah, validasi bukan iseng) - order BARU masuk sistem kalau
     * admin input manual lewat app, sama persis kayak order kasir biasa.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]+$/'],
            'fulfillment_method' => ['required', 'string', 'in:pickup,delivery'],
            'delivery_address' => ['required_if:fulfillment_method,delivery', 'nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['required', 'integer', Rule::exists('products', 'id')->where('is_active', true)],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.note' => ['nullable', 'string', 'max:200'],
            'items.*.modifierOptionIds' => ['nullable', 'array'],
            'items.*.modifierOptionIds.*' => ['integer'],
        ]);

        ['subtotal' => $subtotal, 'prepared' => $prepared] = $this->orders->calculateItems($validated['items']);

        return response()->json([
            'data' => [
                'subtotal' => $subtotal,
                'total' => $subtotal,
                'whatsappUrl' => $this->buildWhatsappUrl($validated, $subtotal, $prepared),
            ],
            'message' => 'Pesanan siap dikirim ke admin via WhatsApp.',
        ]);
    }

    /** @param  array<int,array{product:\App\Models\Product,qty:int,note:?string,unitPrice:int,options:\Illuminate\Support\Collection}>  $prepared */
    private function buildWhatsappUrl(array $validated, int $subtotal, array $prepared): ?string
    {
        $adminPhone = trim((string) Setting::getValue('admin_whatsapp', ''));
        if ($adminPhone === '') {
            return null;
        }

        // Harga per item + modifier (bukan cuma nama produk) SENGAJA ditampilkan -
        // ini pesan yg CUSTOMER sendiri kirim, jadi jadi pengingat buat dia juga
        // (mis. pilihan es/hot), bukan cuma informasi buat admin.
        $lines = collect($prepared)->map(function (array $entry) {
            $modifiers = $entry['options']->pluck('name')->join(', ');
            $lineTotal = ($entry['unitPrice'] + $entry['options']->sum('price_delta')) * $entry['qty'];

            return "• {$entry['qty']}x {$entry['product']->name}".($modifiers !== '' ? " ({$modifiers})" : '')
                .' - Rp'.number_format($lineTotal, 0, ',', '.');
        })->implode("\n");

        $fulfillment = $validated['fulfillment_method'] === 'delivery'
            ? "Diantar ke: {$validated['delivery_address']}"
            : 'Ambil sendiri';

        $storeName = Setting::getValue('store_name', 'kedai');

        $message = "☕ *Pesan ke {$storeName}!*\n\n"
            ."Nama: {$validated['customer_name']}\n"
            ."No. WA: {$validated['customer_phone']}\n"
            ."{$fulfillment}\n\n"
            ."{$lines}\n\n"
            ."Subtotal: Rp".number_format($subtotal, 0, ',', '.')
            .(($validated['note'] ?? null) ? "\nCatatan: {$validated['note']}" : '');

        return 'https://wa.me/'.$this->normalizePhone($adminPhone).'?text='.rawurlencode($message);
    }

    /** wa.me butuh format 62xx (tanpa +/0 di depan). */
    private function normalizePhone(string $phone): string
    {
        $p = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if (str_starts_with($p, '0')) {
            $p = '62'.substr($p, 1);
        }

        return $p;
    }
}
