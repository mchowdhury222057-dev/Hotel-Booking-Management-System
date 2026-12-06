<?php
declare(strict_types=1);

/**
 * Payment gateway contract. The booking layer only talks to this interface, so a
 * real hosted-payment provider (SSLCommerz, Stripe, etc.) can replace SimulatedGateway
 * without touching BookingService.
 *
 * Implementations must NEVER receive or store raw card numbers / CVV — use the
 * provider's hosted fields or redirect flow and keep only its transaction id.
 */
interface PaymentGateway
{
    /**
     * Charges an amount for a booking.
     * @return array{success:bool, transaction_id:string, message:string}
     */
    public function charge(string $bookingReference, float $amount, string $method): array;

    /**
     * Refunds a previous charge (or part of it).
     * @return array{success:bool, transaction_id:string, message:string}
     */
    public function refund(string $bookingReference, float $amount): array;

    public function name(): string;
}
