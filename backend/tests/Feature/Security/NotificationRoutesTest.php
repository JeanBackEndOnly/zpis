<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The notification endpoints belong to the signed-in user only. No database is needed here.
 */
class NotificationRoutesTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function endpoints(): array
    {
        return [
            'list'         => ['GET', '/api/notifications'],
            'unread count' => ['GET', '/api/notifications/unread-count'],
            'read all'     => ['POST', '/api/notifications/read-all'],
            'read one'     => ['POST', '/api/notifications/9f1c8c52-6f0e-4a54-9a43-0c1f0f6f1a11/read'],
        ];
    }

    #[DataProvider('endpoints')]
    public function test_a_visitor_without_login_gets_401(string $method, string $uri): void
    {
        $this->json($method, $uri)->assertUnauthorized();
    }

    public function test_every_notification_route_needs_a_login_and_is_rate_limited(): void
    {
        $found = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/notifications')) {
                continue;
            }

            $found++;
            $middleware = array_filter($route->gatherMiddleware(), 'is_string');

            $this->assertContains('auth:sanctum', $middleware, "/{$route->uri()} must require a login.");
            $this->assertContains('throttle:notifications', $middleware, "/{$route->uri()} must be rate limited.");
        }

        $this->assertSame(4, $found, 'Expected exactly 4 notification routes.');
    }

    public function test_the_read_route_only_accepts_a_uuid(): void
    {
        $this->json('POST', '/api/notifications/not-a-uuid/read')->assertNotFound();
    }
}