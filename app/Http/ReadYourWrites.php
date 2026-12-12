<?php

declare(strict_types=1);

namespace App\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

final class ReadYourWrites
{
    private const COOKIE = 'hotel-wrote-at';

    public function __construct(
        private readonly Closure $nowInMilliseconds,
        private readonly int $windowSeconds,
    ) {}

    public function remember(Response $response): void
    {
        $response->headers->setCookie(Cookie::create(
            self::COOKIE,
            (string) ($this->nowInMilliseconds)(),
            time() + $this->windowSeconds,
        ));
    }

    public function choose(Request $request): ReadFrom
    {
        $wroteAt = $request->cookie(self::COOKIE);

        if (! is_string($wroteAt) || ! preg_match('/^[0-9]{1,15}$/', $wroteAt)) {
            return ReadFrom::Replica;
        }

        return ($this->nowInMilliseconds)() - (int) $wroteAt < $this->windowSeconds * 1000
            ? ReadFrom::Primary
            : ReadFrom::Replica;
    }
}
