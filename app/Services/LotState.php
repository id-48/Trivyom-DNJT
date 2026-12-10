<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Fulfillment workflow for invoice lots.
 */
final class LotState
{
    public const ORDERED = 'ordered';
    public const SENT_TO_OFFICE = 'sent_to_office';
    public const OFFICE_RECEIVED = 'office_received';
    public const BUY = 'buy';
    public const READY_FOR_SHIP = 'ready_for_ship';
    public const DISPATCHED = 'dispatched';

    /** @deprecated use ORDERED */
    public const HOLD = 'ordered';

    /** @var list<string> */
    public const ALL = [
        self::ORDERED,
        self::SENT_TO_OFFICE,
        self::OFFICE_RECEIVED,
        self::BUY,
        self::READY_FOR_SHIP,
        self::DISPATCHED,
    ];

    /** @var array<string, string> */
    public const LABELS = [
        self::ORDERED => 'Ordered',
        self::SENT_TO_OFFICE => 'Sent to Office for Viewing',
        self::OFFICE_RECEIVED => 'Office Received',
        self::BUY => 'Buy',
        self::READY_FOR_SHIP => 'Ready for ship',
        self::DISPATCHED => 'Dispatched',
    ];

    /** @var array<string, string> Dot colors for UI */
    public const COLORS = [
        self::ORDERED => '#94a3b8',
        self::SENT_TO_OFFICE => '#3b82f6',
        self::OFFICE_RECEIVED => '#0d9488',
        self::BUY => '#f59e0b',
        self::READY_FOR_SHIP => '#16a34a',
        self::DISPATCHED => '#1e3a5f',
    ];

    public static function normalize(?string $state): string
    {
        if ($state === null || $state === '' || $state === 'hold') {
            return self::ORDERED;
        }
        return $state;
    }

    public static function isValid(?string $state): bool
    {
        $state = self::normalize($state);
        return in_array($state, self::ALL, true);
    }

    public static function label(string $state): string
    {
        $state = self::normalize($state);
        return self::LABELS[$state] ?? $state;
    }

    public static function trackingUrl(string $carrier, string $trackingNumber): string
    {
        $num = rawurlencode(trim($trackingNumber));
        return match (strtoupper($carrier)) {
            'UPS' => 'https://www.ups.com/track?tracknum=' . $num,
            'USPS' => 'https://tools.usps.com/go/TrackConfirmAction?tLabels=' . $num,
            default => '',
        };
    }

    public static function ensureColumns(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $cols = [
            'fulfillment_state' => "ALTER TABLE invoice_items ADD COLUMN fulfillment_state VARCHAR(40) NOT NULL DEFAULT 'ordered' AFTER payment_status",
            'tracking_carrier' => 'ALTER TABLE invoice_items ADD COLUMN tracking_carrier VARCHAR(10) NULL AFTER fulfillment_state',
            'tracking_number' => 'ALTER TABLE invoice_items ADD COLUMN tracking_number VARCHAR(120) NULL AFTER tracking_carrier',
            'dispatched_at' => 'ALTER TABLE invoice_items ADD COLUMN dispatched_at DATETIME NULL AFTER tracking_number',
        ];
        foreach ($cols as $name => $sql) {
            try {
                $check = $pdo->query('SHOW COLUMNS FROM invoice_items LIKE ' . $pdo->quote($name));
                if ($check && $check->fetch()) {
                    continue;
                }
                $pdo->exec($sql);
            } catch (\Throwable) {
                /* ignore race / already exists */
            }
        }
        try {
            $pdo->exec("UPDATE invoice_items SET fulfillment_state = 'ordered' WHERE fulfillment_state = 'hold' OR fulfillment_state = '' OR fulfillment_state IS NULL");
        } catch (\Throwable) {
            /* ignore */
        }
    }
}
