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
