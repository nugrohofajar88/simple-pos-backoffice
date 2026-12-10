<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Support\OrderConfirmationService;
use App\Support\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(
        private readonly SyncService $sync,
        private readonly OrderConfirmationService $confirmation
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $orders = $this->sync->pullOrders($request->query('since'));

        return response()->json([
            'data' => [
                'orders' => $orders->map(fn (Order $o) => [
                    'id' => $o->id,
                    'orderNumber' => $o->order_number,
                    'status' => $o->status,
                    'source' => $o->source,
                    'customerName' => $o->customer_name,
                    'customerPhone' => $o->customer_phone,
                    'subtotal' => $o->subtotal,
                    'total' => $o->total,
                    'paymentMethod' => $o->payment_method,
                    'fulfillmentMethod' => $o->fulfillment_method,
                    'deliveryAddress' => $o->delivery_address,
                    'deliveryFee' => $o->delivery_fee,
                    'note' => $o->note,
                    'createdAt' => $o->mobile_created_at->toIso8601String(),
                    'items' => $o->items->map(fn (OrderItem $i) => [
                        'productRemoteId' => $i->product_id,
                        'productName' => $i->product_name,
                        'unitPrice' => $i->unit_price,
                        'costPrice' => $i->cost_price,
                        'qty' => $i->qty,
                        'note' => $i->note,
                        'recipientName' => $i->recipient_name,
                        'printed' => $i->printed,
                        'createdAt' => $i->mobile_created_at->toIso8601String(),
                        'modifiers' => $i->modifiers->map(fn (OrderItemModifier $m) => [
                            'modifierGroupName' => $m->modifier_group_name,
                            'modifierOptionName' => $m->modifier_option_name,
                            'priceDelta' => $m->price_delta,
                        ]),
                    ]),
                ]),
            ],
            'serverTime' => now()->toIso8601String(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $orders = $request->validate(['orders' => ['required', 'array']])['orders'];

        return response()->json(['results' => $this->sync->pushOrders($orders)]);
    }

    /**
     * Order dihapus dari mobile (fitur "Hapus Order" - order tetap immutable, gak ada edit,
     * cuma hapus lalu buat ulang). Route-model-binding otomatis 404 kalau order-nya udah gak
     * ada - mobile treat 404 sbg "sukses" juga (tujuan akhirnya sama: gak ada lagi di server).
     */
    public function destroy(Order $order): JsonResponse
    {
        $order->delete();

        return response()->json(['deleted' => true]);
    }

    /** Konfirmasi pesanan tamu (self-order) dari mobile - sama logikanya dgn panel admin. */
    public function confirm(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'delivery_fee' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            $order = $this->confirmation->confirm($order, (int) ($validated['delivery_fee'] ?? 0));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => ['status' => $order->status, 'total' => $order->total]]);
    }

    /**
     * Tanya dulu ke customer soal ongkir+total via WA (TIDAK mengubah status order) -
     * customer balas lewat chat biasa, admin baru confirm() beneran kalau sudah OK.
     */
    public function proposeDeliveryFee(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'delivery_fee' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            $this->confirmation->proposeDeliveryFee($order, (int) ($validated['delivery_fee'] ?? 0));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => ['sent' => true]]);
    }

    /** Tolak/batalkan pesanan tamu dari mobile. */
    public function reject(Order $order): JsonResponse
    {
        try {
            $order = $this->confirmation->reject($order);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => ['status' => $order->status]]);
    }
}
