<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Admin\ScheduleTemplateController as AdminScheduleTemplateController;
use App\Models\ScheduleTemplate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * HR: schedule templates (Role-Permission Matrix: HR has full CRUD, admin can only view).
 *
 * index, store, show and update are shared with the admin controller; ScheduleTemplatePolicy
 * allows HR to create and change templates.
 *
 * destroy is written here because employee_schedule.schedule_id is a cascade-on-delete foreign
 * key: deleting a template that is in use would silently erase every employee's schedule that
 * uses it. A template that is in use cannot be deleted.
 */
class ScheduleTemplateController extends AdminScheduleTemplateController
{
    /**
     * DELETE /hr/schedules/{schedule_template}
     */
    public function destroy(ScheduleTemplate $schedule_template): JsonResponse
    {
        try {
            $this->authorize('delete', $schedule_template);

            $result = DB::transaction(function () use ($schedule_template) {
                // Lock the row so a schedule cannot be assigned while it is being deleted
                $template = ScheduleTemplate::query()->lockForUpdate()->findOrFail($schedule_template->id);

                $inUse = $template->employee_schedules()->count();

                if ($inUse > 0) {
                    return response()->json([
                        'status'  => 0,
                        'message' => $template->schedule_name . ' is used by ' . $inUse . ' employee schedule'
                            . ($inUse === 1 ? '' : 's') . ', so it cannot be deleted. Change those employees to another schedule first.',
                    ], 409);
                }

                $name = $template->schedule_name;
                $template->delete();

                return $name;
            });

            if ($result instanceof JsonResponse) {
                return $result;
            }

            return response()->json([
                'status'  => 1,
                'message' => $result . ' has been deleted successfully.',
            ]);
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => 0,
                'message' => 'You are not authorized to perform this action.',
            ], 403);
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);

            return response()->json([
                'status'  => 0,
                'message' => 'server error',
            ], 500);
        }
    }
}