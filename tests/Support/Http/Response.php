<?php declare(strict_types=1);

namespace Tests\Support\Http;

use DateTimeInterface;

/**
 * Contributte\Codeception\Http\Response drops the cookies (setCookie() and deleteCookie() do nothing), so no test could see
 * whether the application sets or deletes one. This one remembers what the last request did with them.
 */
class Response extends \Contributte\Codeception\Http\Response
{
    /** @var array<string, array{value: string, time: mixed, path: ?string, domain: ?string, secure: ?bool, httpOnly: ?bool, sameSite: ?string}> */
    private array $cookies;

    /** @var list<string> */
    private array $deletedCookies;

    public function __construct()
    {
        $this->cookies = [];
        $this->deletedCookies = [];
    }

    public function reset() : void
    {
        parent::reset();

        $this->cookies = [];
        $this->deletedCookies = [];
    }

    /**
     * @param DateTimeInterface|int|string|null $time
     */
    public function setCookie(
        string $name,
        string $value,
        mixed $time,
        ?string $path = null,
        ?string $domain = null,
        ?bool $secure = null,
        ?bool $httpOnly = null,
        ?string $sameSite = null,
    ) : static
    {
        $this->cookies[$name] = [
            'value' => $value,
            'time' => $time,
            'path' => $path,
            'domain' => $domain,
            'secure' => $secure,
            'httpOnly' => $httpOnly,
            'sameSite' => $sameSite,
        ];

        return $this;
    }

    public function deleteCookie(string $name, ?string $path = null, ?string $domain = null, ?bool $secure = null) : void
    {
        $this->deletedCookies[] = $name;
    }

    /**
     * @return array{value: string, time: mixed, path: ?string, domain: ?string, secure: ?bool, httpOnly: ?bool, sameSite: ?string}|null
     */
    public function sentCookie(string $name) : ?array
    {
        return $this->cookies[$name] ?? null;
    }

    public function isCookieDeleted(string $name) : bool
    {
        return in_array($name, $this->deletedCookies, true);
    }
}
