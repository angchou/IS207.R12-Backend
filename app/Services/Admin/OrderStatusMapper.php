<?php

namespace App\Services\Admin;

class OrderStatusMapper
{
    /**
     * Map raw database status_name to the display label used by the Admin UI.
     */
    public static function toDisplayStatus(string $rawStatus): string
    {
        return match (strtoupper(trim($rawStatus))) {
            'PENDING' => 'Pending',
            'PREPARING', 'ACCEPTED' => 'Preparing',
            'IN TRANSIT', 'DELIVERING' => 'Delivering',
            'COMPLETED' => 'Completed',
            'CANCELED', 'CANCELLED' => 'Canceled',
            default => ucfirst(strtolower(trim($rawStatus))),
        };
    }

    /**
     * Resolve a user/frontend status filter or target status name to a database status_id.
     *
     * @param  array<string, int>  $statusMap  Uppercase status_name => status_id
     */
    public static function resolveStatusId(string $input, array $statusMap): ?int
    {
        $normalized = strtoupper(trim($input));
        if ($normalized === '' || $normalized === 'ALL') {
            return null;
        }

        if (isset($statusMap[$normalized])) {
            return $statusMap[$normalized];
        }

        $aliases = [
            'DELIVERING' => ['IN TRANSIT', 'DELIVERING'],
            'IN_TRANSIT' => ['IN TRANSIT', 'DELIVERING'],
            'PREPARING' => ['PREPARING', 'ACCEPTED'],
            'ACCEPTED' => ['PREPARING', 'ACCEPTED'],
            'CANCELLED' => ['CANCELED', 'CANCELLED'],
            'CANCELED' => ['CANCELED', 'CANCELLED'],
        ];

        foreach ($aliases[$normalized] ?? [] as $candidate) {
            if (isset($statusMap[$candidate])) {
                return $statusMap[$candidate];
            }
        }

        return null;
    }

    public static function toShipperStatus(string $rawStatus): string
    {
        return match (strtoupper(trim($rawStatus))) {
            'PENDING' => 'PENDING',
            'PREPARING', 'ACCEPTED' => 'ACCEPTED',
            'IN TRANSIT', 'IN_TRANSIT', 'DELIVERING' => 'DELIVERING',
            'COMPLETED' => 'COMPLETED',
            'CANCELED', 'CANCELLED' => 'CANCELLED',
            default => strtoupper(trim($rawStatus)),
        };
    }

    public static function isCanceled(string $rawStatus): bool
    {
        $normalized = strtoupper(trim($rawStatus));

        return $normalized === 'CANCELED' || $normalized === 'CANCELLED';
    }

    public static function isCompleted(string $rawStatus): bool
    {
        return strtoupper(trim($rawStatus)) === 'COMPLETED';
    }

    public static function isFinalized(string $rawStatus): bool
    {
        return self::isCompleted($rawStatus) || self::isCanceled($rawStatus);
    }
}
