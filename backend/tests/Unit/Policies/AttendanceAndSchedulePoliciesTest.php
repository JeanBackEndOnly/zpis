<?php

namespace Tests\Unit\Policies;

use App\Models\Attendance;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\ScheduleTemplate;
use App\Models\User;
use App\Policies\AttendancePolicy;
use App\Policies\EmployeeInformationPolicy;
use App\Policies\EmployeeSchedulePolicy;
use App\Policies\ScheduleTemplatePolicy;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class AttendanceAndSchedulePoliciesTest extends TestCase
{
    use MakesUsers;

    private const VIEWERS = [User::ROLE_ADMIN, User::ROLE_HR];

    // ---- Attendance: admin and HR view; only HR edits; nobody creates or deletes ----

    public function test_attendance_is_viewable_by_admin_and_hr_only(): void
    {
        $policy = new AttendancePolicy();

        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->viewAny($u), 'AttendancePolicy::viewAny');
        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->view($u, new Attendance()), 'AttendancePolicy::view');
    }

    public function test_only_hr_can_edit_attendance_and_admin_cannot(): void
    {
        $policy = new AttendancePolicy();

        $this->assertOnlyTheseRoles([User::ROLE_HR], fn (User $u) => $policy->update($u, new Attendance()), 'AttendancePolicy::update');
    }

    public function test_nobody_can_create_or_delete_attendance(): void
    {
        $policy = new AttendancePolicy();

        $this->assertOnlyTheseRoles([], fn (User $u) => $policy->create($u), 'AttendancePolicy::create');
        $this->assertOnlyTheseRoles([], fn (User $u) => $policy->delete($u, new Attendance()), 'AttendancePolicy::delete');
    }

    // ---- Schedule templates: admin views, HR full CRUD ----

    public function test_schedule_templates_are_viewable_by_admin_and_hr(): void
    {
        $policy = new ScheduleTemplatePolicy();

        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->viewAny($u), 'ScheduleTemplatePolicy::viewAny');
        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->view($u, new ScheduleTemplate()), 'ScheduleTemplatePolicy::view');
    }

    public function test_only_hr_manages_schedule_templates(): void
    {
        $policy   = new ScheduleTemplatePolicy();
        $template = new ScheduleTemplate();

        $this->assertOnlyTheseRoles([User::ROLE_HR], fn (User $u) => $policy->create($u), 'ScheduleTemplatePolicy::create');
        $this->assertOnlyTheseRoles([User::ROLE_HR], fn (User $u) => $policy->update($u, $template), 'ScheduleTemplatePolicy::update');
        $this->assertOnlyTheseRoles([User::ROLE_HR], fn (User $u) => $policy->delete($u, $template), 'ScheduleTemplatePolicy::delete');
    }

    // ---- Employee schedules: admin views, only HR assigns ----

    public function test_employee_schedules_are_viewable_by_admin_and_hr(): void
    {
        $policy = new EmployeeSchedulePolicy();

        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->viewAny($u), 'EmployeeSchedulePolicy::viewAny');
        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->view($u, new EmployeeSchedule()), 'EmployeeSchedulePolicy::view');
    }

    public function test_only_hr_assigns_employee_schedules(): void
    {
        $policy   = new EmployeeSchedulePolicy();
        $schedule = new EmployeeSchedule();

        $this->assertOnlyTheseRoles([User::ROLE_HR], fn (User $u) => $policy->create($u), 'EmployeeSchedulePolicy::create');
        $this->assertOnlyTheseRoles([User::ROLE_HR], fn (User $u) => $policy->update($u, $schedule), 'EmployeeSchedulePolicy::update');
        $this->assertOnlyTheseRoles([User::ROLE_HR], fn (User $u) => $policy->delete($u, $schedule), 'EmployeeSchedulePolicy::delete');
    }

    // ---- Employee profiles: admin and HR manage; only admin deletes ----

    public function test_admin_and_hr_manage_employee_profiles(): void
    {
        $policy  = new EmployeeInformationPolicy();
        $profile = new EmployeeInformation();

        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->manage($u), 'EmployeeInformationPolicy::manage');
        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->viewAny($u), 'EmployeeInformationPolicy::viewAny');
        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->view($u, $profile), 'EmployeeInformationPolicy::view');
        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->create($u), 'EmployeeInformationPolicy::create');
        $this->assertOnlyTheseRoles(self::VIEWERS, fn (User $u) => $policy->update($u, $profile), 'EmployeeInformationPolicy::update');
    }

    public function test_only_admin_can_delete_employee_profiles(): void
    {
        $policy = new EmployeeInformationPolicy();

        $this->assertOnlyTheseRoles(
            [User::ROLE_ADMIN],
            fn (User $u) => $policy->delete($u, new EmployeeInformation()),
            'EmployeeInformationPolicy::delete'
        );
    }
}