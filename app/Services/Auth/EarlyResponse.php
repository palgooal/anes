<?php

namespace App\Services\Auth;

/**
 * Whether the server can really send the response before the request ends
 * (LIM-AUTH-01). The beneficiary code is issued and sent after the response, so a
 * registered number does not answer slower than an unknown one. That only holds when
 * PHP can close the connection early: PHP-FPM (fastcgi_finish_request) or LiteSpeed
 * LSAPI (litespeed_finish_request). Under CGI or mod_php the client would still wait
 * for the send, so in production the beneficiary sign-in stays closed without it
 * (owner decision, 2026-12-14): opening it needs a separate decision.
 */
class EarlyResponse
{
    public function isSupported(): bool
    {
        return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
    }

    /**
     * The beneficiary sign-in may run: early response supported, or not production.
     */
    public function allowsBeneficiarySignIn(): bool
    {
        return $this->isSupported() || ! app()->isProduction();
    }
}
