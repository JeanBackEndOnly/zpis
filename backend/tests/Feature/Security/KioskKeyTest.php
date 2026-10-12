<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/**
 * The public attendance kiosk: IP allow-list, access key, fail-closed, rate limit.
 * A request that gets past the kiosk middleware reaches request validation and answers 422,
 * which keeps these tests free of any database or fingerprint service.
 */
class KioskKeyTest extends TestCase
{
    use MakesUsers;

    private const KEY = 'test-kiosk-key-1234567890';

    protected function setUp(): void
    {
        parent::setUp();

        // Never depend on the developer's .env
        config([
            'attendance.allowed_ips'           => [],
            'attendance.kiosk_key'             => null,
            'services.fingerprint_matcher.url' => 'http://127.0.0.1:5000/identify',
            'services.fingerprint_matcher.token' => 'test-token',
        ]);
    }

    private function scan(string $ip = '127.0.0.1', ?string $key = null, string $type = 'face'): TestResponse
    {
        $headers = $key === null ? [] : ['X-Kiosk-Key' => $key];

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson("/api/attendance/scan/{$type}", [], $headers);
    }

    // ---- Access key ----

    public function test_a_kiosk_without_the_key_is_refused(): void
    {
        config(['attendance.kiosk_key' => self::KEY]);

        $this->scan()
            ->assertForbidden()
            ->assertJson(['status' => 0, 'code' => 'kiosk_key_required']);
    }

    public function test_a_kiosk_with_the_wrong_key_is_refused(): void
    {
        config(['attendance.kiosk_key' => self::KEY]);

        $this->scan(key: 'not-the-key')->assertForbidden()->assertJson(['code' => 'kiosk_key_required']);
        $this->scan(key: self::KEY . 'x')->assertForbidden();
        $this->scan(key: substr(self::KEY, 0, -1))->assertForbidden();
        $this->scan(key: strtoupper(self::KEY))->assertForbidden();
    }

    public function test_the_correct_key_gets_past_the_kiosk_middleware_on_both_scanners(): void
    {
        config(['attendance.kiosk_key' => self::KEY]);

        $this->scan(key: self::KEY, type: 'face')->assertUnprocessable();
        $this->scan(key: self::KEY, type: 'fingerprint')->assertUnprocessable();
    }

    public function test_both_scanners_refuse_a_missing_key(): void
    {
        config(['attendance.kiosk_key' => self::KEY]);

        $this->scan(type: 'face')->assertForbidden();
        $this->scan(type: 'fingerprint')->assertForbidden();
    }

    public function test_without_a_key_the_kiosk_is_open_only_in_local_and_testing(): void
    {
        // The test environment is "testing"
        $this->scan()->assertUnprocessable();
    }

    public function test_without_a_key_the_kiosk_fails_closed_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->scan()
            ->assertStatus(503)
            ->assertJson(['status' => 0, 'code' => 'kiosk_not_configured']);
    }

    public function test_production_works_once_the_key_is_set(): void
    {
        $this->app['env'] = 'production';
        config(['attendance.kiosk_key' => self::KEY]);

        $this->scan(key: self::KEY)->assertUnprocessable();
        $this->scan()->assertForbidden();
    }

    // ---- IP allow-list ----

    public function test_an_ip_outside_the_allow_list_is_refused_even_with_the_right_key(): void
    {
        config([
            'attendance.allowed_ips' => ['192.168.254.0/24'],
            'attendance.kiosk_key'   => self::KEY,
        ]);

        $this->scan(ip: '10.0.0.5', key: self::KEY)
            ->assertForbidden()
            ->assertJson([
                'status'  => 0,
                'code'    => 'kiosk_ip_not_allowed',
                'message' => 'Attendance scanning is not available from this location.',
            ]);
    }

    public function test_the_ip_check_comes_before_the_key_check(): void
    {
        config([
            'attendance.allowed_ips' => ['192.168.254.0/24'],
            'attendance.kiosk_key'   => self::KEY,
        ]);

        $this->scan(ip: '10.0.0.5')->assertForbidden()->assertJson(['code' => 'kiosk_ip_not_allowed']);
    }

    public function test_an_ip_inside_the_allowed_range_gets_through(): void
    {
        config([
            'attendance.allowed_ips' => ['192.168.254.0/24'],
            'attendance.kiosk_key'   => self::KEY,
        ]);

        $this->scan(ip: '192.168.254.20', key: self::KEY)->assertUnprocessable();
    }

    public function test_a_cidr_written_with_host_bits_still_covers_the_whole_network(): void
    {
        // The exact value that was in the project's .env
        config(['attendance.allowed_ips' => ['192.168.254.102/24']]);

        $this->scan(ip: '192.168.254.7')->assertUnprocessable();
        $this->scan(ip: '192.168.254.200')->assertUnprocessable();
        $this->scan(ip: '192.168.253.7')->assertForbidden()->assertJson(['code' => 'kiosk_ip_not_allowed']);
    }

    public function test_localhost_must_be_listed_to_be_allowed(): void
    {
        config(['attendance.allowed_ips' => ['192.168.254.0/24']]);

        $this->scan(ip: '127.0.0.1')->assertForbidden()->assertJson(['code' => 'kiosk_ip_not_allowed']);

        config(['attendance.allowed_ips' => ['127.0.0.1', '::1', '192.168.254.0/24']]);

        $this->scan(ip: '127.0.0.1')->assertUnprocessable();
        $this->scan(ip: '::1')->assertUnprocessable();
    }

    public function test_a_single_ip_entry_matches_only_that_address(): void
    {
        config(['attendance.allowed_ips' => ['203.0.113.10']]);

        $this->scan(ip: '203.0.113.10')->assertUnprocessable();
        $this->scan(ip: '203.0.113.11')->assertForbidden();
    }

    public function test_an_empty_allow_list_means_any_ip(): void
    {
        config(['attendance.allowed_ips' => []]);

        $this->scan(ip: '8.8.8.8')->assertUnprocessable();
    }

    // ---- Rate limit ----

    public function test_the_kiosk_is_limited_to_30_scans_a_minute_per_ip(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->scan(ip: '10.1.1.1')->assertUnprocessable();
        }

        $this->scan(ip: '10.1.1.1')->assertStatus(429);

        // Another kiosk is not affected
        $this->scan(ip: '10.1.1.2')->assertUnprocessable();
    }

    // ---- The login rate limit lives here too because it is the other public door ----

    public function test_login_is_limited_to_5_attempts_a_minute_per_email_and_ip(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            // An invalid payload is answered by validation (422) before any database lookup
            $this->postJson('/api/login', ['email' => 'not-an-email', 'password' => 'x'])->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'not-an-email', 'password' => 'x'])->assertStatus(429);
    }

    // ---- /api/user must never leak secrets ----

    public function test_the_current_user_endpoint_never_returns_secrets(): void
    {
        $user = $this->userWithRole(User::ROLE_EMPLOYEE, 5);
        $user->setRawAttributes(array_merge($user->getAttributes(), [
            'password'             => 'hashed-secret',
            'remember_token'       => 'remember-secret',
            'fingerprint_template' => 'fingerprint-secret',
            'face_descriptor'      => 'face-secret',
        ]));

        $this->actingAs($user, 'sanctum');

        $response = $this->getJson('/api/user')->assertOk();

        foreach (['password', 'remember_token', 'fingerprint_template', 'face_descriptor'] as $field) {
            $response->assertJsonMissingPath($field);
        }

        $response->assertJsonPath('user_role', User::ROLE_EMPLOYEE);
    }
}