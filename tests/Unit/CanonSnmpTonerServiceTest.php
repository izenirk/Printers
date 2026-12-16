<?php

namespace Tests\Unit;

use App\Services\Mon\CanonSnmpTonerService;
use Tests\TestCase;

class CanonSnmpTonerServiceTest extends TestCase
{
    public function test_detects_supported_canon_models(): void
    {
        $this->assertTrue(CanonSnmpTonerService::isSupportedModel('Canon i-SENSYS MF443dw'));
        $this->assertTrue(CanonSnmpTonerService::isSupportedHaystack('canon i sensys mf443dw'));
        $this->assertFalse(CanonSnmpTonerService::isSupportedModel('Canon LBP2900'));
        $this->assertFalse(CanonSnmpTonerService::isSupportedModel('Xerox 3345'));
    }

    public function test_extracts_supply_index_from_oid_tail(): void
    {
        $service = new CanonSnmpTonerService;
        $method = new \ReflectionMethod(CanonSnmpTonerService::class, 'extractSupplyIndex');
        $method->setAccessible(true);

        $this->assertSame('1.1', $method->invoke($service, 'iso.3.6.1.2.1.43.11.1.1.6.1.1.1'));
        $this->assertSame('11', $method->invoke($service, 'iso.3.6.1.2.1.43.11.1.1.6.1.11'));
        $this->assertNull($method->invoke($service, 'SNMPv2-SMI::mib-2.43.11.1.1.6.x'));
    }
}
