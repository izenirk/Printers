<?php

namespace App\Services\Mon\Concerns;

/**
 * HTTP basic auth и таймаут запросов (секунды) — для веб-статуса Brother.
 */
trait SupportsPrinterHttpAuth
{
    protected string $username = '';

    protected string $password = '';

    /** Таймаут одного HTTP-запроса (сек.); для мониторинга держим коротким. */
    protected int $timeout = 6;

    public function setCredentials(string $username, string $password): static
    {
        $this->username = $username;
        $this->password = $password;

        return $this;
    }

    public function setTimeout(int $seconds): static
    {
        $this->timeout = $seconds;

        return $this;
    }
}
