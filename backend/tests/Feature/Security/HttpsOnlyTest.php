<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

/**
 * Payroll step X3: HTTPS only, plus the browser protection headers. No database.
 * phpunit.xml switches FORCE_HTTPS off, so each test turns it on (or off) itself.
 */
class HttpsOnlyTest extends TestCase
{
    public function test_a_plain_http_api_call_is_refused_when_https_only_is_on(): void
    {
        config(['security.force_https' => true]);

        $this->postJson('/api/login', ['email' => 'a@b.test', 'password' => 'x'])
            ->assertStatus(426)
            ->assertJsonPath('status', 0)
            ->assertHeader('Upgrade');
    }

    public function test_a_plain_http_call_is_refused_even_before_the_login_check(): void
    {
        config(['security.force_https' => true]);

        // Without HTTPS the answer is 426, not 401, so nothing about the account system is revealed
        $this->getJson('/api/payroll/access')->assertStatus(426);
    }

    public function test_a_plain_http_page_is_redirected_to_https(): void
    {
        config(['security.force_https' => true]);

        // Full URL on purpose: the host and port come from here, not from APP_URL in .env
        // (a local .env with APP_URL=http://localhost:8000 would otherwise add ":8000" to the redirect)
        $this->get('http://localhost/some-page?x=1')
            ->assertStatus(301)
            ->assertRedirect('https://localhost/some-page?x=1');
    }

    public function test_a_plain_http_post_is_redirected_with_a_308_so_the_method_is_kept(): void
    {
        config(['security.force_https' => true]);

        $this->post('/some-page')->assertStatus(308);
    }

    public function test_the_health_check_stays_reachable_over_http(): void
    {
        config(['security.force_https' => true]);

        $this->get('/up')->assertOk();
    }

    public function test_an_https_request_goes_through(): void
    {
        config(['security.force_https' => true]);

        // Not logged in: the normal 401, which proves the request got past the HTTPS check
        $this->getJson('https://localhost/api/payroll/access')->assertUnauthorized();
    }

    public function test_https_only_can_be_switched_off_for_a_local_computer(): void
    {
        config(['security.force_https' => false]);

        $this->getJson('/api/payroll/access')->assertUnauthorized();
    }

    public function test_the_browser_is_told_to_always_use_https(): void
    {
        config(['security.force_https' => true, 'security.hsts_max_age' => 31536000]);

        $this->getJson('https://localhost/api/payroll/access')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_no_hsts_header_is_sent_over_plain_http(): void
    {
        config(['security.force_https' => false]);

        $this->getJson('/api/payroll/access')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_every_response_carries_the_protection_headers(): void
    {
        $response = $this->getJson('/api/payroll/access');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_api_answers_are_never_stored_by_a_shared_cache(): void
    {
        $cache = (string) $this->getJson('/api/payroll/access')->headers->get('Cache-Control');

        $this->assertStringContainsString('no-store', $cache);
    }

    public function test_the_default_is_on_in_production_and_off_elsewhere(): void
    {
        $source = (string) file_get_contents(base_path('config/security.php'));

        $this->assertStringContainsString("env('APP_ENV', 'production') === 'production'", $source);
    }
}