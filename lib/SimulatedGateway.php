<?php
declare(strict_types=1);

/**
 * SIMULATED payment gateway for local development and demonstrations.
 * No money moves and no card data is collected. Every charge/refund succeeds
 * unless the amount is invalid. Not PCI-compliant by design — replace before production.
 */
final class SimulatedGateway implements PaymentGateway
{
    public function charge(string $bookingReference, float $amount, string $method): array
    {
        if ($amount <= 0) {
            return ['success' => false, 'transaction_id' => '', 'message' => 'Invalid amount.'];
        }
        return [
            'success' => true,
            'transaction_id' => generate_payment_reference('PAY'),
            'message' => 'Simulated payment approved.',
        ];
    }

    public function refund(string $bookingReference, float $amount): array
    {
        if ($amount <= 0) {
            return ['success' => false, 'transaction_id' => '', 'message' => 'Invalid amount.'];
        }
        return [
            'success' => true,
            'transaction_id' => generate_payment_reference('RFD'),
            'message' => 'Simulated refund issued.',
        ];
    }

    public function name(): string
    {
        return 'simulated';
    }
}
