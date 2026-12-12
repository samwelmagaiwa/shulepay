<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use App\Support\SessionCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

/** The sign-in token in an HttpOnly cookie rather than in page JavaScript. */
class SessionCookieTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'accountant', 'guard_name' => 'web']);
        $school = School::create(['name' => 'Ck', 'code' => 'CKS', 'slug' => 'cks', 'level' => 'primary', 'is_active' => true]);
        $this->user = User::factory()->create(['school_id' => $school->id, 'password' => 'Secret#12345', 'is_active' => true]);
        $this->user->assignRole('accountant');
    }

    private function fresh(): void
    {
        // each real request starts with no server-side session; the test app would otherwise keep the login from before
        $this->app['session.store']->flush();
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('active_school');
    }

    private function cookieLogin()
    {
        return $this->withHeader('X-Auth-Mode', 'cookie')
            ->postJson('/api/auth/login', ['email' => $this->user->email, 'password' => 'Secret#12345']);
    }

    private function sessionCookie($response): ?Cookie
    {
        foreach ($response->headers->getCookies() as $c) {
            if ($c->getName() === SessionCookie::NAME) {
                return $c;
            }
        }

        return null;
    }

    public function test_a_browser_login_sets_an_http_only_strict_cookie_and_no_token_in_the_body(): void
    {
        $r = $this->cookieLogin()->assertOk();

        $this->assertArrayNotHasKey('token', $r->json());
        $this->assertSame($this->user->email, $r->json('user.email'));

        $c = $this->sessionCookie($r);
        $this->assertNotNull($c);
        $this->assertTrue($c->isHttpOnly());
        $this->assertSame('strict', $c->getSameSite());
        $this->assertSame('/api', $c->getPath());
        $this->assertGreaterThan(time() + 6 * 86400, $c->getExpiresTime());
        $this->assertSame(1, $this->user->tokens()->count());
    }

    public function test_other_clients_still_get_the_token_in_the_body_and_no_cookie(): void
    {
        $r = $this->postJson('/api/auth/login', ['email' => $this->user->email, 'password' => 'Secret#12345'])->assertOk();

        $this->assertNotEmpty($r->json('token'));
        $this->assertNull($this->sessionCookie($r));
    }

    public function test_the_cookie_signs_the_user_in_on_later_requests(): void
    {
        $value = $this->sessionCookie($this->cookieLogin())->getValue();
        $this->fresh();

        $this->withUnencryptedCookie(SessionCookie::NAME, $value)->withCredentials()->getJson('/api/auth/me')->assertOk()->assertJsonPath('email', $this->user->email);
    }

    public function test_a_cookie_request_that_changes_data_needs_the_ajax_header(): void
    {
        $value = $this->sessionCookie($this->cookieLogin())->getValue();
        $this->fresh();

        // a forged cross-site form post carries the cookie but cannot add this header
        $this->withUnencryptedCookie(SessionCookie::NAME, $value)->withCredentials()->postJson('/api/auth/logout')->assertStatus(419);
        $this->assertSame(1, $this->user->tokens()->count());

        $this->fresh();
        $this->withUnencryptedCookie(SessionCookie::NAME, $value)->withCredentials()->withHeader('X-Requested-With', 'XMLHttpRequest')->postJson('/api/auth/logout')->assertOk();
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_logout_expires_the_cookie(): void
    {
        $value = $this->sessionCookie($this->cookieLogin())->getValue();
        $this->fresh();

        $r = $this->withUnencryptedCookie(SessionCookie::NAME, $value)->withCredentials()->withHeader('X-Requested-With', 'XMLHttpRequest')->postJson('/api/auth/logout')->assertOk();
        $c = $this->sessionCookie($r);

        $this->assertNotNull($c);
        $this->assertTrue($c->isCleared());
    }

    public function test_a_bad_or_revoked_cookie_is_refused_and_dropped(): void
    {
        $r = $this->withUnencryptedCookie(SessionCookie::NAME, '999|nottherealtoken')->withCredentials()->getJson('/api/auth/me')->assertUnauthorized();

        $this->assertTrue($this->sessionCookie($r)?->isCleared());
    }

    public function test_a_bearer_header_still_works_and_wins_over_the_cookie(): void
    {
        $token = $this->user->createToken('t')->plainTextToken;
        $this->fresh();

        $this->withUnencryptedCookie(SessionCookie::NAME, 'garbage')->withCredentials()->withToken($token)->getJson('/api/auth/me')->assertOk();
    }

    public function test_the_cookie_does_not_travel_to_the_two_factor_step_without_a_code(): void
    {
        $this->user->forceFill(['2fa_enabled' => true])->save();

        $r = $this->cookieLogin()->assertOk()->assertJsonPath('requires_2fa', true);

        $this->assertNull($this->sessionCookie($r));
        $this->assertArrayNotHasKey('token', $r->json());
        $this->assertSame(0, $this->user->tokens()->count());
    }
}
