<?php

namespace Tests\Feature;

use App\Http\Middleware\ConvertRedirectToJsonForSpa;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Tests\TestCase;

class SpaRedirectJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_with_json_accept_returns_redirect_payload(): void
    {
        $user = User::query()->create([
            'first_name' => 'Т',
            'last_name' => 'Тест',
            'login' => 'spa_redirect_user',
            'role' => false,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs($user);

        $response = $this->post(route('logout'), [], [
            'Accept' => 'application/json',
        ]);

        $response->assertOk();
        $this->assertNotEmpty($response->json('redirect'));
    }

    public function test_convert_redirect_middleware_returns_json_for_expects_json(): void
    {
        $middleware = new ConvertRedirectToJsonForSpa;
        $request = Request::create('/x', 'POST');
        $request->headers->set('Accept', 'application/json');

        $next = static fn () => new RedirectResponse('https://example.org/out');

        $response = $middleware->handle($request, $next);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('https://example.org/out', json_decode($response->getContent(), true)['redirect']);
    }
}
