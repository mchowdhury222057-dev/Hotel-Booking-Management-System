<?php
declare(strict_types=1);

/**
 * Server-side price calculation. Client-submitted prices are never used.
 * All arithmetic is done in integer minor units (paisa) and returned as 2-dp floats.
 *
 *   room subtotal  = Σ base_price × nights × qty
 *   services       = per unit rules (see serviceTotal)
 *   discount       = los_discount_percent % of room subtotal when nights >= los_discount_nights
 *   tax            = tax_rate % of (subtotal + services − discount)
 *   total          = subtotal + services − discount + tax
 */
final class Pricing
{
    /**
     * @param array<int,int> $roomsByType  room_type_id => quantity
     * @param array<int,int> $services     service_id   => quantity
     * @throws AppException
     */
    public static function quote(string $checkIn, string $checkOut, int $adults, int $children, array $roomsByType, array $services = [], ?PDO $pdo = null): array
    {
        $pdo = $pdo ?? Database::connection();
        $nights = nights_between($checkIn, $checkOut);
        if ($nights < 1) {
            throw new AppException('Check-out must be after check-in.');
        }
        if ($adults < 1) {
            throw new AppException('At least one adult is required.');
        }
        if ($children < 0 || $adults > 20 || $children > 20) {
            throw new AppException('Please enter a valid number of guests.');
        }

        $roomsByType = array_filter(
            array_map('intval', $roomsByType),
            static fn ($q) => $q > 0
        );
        if (!$roomsByType) {
            throw new AppException('Please select at least one room.');
        }
        $totalRooms = array_sum($roomsByType);
        $maxRooms = Settings::int('max_rooms_per_booking', 4);
        if ($totalRooms > $maxRooms) {
            throw new AppException("A single reservation can include up to {$maxRooms} rooms.");
        }

        $typeIds = array_map('intval', array_keys($roomsByType));
        $stmt = $pdo->prepare(
            "SELECT id, name, slug, base_price, capacity_adults, capacity_children
               FROM room_types WHERE status = 'active' AND id IN (" . Database::placeholders($typeIds) . ')'
        );
        $stmt->execute($typeIds);
        $types = [];
        foreach ($stmt->fetchAll() as $t) {
            $types[(int) $t['id']] = $t;
        }

        $roomLines = [];
        $subtotal = 0;
        $capAdults = 0;
        $capTotal = 0;
        foreach ($roomsByType as $tid => $qty) {
            if (!isset($types[$tid])) {
                throw new AppException('One of the selected rooms is no longer offered.');
            }
            $t = $types[$tid];
            $rate = self::toMinor($t['base_price']);
            $line = $rate * $nights * $qty;
            $subtotal += $line;
            $capAdults += (int) $t['capacity_adults'] * $qty;
            $capTotal += ((int) $t['capacity_adults'] + (int) $t['capacity_children']) * $qty;
            $roomLines[] = [
                'room_type_id' => (int) $tid,
                'name'         => $t['name'],
                'quantity'     => $qty,
                'nightly_rate' => self::fromMinor($rate),
                'nights'       => $nights,
                'total'        => self::fromMinor($line),
            ];
        }

        if ($adults > $capAdults || ($adults + $children) > $capTotal) {
            throw new AppException(sprintf(
                'The selected rooms sleep up to %d adults and %d guests in total. Please add a room or choose a larger category.',
                $capAdults,
                $capTotal
            ), 422, ['rooms' => 'Insufficient capacity']);
        }

        // Services
        $serviceLines = [];
        $servicesTotal = 0;
        $services = array_filter(array_map('intval', $services), static fn ($q) => $q > 0);
        if ($services) {
            $sids = array_map('intval', array_keys($services));
            $stmt = $pdo->prepare('SELECT * FROM services WHERE is_active = 1 AND id IN (' . Database::placeholders($sids) . ')');
            $stmt->execute($sids);
            $rows = [];
            foreach ($stmt->fetchAll() as $s) {
                $rows[(int) $s['id']] = $s;
            }
            foreach ($services as $sid => $qty) {
                if (!isset($rows[$sid])) {
                    throw new AppException('One of the selected services is no longer available.');
                }
                $s = $rows[$sid];
                $qty = self::normaliseServiceQty($s['pricing_unit'], $qty, $adults + $children, $totalRooms);
                $unit = self::toMinor($s['price']);
                $line = self::serviceTotal($s['pricing_unit'], $unit, $qty, $nights, $adults + $children);
                $servicesTotal += $line;
                $serviceLines[] = [
                    'service_id'   => (int) $sid,
                    'name'         => $s['name'],
                    'pricing_unit' => $s['pricing_unit'],
                    'unit_price'   => self::fromMinor($unit),
                    'quantity'     => $qty,
                    'total'        => self::fromMinor($line),
                    'explain'      => self::explain($s['pricing_unit'], $unit, $qty, $nights, $adults + $children),
                ];
            }
        }

        // Discount
        $discount = 0;
        $discountLabel = '';
        $losNights = Settings::int('los_discount_nights', 0);
        $losPct = Settings::float('los_discount_percent', 0.0);
        if ($losNights > 0 && $losPct > 0 && $nights >= $losNights) {
            $discount = (int) round($subtotal * $losPct / 100);
            $discountLabel = rtrim(rtrim(number_format($losPct, 2), '0'), '.') . "% long-stay privilege ({$losNights}+ nights)";
        }

        $taxRate = Settings::float('tax_rate', 0.0);
        $taxable = $subtotal + $servicesTotal - $discount;
        $tax = (int) round($taxable * $taxRate / 100);
        $total = $taxable + $tax;

        return [
            'check_in'        => $checkIn,
            'check_out'       => $checkOut,
            'nights'          => $nights,
            'adults'          => $adults,
            'children'        => $children,
            'rooms_count'     => $totalRooms,
            'room_lines'      => $roomLines,
            'service_lines'   => $serviceLines,
            'subtotal'        => self::fromMinor($subtotal),
            'services_amount' => self::fromMinor($servicesTotal),
            'discount_amount' => self::fromMinor($discount),
            'discount_label'  => $discountLabel,
            'tax_rate'        => $taxRate,
            'tax_amount'      => self::fromMinor($tax),
            'total_amount'    => self::fromMinor($total),
        ];
    }

    public static function normaliseServiceQty(string $unit, int $qty, int $guests, int $rooms): int
    {
        switch ($unit) {
            case 'per_person':
                return max(1, min($qty, $guests));
            case 'per_night':
                return max(1, min($qty, $rooms));
            case 'per_guest_per_night':
            case 'per_stay':
            default:
                return 1;
        }
    }

    public static function serviceTotal(string $unit, int $unitMinor, int $qty, int $nights, int $guests): int
    {
        switch ($unit) {
            case 'per_night':
                return $unitMinor * $nights * $qty;
            case 'per_guest_per_night':
                return $unitMinor * $guests * $nights;
            case 'per_person':
            case 'per_stay':
            default:
                return $unitMinor * $qty;
        }
    }

    private static function explain(string $unit, int $unitMinor, int $qty, int $nights, int $guests): string
    {
        $u = money(self::fromMinor($unitMinor));
        switch ($unit) {
            case 'per_night':
                return "{$u} × {$nights} night" . ($nights > 1 ? 's' : '') . ($qty > 1 ? " × {$qty}" : '');
            case 'per_guest_per_night':
                return "{$u} × {$guests} guest" . ($guests > 1 ? 's' : '') . " × {$nights} night" . ($nights > 1 ? 's' : '');
            case 'per_person':
                return "{$u} × {$qty} guest" . ($qty > 1 ? 's' : '');
            default:
                return 'Once per stay';
        }
    }

    public static function unitLabel(string $unit): string
    {
        return [
            'per_stay' => 'per stay',
            'per_night' => 'per night',
            'per_guest_per_night' => 'per guest, per night',
            'per_person' => 'per person',
        ][$unit] ?? $unit;
    }

    public static function toMinor($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function fromMinor(int $minor): float
    {
        return round($minor / 100, 2);
    }
}
