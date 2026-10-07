<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AnnouncementRequest;
use App\Models\Announcement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Announcement management for authenticated employees/admin users.
 *
 * Handles creating, viewing, updating, and deleting announcements
 * together with their uploaded files.
 */
class AnnouncementController extends Controller
{
    use AuthorizesRequests;

    private const RELATIONS = [
        'employee_information.user:id,first_name,middle_name,last_name,suffix',
        'announcement_files',
    ];

    /**
     * GET /admin/announcements
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('viewAny', Announcement::class);

            $announcements = Announcement::query()
                ->with(self::RELATIONS)
                ->when($request->filled('search'), function ($query) use ($request) {
                    $search = '%' . $request->search . '%';
                    $query->where(function ($q) use ($search) {
                        $q->where('announcement_title', 'like', $search)
                          ->orWhere('announcement_description', 'like', $search);
                    });
                })
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 10));

            return response()->json([
                'status'  => 1,
                'message' => 'Announcements retrieved successfully.',
                'data'    => $announcements,
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * POST /admin/announcements
     */
    public function store(AnnouncementRequest $request): JsonResponse
    {
        try {
            $employee = $request->user()->employee_information;

            if (! $employee) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'Your employment details have not been set up yet. Please contact HR.',
                ], 422);
            }

            $this->authorize('create', Announcement::class);

            $data = $request->validated();

            $announcement = DB::transaction(function () use ($employee, $data, $request) {
                $announcement = Announcement::create([
                    'employee_id'              => $employee->id,
                    'announcement_title'       => $data['announcement_title'],
                    'announcement_description' => $data['announcement_description'],
                ]);

                $this->storeFiles($request, $announcement);

                return $announcement;
            });

            return response()->json([
                'status'  => 1,
                'message' => 'Announcement created successfully.',
                'data'    => $announcement->load(self::RELATIONS),
            ], 201);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * GET /admin/announcements/{announcement}
     */
    public function show(Announcement $announcement): JsonResponse
    {
        try {
            $this->authorize('view', $announcement);

            return response()->json([
                'status'  => 1,
                'message' => 'Announcement retrieved successfully.',
                'data'    => $announcement->load(self::RELATIONS),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * PUT /admin/announcements/{announcement}
     * (the browser sends POST + _method=PUT because of the file upload)
     */
    public function update(AnnouncementRequest $request, Announcement $announcement): JsonResponse
    {
        try {
            $this->authorize('update', $announcement);

            $data = $request->validated();

            $removeIds = $data['remove_file_ids'] ?? [];

            // Keep the total number of attachments within the limit of 6
            $remaining = $announcement->announcement_files()->whereNotIn('id', $removeIds)->count();
            $incoming  = count($request->file('announcement_files', []));

            if ($remaining + $incoming > 6) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'An announcement can have at most 6 attachments.',
                ], 422);
            }

            DB::transaction(function () use ($announcement, $data, $request, $removeIds) {
                $announcement->update([
                    'announcement_title'       => $data['announcement_title'],
                    'announcement_description' => $data['announcement_description'],
                ]);

                // Delete the attachments the admin removed
                if ($removeIds) {
                    $announcement->announcement_files()
                        ->whereIn('id', $removeIds)
                        ->get()
                        ->each(function ($file) {
                            if ($file->announcement_file) {
                                Storage::disk('public')->delete($file->announcement_file);
                            }
                            $file->delete();
                        });
                }

                // New files are added to the existing ones
                $this->storeFiles($request, $announcement);
            });

            return response()->json([
                'status'  => 1,
                'message' => 'Announcement updated successfully.',
                'data'    => $announcement->fresh()->load(self::RELATIONS),
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * DELETE /admin/announcements/{announcement}
     */
    public function destroy(Announcement $announcement): JsonResponse
    {
        try {
            $this->authorize('delete', $announcement);

            DB::transaction(function () use ($announcement) {
                $announcement->load('announcement_files');

                foreach ($announcement->announcement_files as $file) {
                    if ($file->announcement_file) {
                        Storage::disk('public')->delete($file->announcement_file);
                    }
                }

                $announcement->delete();
            });

            return response()->json([
                'status'  => 1,
                'message' => 'Announcement deleted successfully.',
            ]);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Save the uploaded files of the request under the announcement.
     */
    private function storeFiles(AnnouncementRequest $request, Announcement $announcement): void
    {
        if (! $request->hasFile('announcement_files')) {
            return;
        }

        foreach ($request->file('announcement_files') as $file) {
            $announcement->announcement_files()->create([
                'file_name'         => $file->getClientOriginalName(),
                'announcement_file' => $file->store('announcements', 'public'),
            ]);
        }
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'You are not authorized to perform this action.',
        ], 403);
    }

    private function serverError(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status'  => 0,
            'message' => 'server error',
        ], 500);
    }
}