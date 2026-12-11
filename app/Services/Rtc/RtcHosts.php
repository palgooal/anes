<?php

namespace App\Services\Rtc;

use LogicException;

/**
 * The host names of integrated meetings (D-04, CT-01-C13), from configuration only. The final
 * names need separate approval; until they exist nothing here has a default, and every RTC
 * path that needs a host refuses. The three hosts must share one parent domain, so the
 * browser treats them as the same site and SameSite=Strict holds for the signalling host.
 */
class RtcHosts
{
    public function anis(): string
    {
        return $this->host('anis');
    }

    public function rtc(): string
    {
        return $this->host('rtc');
    }

    /** The only origin allowed to call the exchange and to open signalling (CT-01-C09). */
    public function anisOrigin(): string
    {
        return 'https://'.$this->anis();
    }

    public function signallingUrl(): string
    {
        return 'wss://'.$this->rtc();
    }

    public function exchangeUrl(): string
    {
        return 'https://'.$this->rtc().'/rtc/session';
    }

    /** Whether the three hosts are set and share one parent domain. */
    public function configured(): bool
    {
        $hosts = array_map(fn (string $name) => config('anis_rtc.hosts.'.$name), ['anis', 'rtc', 'turn']);
        foreach ($hosts as $host) {
            if (! is_string($host) || preg_match('/^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.){2,}[a-z]{2,63}$/D', $host) !== 1) {
                return false;
            }
        }
        $parents = array_unique(array_map(fn (string $host) => substr($host, strpos($host, '.') + 1), $hosts));

        return count(array_unique($hosts)) === 3 && count($parents) === 1;
    }

    private function host(string $name): string
    {
        if (! $this->configured()) {
            throw new LogicException('The meeting host names are not configured.');
        }

        return config('anis_rtc.hosts.'.$name);
    }
}
