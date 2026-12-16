<?php

namespace Tests\Unit;

use App\Services\Mon\Concerns\ReadsSnmpPrintedPageCount;
use Tests\TestCase;

class SnmpPageCountParseTest extends TestCase
{
    public function test_counter32_value_not_merged_with_type_digits(): void
    {
        $parser = $this->pageCountParser();

        $this->assertSame(45230, $parser->parse('Counter32: 45230'));
        $this->assertSame(45230, $parser->parse('INTEGER: 45230'));
        $this->assertNotSame(3245230, $parser->parse('Counter32: 45230'));
    }

    public function test_reasonable_page_count_rejects_millions(): void
    {
        $parser = $this->pageCountParser();

        $this->assertTrue($parser->ok(120000));
        $this->assertFalse($parser->ok(3000000));
    }

    private function pageCountParser(): object
    {
        return new class
        {
            use ReadsSnmpPrintedPageCount;

            public function parse(mixed $raw): ?int
            {
                return $this->snmpPageCountValue($raw);
            }

            public function ok(?int $value): bool
            {
                return $this->isReasonablePageCount($value);
            }
        };
    }
}
