<?php

if (! function_exists('is_valid_filter_date')) {
    /**
     * Whether $date is a real, correctly-formatted Y-m-d date. Used by
     * Models that accept an optional date-range filter, so invalid input
     * (e.g. "2026-99-99" or free-text garbage) is silently ignored rather
     * than passed into a query.
     */
    function is_valid_filter_date(string $date): bool
    {
        $parsed = DateTime::createFromFormat('Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
