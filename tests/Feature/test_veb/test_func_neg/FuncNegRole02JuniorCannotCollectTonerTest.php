<?php

namespace Tests\Feature\TestVeb\TestFuncNeg;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

/**
 * FUNC-NEG-ROLE-02: обычный пользователь не может запустить сбор тонера для аналитики.
 */
class FuncNegRole02JuniorCannotCollectTonerTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_func_neg_role_02_junior_cannot_post_collect_toner(): void
    {
        $junior = $this->juniorUser();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($junior)->post(route('analytics.collect-toner.run'));

        $response->assertForbidden();
    }
}
