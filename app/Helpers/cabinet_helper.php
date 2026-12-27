<?php

if (! function_exists('cabinet_path')) {
    /**
     * Site-relative URL of a cabinet page, e.g. /cabinet/CL/HACKNEY/P1.
     *
     * Cab numbers repeat across exchanges, so the exchange is part of the URL.
     * Names containing characters the router rejects (e.g. a slash) fall back
     * to the numeric form, which the cabinet page still serves.
     */
    function cabinet_path(array $cabinet): string
    {
        $segments = [$cabinet['db'], $cabinet['exchange'], $cabinet['cab']];

        foreach ($segments as $segment) {
            if (preg_match('/\A[a-z0-9 ~.:_\-]+\z/i', $segment) !== 1) {
                return '/cabinet/' . (int) $cabinet['id'];
            }
        }

        return '/cabinet/' . implode('/', array_map('urlencode', $segments));
    }
}
