<?php
declare(strict_types=1);

/** Hotel settings (key/value) with typed access and admin updates. */
final class Settings
{
    private static ?array $cache = null;

    private static function load(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Database::fetchAll('SELECT * FROM hotel_settings ORDER BY setting_group, id') as $row) {
                self::$cache[$row['setting_key']] = $row;
            }
        }
        return self::$cache;
    }

    /** @return mixed */
    public static function get(string $key, $default = null)
    {
        $all = self::load();
        if (!isset($all[$key])) {
            return $default;
        }
        $row = $all[$key];
        $v = $row['setting_value'];
        switch ($row['value_type']) {
            case 'int':
                return (int) $v;
            case 'decimal':
                return (float) $v;
            case 'bool':
                return $v === '1' || $v === 'true';
            default:
                return $v;
        }
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, $default);
    }

    public static function float(string $key, float $default = 0.0): float
    {
        return (float) self::get($key, $default);
    }

    /** All rows grouped by setting_group (for the admin form). */
    public static function grouped(): array
    {
        $out = [];
        foreach (self::load() as $row) {
            $out[$row['setting_group']][] = $row;
        }
        return $out;
    }

    /**
     * Validates and saves submitted settings. Unknown keys are ignored.
     *
     * @throws AppException
     */
    public static function update(array $input, int $actorId): void
    {
        $rows = self::load();
        $errors = [];
        $clean = [];

        foreach ($rows as $key => $row) {
            if (!array_key_exists($key, $input) || !is_scalar($input[$key])) {
                continue;
            }
            $v = trim((string) $input[$key]);
            switch ($row['value_type']) {
                case 'int':
                    if (filter_var($v, FILTER_VALIDATE_INT) === false || (int) $v < 0 || (int) $v > 100000) {
                        $errors[$key] = $row['label'] . ' must be a whole number.';
                    }
                    break;
                case 'decimal':
                    if (!is_numeric($v) || (float) $v < 0 || (float) $v > 100000) {
                        $errors[$key] = $row['label'] . ' must be a positive number.';
                    } else {
                        $v = number_format((float) $v, 2, '.', '');
                    }
                    break;
                case 'time':
                    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) {
                        $errors[$key] = $row['label'] . ' must be in HH:MM format.';
                    }
                    break;
                case 'email':
                    if (!filter_var($v, FILTER_VALIDATE_EMAIL)) {
                        $errors[$key] = $row['label'] . ' must be a valid email address.';
                    }
                    break;
                case 'bool':
                    $v = in_array(strtolower($v), ['1', 'true', 'on', 'yes'], true) ? '1' : '0';
                    break;
                default:
                    if ($v === '' || mb_strlen($v) > 255) {
                        $errors[$key] = $row['label'] . ' is required (max 255 characters).';
                    }
            }
            $clean[$key] = $v;
        }

        // Cross-field rules.
        if (isset($clean['tax_rate']) && (float) $clean['tax_rate'] > 50) {
            $errors['tax_rate'] = 'VAT rate cannot exceed 50%.';
        }
        foreach (['los_discount_percent', 'cancellation_fee_percent'] as $pct) {
            if (isset($clean[$pct]) && (float) $clean[$pct] > 100) {
                $errors[$pct] = 'Percentages cannot exceed 100.';
            }
        }
        $min = (int) ($clean['min_nights'] ?? self::get('min_nights'));
        $max = (int) ($clean['max_nights'] ?? self::get('max_nights'));
        if ($min < 1 || $max < $min) {
            $errors['max_nights'] = 'Maximum nights must be at least the minimum (and minimum at least 1).';
        }
        if (isset($clean['pending_hold_minutes']) && ((int) $clean['pending_hold_minutes'] < 5 || (int) $clean['pending_hold_minutes'] > 1440)) {
            $errors['pending_hold_minutes'] = 'Hold time must be between 5 and 1440 minutes.';
        }
        if (isset($clean['max_rooms_per_booking']) && ((int) $clean['max_rooms_per_booking'] < 1 || (int) $clean['max_rooms_per_booking'] > 10)) {
            $errors['max_rooms_per_booking'] = 'Rooms per booking must be between 1 and 10.';
        }

        if ($errors) {
            throw new AppException('Please correct the highlighted settings.', 422, $errors);
        }

        Database::transaction(static function (PDO $pdo) use ($clean, $rows, $actorId) {
            $stmt = $pdo->prepare('UPDATE hotel_settings SET setting_value = ? WHERE setting_key = ?');
            $changed = [];
            foreach ($clean as $key => $v) {
                if ($rows[$key]['setting_value'] !== $v) {
                    $stmt->execute([$v, $key]);
                    $changed[$key] = ['from' => $rows[$key]['setting_value'], 'to' => $v];
                }
            }
            if ($changed) {
                ActivityLog::record('settings.update', 'settings', null, 'Updated ' . count($changed) . ' hotel setting(s)', $changed, $actorId);
            }
        });
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
