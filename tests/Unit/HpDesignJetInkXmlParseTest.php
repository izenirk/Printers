<?php

namespace Tests\Unit;

use App\Services\Mon\HpDesignJetInkService;
use Tests\TestCase;

class HpDesignJetInkXmlParseTest extends TestCase
{
    public function test_parses_ink_percentages_from_product_usage_xml(): void
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<pspdyn:ProductUsageDyn xmlns:pspdyn="http://www.hp.com/schemas/imaging/con/ledm/productusagedyn/2007/12/11">
  <pspdyn:ConsumableSubunit>
    <pspdyn:Consumable>
      <dd:MarkerColor xmlns:dd="http://www.hp.com/schemas/imaging/con/dictionaries/1.0/">black</dd:MarkerColor>
      <dd:ConsumableRawPercentageLevelRemaining xmlns:dd="http://www.hp.com/schemas/imaging/con/dictionaries/1.0/">72</dd:ConsumableRawPercentageLevelRemaining>
    </pspdyn:Consumable>
    <pspdyn:Consumable>
      <dd:MarkerColor xmlns:dd="http://www.hp.com/schemas/imaging/con/dictionaries/1.0/">cyan</dd:MarkerColor>
      <dd:ConsumableRawPercentageLevelRemaining xmlns:dd="http://www.hp.com/schemas/imaging/con/dictionaries/1.0/">41</dd:ConsumableRawPercentageLevelRemaining>
    </pspdyn:Consumable>
  </pspdyn:ConsumableSubunit>
</pspdyn:ProductUsageDyn>
XML;

        $service = new HpDesignJetInkService;
        $method = new \ReflectionMethod(HpDesignJetInkService::class, 'parseInkLevelsFromHpXml');
        $method->setAccessible(true);
        $levels = $method->invoke($service, $xml);

        $this->assertSame(72, $levels['black']);
        $this->assertSame(41, $levels['cyan']);
    }

    public function test_detects_supported_model_names(): void
    {
        $this->assertTrue(HpDesignJetInkService::isSupportedModel('HP DesignJet T630'));
        $this->assertTrue(HpDesignJetInkService::isSupportedHaystack('hp designjet t630'));
        $this->assertFalse(HpDesignJetInkService::isSupportedModel('HP LaserJet Pro'));
    }
}
