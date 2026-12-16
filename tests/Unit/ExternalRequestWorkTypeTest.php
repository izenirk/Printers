<?php

namespace Tests\Unit;

use App\Support\ExternalRequestWorkType;
use PHPUnit\Framework\TestCase;

class ExternalRequestWorkTypeTest extends TestCase
{
    public function test_normalize_new_and_legacy_titles(): void
    {
        $this->assertSame(
            ExternalRequestWorkType::LABEL_PRINT,
            ExternalRequestWorkType::normalizeToCanonical('Печать на принтере')
        );
        $this->assertSame(
            ExternalRequestWorkType::LABEL_PRINTER_SERVICE,
            ExternalRequestWorkType::normalizeToCanonical('Обслуживание принтера')
        );
        $this->assertSame(
            ExternalRequestWorkType::LABEL_PRINT,
            ExternalRequestWorkType::normalizeToCanonical('Печать')
        );
        $this->assertSame(
            ExternalRequestWorkType::LABEL_PRINTER_SERVICE,
            ExternalRequestWorkType::normalizeToCanonical('Принтер')
        );
    }

    public function test_extract_from_inbound_payload(): void
    {
        $title = ExternalRequestWorkType::extractFromInboundPayload([
            'request_layout' => [
                'title' => ['name' => 'Обслуживание принтера'],
            ],
        ]);

        $this->assertSame('Обслуживание принтера', $title);
        $this->assertTrue(ExternalRequestWorkType::isAccepted($title));

        $fromTopLevel = ExternalRequestWorkType::extractFromInboundPayload([
            'request_layout_title' => 'Печать на принтере',
            'request_layout' => [
                'title' => 'Обслуживание принтера',
            ],
        ]);

        $this->assertSame('Печать на принтере', $fromTopLevel);
    }
}
