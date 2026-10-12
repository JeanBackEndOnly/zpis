<?php

namespace Tests\Feature\Security;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\Personnel201File;
use App\Models\Position;
use App\Models\ScheduleBatch;
use App\Models\ScheduleTemplate;
use App\Models\UnitSection;
use App\Models\User;
use App\Policies\AnnouncementPolicy;
use App\Policies\AttendancePolicy;
use App\Policies\DepartmentPolicy;
use App\Policies\EmployeeInformationPolicy;
use App\Policies\EmployeeSchedulePolicy;
use App\Policies\LeaveDetailPolicy;
use App\Policies\OvertimeDetailPolicy;
use App\Policies\Personnel201FilePolicy;
use App\Policies\PositionPolicy;
use App\Policies\ScheduleBatchPolicy;
use App\Policies\ScheduleTemplatePolicy;
use App\Policies\UnitSectionPolicy;
use App\Policies\UserPolicy;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Guards against someone adding a route (or a policy) and forgetting the security.
 * If one of these tests fails, the failure message names the route to look at.
 */
class RouteProtectionTest extends TestCase
{
    /**
     * Routes that are public on purpose, with the middleware each one MUST keep.
     */
    private const PUBLIC_ROUTES = [
        'api/login'                              => ['throttle:login'],
        'api/attendance/scan/fingerprint'        => ['kiosk', 'throttle:attendance'],
        'api/attendance/scan/face'               => ['kiosk', 'throttle:attendance'],
        'api/announcement-files/{announcement_file}' => ['signed'],
    ];

    /**
     * Routes under /api/admin that have no "admin" middleware because the policies decide
     * (Admin + HR share them). Per URL pattern, the only HTTP methods allowed there.
     * A new route here without "admin" middleware fails the test until it is listed on purpose.
     */
    private const SHARED_ADMIN_HR_ROUTES = [
        '#^api/admin/users(/|$)#'                              => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'],
        '#^api/admin/(departments|unit-sections|positions)(/|$)#' => ['GET', 'HEAD'],
        '#^api/admin/attendance(/|$)#'                         => ['GET', 'HEAD'],
        '#^api/admin/(leave-details|overtime-details)(/|$)#'   => ['GET', 'HEAD', 'PUT'],
    ];

    /**
     * @return array<int, LaravelRoute>
     */
    private function apiRoutes(): array
    {
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/')) {
                $routes[] = $route;
            }
        }

        return $routes;
    }

    /**
     * @return array<int, string>
     */
    private function middlewareOf(LaravelRoute $route): array
    {
        return array_values(array_filter($route->gatherMiddleware(), 'is_string'));
    }

    private function label(LaravelRoute $route): string
    {
        return implode('|', array_diff($route->methods(), ['HEAD'])) . ' /' . $route->uri();
    }

    public function test_the_api_routes_are_loaded(): void
    {
        $this->assertNotEmpty($this->apiRoutes());
    }

    public function test_every_api_route_requires_a_login_unless_it_is_public_on_purpose(): void
    {
        foreach ($this->apiRoutes() as $route) {
            $middleware = $this->middlewareOf($route);

            if (isset(self::PUBLIC_ROUTES[$route->uri()])) {
                foreach (self::PUBLIC_ROUTES[$route->uri()] as $required) {
                    $this->assertContains(
                        $required,
                        $middleware,
                        "Public route {$this->label($route)} lost its \"{$required}\" middleware."
                    );
                }

                continue;
            }

            $this->assertContains(
                'auth:sanctum',
                $middleware,
                "{$this->label($route)} is reachable without logging in."
            );
        }
    }

    public function test_every_api_route_is_rate_limited(): void
    {
        foreach ($this->apiRoutes() as $route) {
            $throttled = array_filter(
                $this->middlewareOf($route),
                fn (string $m) => str_starts_with($m, 'throttle:')
            );

            $this->assertNotEmpty($throttled, "{$this->label($route)} has no rate limit.");
        }
    }

    public function test_hr_head_and_employee_areas_always_carry_their_role_middleware(): void
    {
        $areas = [
            'api/hr/'       => 'hr',
            'api/head/'     => 'head',
            'api/employee/' => 'employee',
        ];

        foreach ($this->apiRoutes() as $route) {
            foreach ($areas as $prefix => $middleware) {
                if (str_starts_with($route->uri(), $prefix)) {
                    $this->assertContains(
                        $middleware,
                        $this->middlewareOf($route),
                        "{$this->label($route)} is missing the \"{$middleware}\" role middleware."
                    );
                }
            }
        }
    }

    public function test_admin_area_routes_have_admin_middleware_unless_listed_as_shared(): void
    {
        foreach ($this->apiRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/admin/')) {
                continue;
            }

            if (in_array('admin', $this->middlewareOf($route), true)) {
                continue;
            }

            $allowedMethods = null;

            foreach (self::SHARED_ADMIN_HR_ROUTES as $pattern => $methods) {
                if (preg_match($pattern, $route->uri()) === 1) {
                    $allowedMethods = $methods;
                    break;
                }
            }

            $this->assertNotNull(
                $allowedMethods,
                "{$this->label($route)} has no \"admin\" middleware and is not a known shared Admin+HR route."
            );

            $extraMethods = array_diff($route->methods(), $allowedMethods);

            $this->assertSame(
                [],
                array_values($extraMethods),
                "{$this->label($route)} allows " . implode(',', $extraMethods) . " without the \"admin\" middleware."
            );
        }
    }

    public function test_the_kiosk_scan_endpoints_are_the_only_public_post_routes_besides_login(): void
    {
        foreach ($this->apiRoutes() as $route) {
            if (in_array('auth:sanctum', $this->middlewareOf($route), true)) {
                continue;
            }

            $this->assertArrayHasKey(
                $route->uri(),
                self::PUBLIC_ROUTES,
                "{$this->label($route)} is public but not on the allowed public list."
            );
        }
    }

    public function test_every_model_has_its_policy_registered(): void
    {
        $map = [
            User::class                => UserPolicy::class,
            Department::class          => DepartmentPolicy::class,
            UnitSection::class         => UnitSectionPolicy::class,
            Position::class            => PositionPolicy::class,
            Attendance::class          => AttendancePolicy::class,
            LeaveDetail::class         => LeaveDetailPolicy::class,
            OvertimeDetail::class      => OvertimeDetailPolicy::class,
            EmployeeInformation::class => EmployeeInformationPolicy::class,
            EmployeeSchedule::class    => EmployeeSchedulePolicy::class,
            ScheduleTemplate::class    => ScheduleTemplatePolicy::class,
            ScheduleBatch::class       => ScheduleBatchPolicy::class,
            Personnel201File::class    => Personnel201FilePolicy::class,
            Announcement::class        => AnnouncementPolicy::class,
        ];

        foreach ($map as $model => $policy) {
            $this->assertInstanceOf(
                $policy,
                Gate::getPolicyFor($model),
                "{$model} is not protected by {$policy}."
            );
        }
    }
}