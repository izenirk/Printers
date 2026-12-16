<?php

namespace Tests\Feature\TestVeb\TestFuncNeg;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

/**
 * FUNC-NEG-ROLE-01: обычный пользователь не получает JSON страницы «Пользователи».
 */
class FuncNegRole01JuniorCannotAccessUsersBootstrapTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_func_neg_role_01_junior_cannot_open_users_spa_bootstrap(): void
    {
        $junior = $this->juniorUser();

        $response = $this->actingAs($junior)->getJson(
            route('spa.bootstrap', ['path' => '/users'])
        );

        $response->assertForbidden();
        $response->assertJsonPath('message', 'Недостаточно прав.');
    }
}
