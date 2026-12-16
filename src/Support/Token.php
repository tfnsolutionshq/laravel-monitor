<?php

namespace TfnSolutions\Monitor\Support;

use Illuminate\Http\Request;

class Token
{
    /**
     * The token a request presents: X-Monitor-Token header, Bearer token,
     * or ?token= query parameter.
     */
    public static function fromRequest(Request $request): string
    {
        return (string) ($request->header('X-Monitor-Token')
            ?? $request->bearerToken()
            ?? $request->query('token', ''));
    }

    /** Constant-time check; an empty expected token never matches. */
    public static function matches(?string $expected, Request $request): bool
    {
        $expected = (string) $expected;

        return $expected !== '' && hash_equals($expected, self::fromRequest($request));
    }
}
