<?php

namespace Tests\Unit;

use App\Services\Mon\BrotherTonerService;
use Tests\TestCase;

class BrotherBrInfoCounterParseTest extends TestCase
{
    public function test_parses_mfc_l2720_br_info_counter_sample(): void
    {
        $hex = '0001040001ffffff8dffffff9fffffffff';
        $bytes = hex2bin($hex);
        $this->assertNotFalse($bytes);

        $service = new BrotherTonerService;
        $pages = $service->parseBrotherBrInfoCounterBytes($bytes);

        $this->assertSame(101791, $pages);
    }

    public function test_parses_page_counter_from_brother_status_plain_text(): void
    {
        $service = new BrotherTonerService;
        $html = "Device Status\n\tPage Counter         : 101791 [01 8D 9F]\n";

        $pages = $service->parsePrintedPagesFromBrotherHtml($html);

        $this->assertSame(101791, $pages);
    }
}
