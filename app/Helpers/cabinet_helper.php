<?php

if (! function_exists('exchange_path')) {
    /**
     * Site-relative URL of an exchange page, e.g. /cl/hackney.
     */
    function exchange_path(string $db, string $exchange): string
    {
        return '/' . urlencode(strtolower($db)) . '/' . urlencode(strtolower($exchange));
    }
}

if (! function_exists('cabinet_path')) {
    /**
     * Site-relative URL of a cabinet page, e.g. /cl/hackney/p1
     * (or /cl/hackney/exch for the exchange building).
     *
     * Names containing characters the router rejects (e.g. a slash) fall back
     * to /cabinet/{id}, which the cabinet page still serves.
     */
    function cabinet_path(array $cabinet): string
    {
        foreach ([$cabinet['db'], $cabinet['exchange'], $cabinet['cab']] as $segment) {
            if (preg_match('/\A[a-z0-9 ~.:_\-]+\z/i', $segment) !== 1) {
                return '/cabinet/' . (int) $cabinet['id'];
            }
        }

        return exchange_path($cabinet['db'], $cabinet['exchange']) . '/' . urlencode(strtolower($cabinet['cab']));
    }
}
