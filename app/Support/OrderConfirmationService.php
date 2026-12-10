<?php

namespace App\Support;

use App\Models\Order;
use App\Support\Contracts\WhatsappGateway;

/**
 * Konfirmasi/tolak pesanan tamu (self-order) - dipakai bareng oleh panel admin
 * (web) dan API mobile, biar logikanya (hitung ulang total, kirim WA ke
 * customer) gak dobel ketulis di 2 tempat.
 */
class OrderConfirmationService
{
    public function __construct(private readonly WhatsappGateway $whatsapp)
    {
    }

    public function confirm(Order $order, int $deliveryFee): Order
    {
        if ($order->status !== 'pending_confirmation') {
            throw new \RuntimeException('Order ini sudah diproses, tidak bisa dikonfirmasi lagi.');
        }

        $deliveryFee = $order->fulfillment_method === 'delivery' ? $deliveryFee : 0;

        $order->update([
            'delivery_fee' => $deliveryFee,
            'total' => (int) $order->subtotal + $deliveryFee,
            'status' => 'confirmed',
            'confirmed_at' => now(),
        ]);

        $this->notifyCustomerConfirmed($order->fresh());

        return $order;
    }

    /**
     * Kirim perkiraan ongkir+total ke customer via WA, TANPA mengubah status
     * order - cuma nanya dulu, biar customer bisa gak setuju (nego/batal)
     * sebelum admin beneran confirm(). Customer balas lewat chat WA biasa
     * (bukan tombol/link), admin yang baca balasannya lalu confirm() manual.
     */
    public function proposeDeliveryFee(Order $order, int $deliveryFee): void
    {
        if ($order->fulfillment_method !== 'delivery') {
            throw new \RuntimeException('Order ini bukan pesanan antar, gak ada ongkir yang perlu dikonfirmasi.');
        }

        $phone = trim((string) $order->customer_phone);
        if ($phone === '') {
            throw new \RuntimeException('Order ini gak ada no. WA customer.');
        }

        $total = (int) $order->subtotal + $deliveryFee;

        $message = "☕ Pesanan *{$order->order_number}* mau dikonfirmasi dulu nih:\n\n"
            ."Subtotal: Rp".number_format((int) $order->subtotal, 0, ',', '.')
            ."\nOngkir: Rp".number_format($deliveryFee, 0, ',', '.')
            ."\n*Total: Rp".number_format($total, 0, ',', '.')."*\n\n"
            ."Diantar ke: {$order->delivery_address}\n\n"
            ."Kalau sudah OK, balas chat ini ya, nanti admin proses pesanannya 🙏";

        $this->whatsapp->sendMessage($phone, $message);
    }

    public function reject(Order $order): Order
    {
        if (! in_array($order->status, ['pending_confirmation', 'confirmed'], true)) {
            throw new \RuntimeException('Order ini tidak bisa dibatalkan dari sini.');
        }

        $order->update(['status' => 'voided']);

        return $order;
    }

    private function notifyCustomerConfirmed(Order $order): void
    {
        $phone = trim((string) $order->customer_phone);
        if ($phone === '') {
            return;
        }

        $fulfillment = $order->fulfillment_method === 'delivery'
            ? 'Pesananmu akan diantar ke: '.$order->delivery_address
            : 'Pesananmu bisa diambil di kedai.';

        $ongkirLine = $order->delivery_fee > 0
            ? "\nOngkir: Rp".number_format((int) $order->delivery_fee, 0, ',', '.')
            : '';

        $message = "🎉 Pesanan *{$order->order_number}* sudah *dikonfirmasi*!\n\n"
            ."Subtotal: Rp".number_format((int) $order->subtotal, 0, ',', '.')
            .$ongkirLine
            ."\n*Total: Rp".number_format((int) $order->total, 0, ',', '.')."*\n\n"
            .$fulfillment."\n\nTerima kasih sudah pesan! ☕";

        try {
            $this->whatsapp->sendMessage($phone, $message);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
