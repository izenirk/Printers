<?php

namespace App\Services\Mon\Concerns;

/**
 * Параметры SNMP community и таймаута (мс) для опроса по Printer MIB.
 */
trait SupportsSnmpTonerQuery
{
    protected string $community = 'public';

    protected int $timeoutMs = 2000;

    protected int $retries = 2;

    public function setCommunity(string $community): static
    {
        $this->community = $community;

        return $this;
    }

    /**
     * @param  int  $timeoutMs  таймаут одного SNMP GET в миллисекундах
     */
    public function setTimeout(int $timeoutMs): static
    {
        $this->timeoutMs = max(500, $timeoutMs);

        return $this;
    }

    /**
     * @param  int  $retries  число повторов SNMP после первого запроса (0 = без повторов)
     */
    public function setRetries(int $retries): static
    {
        $this->retries = max(0, min(5, $retries));

        return $this;
    }
}
