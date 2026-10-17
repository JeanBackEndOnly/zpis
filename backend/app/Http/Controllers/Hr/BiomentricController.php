<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\EnrollFaceRequest;
use App\Http\Requests\Hr\EnrollFingerprintRequest;
use App\Models\AuditLog;
use App\Models\EmployeeInformation;
use App\Models\User;
use App\Services\Biometrics\FaceMatcher;
use App\Services\Biometrics\FingerprintMatcher;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Employee Profile -> Biometrics tab (enroll / re-enroll / revoke)
 * and the Biometric Verify page (identify who a fingerprint or face belongs to).
 *
 * HR can enroll, re-enroll and revoke the biometrics of every role (it is a tab of the
 * employee profile: UserPolicy::viewProfile / updateProfile), and can identify any enrolled fingerprint or face.
 *
 * The raw biometric data is never returned by any endpoint here.
 */
class BiomentricController extends Controller
{
    use AuthorizesRequests;

    // Value of audit_logs.module for every biometric action
    private const AUDIT_MODULE = 'biometrics';

    // type => columns on the users table
    private const COLUMNS = [
        'fingerprint' => ['data' => 'fingerprint_template', 'at' => 'fingerprint_enrolled_at', 'by' => 'fingerprint_enrolled_by'],
        'face'        => ['data' => 'face_descriptor',      'at' => 'face_enrolled_at',        'by' => 'face_enrolled_by'],
    ];

    /**
     * Status of both biometrics for one employee.
     */
    public function show(User $user): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('viewProfile', $user);

            return $this->statusResponse($user, 'Biometric status retrieved successfully.');
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Enroll (or re-enroll) the fingerprint: 3 to 5 scans of the same finger.
     */
    public function enrollFingerprint(EnrollFingerprintRequest $request, User $user): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('updateProfile', $user);

            $this->enroll($request, $user, 'fingerprint', [
                'format' => 'png',
                'samples' => array_values($request->validated('samples')),
            ]);

            return $this->statusResponse($user->fresh(), $user->full_name . "'s fingerprint has been enrolled successfully.");
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Enroll (or re-enroll) the face: 3 to 5 captures (128-number descriptors).
     */
    public function enrollFace(EnrollFaceRequest $request, User $user): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('updateProfile', $user);

            $descriptors = array_map(
                fn (array $d) => array_map('floatval', array_values($d)),
                array_values($request->validated('descriptors'))
            );

            $this->enroll($request, $user, 'face', ['descriptors' => $descriptors]);

            return $this->statusResponse($user->fresh(), $user->full_name . "'s face has been enrolled successfully.");
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Revoke a biometric: the stored data is deleted.
     */
    public function revoke(Request $request, User $user, string $type): JsonResponse
    {
        try {
            $this->authorize('manage', EmployeeInformation::class);
            $this->authorize('updateProfile', $user);

            $columns = self::COLUMNS[$type] ?? null;
            if ($columns === null) {
                return response()->json(['status' => 0, 'message' => 'Unknown biometric type.'], 404);
            }

            if ($user->{$columns['at']} === null) {
                return response()->json([
                    'status' => 0,
                    'message' => "This employee has no enrolled {$type} to revoke.",
                ], 422);
            }

            DB::transaction(function () use ($request, $user, $type, $columns) {
                $enrolledAt = $user->{$columns['at']}?->toIso8601String();

                $user->forceFill([
                    $columns['data'] => null,
                    $columns['at'] => null,
                    $columns['by'] => null,
                ])->save();

                $this->audit($request, 'revoked', $user, ["{$type}_enrolled_at" => $enrolledAt], ["{$type}_enrolled_at" => null]);
            });

            return $this->statusResponse($user->fresh(), "{$user->full_name}'s {$type} has been revoked.");
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Biometric Verify (face): who does this face belong to?
     * Body: { "descriptor": [128 numbers] }
     */
    public function identifyFace(Request $request, FaceMatcher $matcher): JsonResponse
    {
        try {
            $this->authorize('viewAny', User::class);

            $data = $request->validate([
                'descriptor'   => ['required', 'array', 'size:128'],
                'descriptor.*' => ['required', 'numeric', 'between:-5,5'],
            ]);

            $candidates = User::query()
                ->active()
                ->whereNotNull('face_enrolled_at')
                ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'email', 'user_role', 'face_descriptor']);

            $match = $matcher->identify(array_map('floatval', $data['descriptor']), $candidates);

            if ($match === null) {
                return $this->identifyResponse(null, null);
            }

            // 0 distance = 100. At the strictness limit the score is still shown honestly.
            $score = max(0, min(100, (int) round((1 - $match['distance']) * 100)));

            return $this->identifyResponse($match['user'], $score);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Biometric Verify (fingerprint): who does this fingerprint belong to?
     * Body: { "probe": "<base64 PNG>" }
     */
    public function identifyFingerprint(Request $request, FingerprintMatcher $matcher): JsonResponse
    {
        try {
            $this->authorize('viewAny', User::class);

            if (! $matcher->configured()) {
                return response()->json([
                    'status' => 0,
                    'message' => 'Fingerprint matching is not set up on the server yet. Set FINGERPRINT_MATCHER_URL in the backend .env file.',
                ], 503);
            }

            $data = $request->validate([
                'probe' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:800000'],
            ]);

            $candidates = User::query()
                ->active()
                ->whereNotNull('fingerprint_enrolled_at')
                ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'email', 'user_role', 'fingerprint_template']);

            $match = $matcher->identify($data['probe'], $candidates);

            if ($match === null) {
                return $this->identifyResponse(null, null);
            }

            $user = $candidates->firstWhere('id', $match['user_id']);

            return $this->identifyResponse($user, $match['score'] !== null ? (int) round($match['score']) : null);
        } catch (AuthorizationException $e) {
            return $this->forbidden();
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Illuminate\Http\Client\RequestException | \Illuminate\Http\Client\ConnectionException $e) {
            Log::error($e->getMessage(), ['exception' => $e]);

            return response()->json([
                'status' => 0,
                'message' => 'The fingerprint matching service could not be reached.',
            ], 502);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /** Save the biometric, record who enrolled it and when, and write the audit row. */
    private function enroll(Request $request, User $user, string $type, array $data): void
    {
        $columns = self::COLUMNS[$type];

        DB::transaction(function () use ($request, $user, $type, $columns, $data) {
            $previous = $user->{$columns['at']}?->toIso8601String();
            $now = now();

            $user->forceFill([
                $columns['data'] => $data,
                $columns['at'] => $now,
                $columns['by'] => $request->user()->id,
                'biometric_consent_at' => $now, // the form requires the consent box to be ticked
            ])->save();

            $this->audit(
                $request,
                $previous ? 're-enrolled' : 'enrolled',
                $user,
                $previous ? ["{$type}_enrolled_at" => $previous] : [],
                ["{$type}_enrolled_at" => $now->toIso8601String()]
            );
        });
    }

    /** Audit rows never contain the biometric data itself, only that something changed. */
    private function audit(Request $request, string $action, User $user, array $old, array $new): void
    {
        $actor = $request->user();

        AuditLog::create([
            'user_id' => $actor->id,
            'user_role' => $actor->user_role,
            'action' => $action,
            'module' => self::AUDIT_MODULE,
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'old_values' => $old ?: null,
            'new_values' => $new,
            'is_override' => $actor->isAdmin(),
            'ip_address' => $request->ip(),
        ]);
    }

    private function status(User $user): array
    {
        $user->loadMissing('fingerprintEnrolledBy', 'faceEnrolledBy');

        $describe = fn (string $type, string $relation) => [
            'enrolled' => $user->{self::COLUMNS[$type]['at']} !== null,
            'enrolled_at' => $user->{self::COLUMNS[$type]['at']}?->toIso8601String(),
            'enrolled_by' => $user->{$relation} ? [
                'id' => $user->{$relation}->id,
                'name' => $user->{$relation}->full_name,
            ] : null,
        ];

        return [
            'fingerprint' => $describe('fingerprint', 'fingerprintEnrolledBy'),
            'face' => $describe('face', 'faceEnrolledBy'),
            'consent_at' => $user->biometric_consent_at?->toIso8601String(),
        ];
    }

    private function statusResponse(User $user, string $message): JsonResponse
    {
        return response()->json([
            'status' => 1,
            'message' => $message,
            'data' => $this->status($user),
        ], 200);
    }

    private function identifyResponse(?User $user, ?int $score): JsonResponse
    {
        if ($user === null) {
            return response()->json([
                'status' => 1,
                'message' => 'No matching employee was found.',
                'data' => ['matched' => false, 'employee' => null, 'score' => null],
            ], 200);
        }

        return response()->json([
            'status' => 1,
            'message' => 'Employee identified.',
            'data' => [
                'matched' => true,
                'score' => $score,
                'employee' => [
                    'id' => $user->id,
                    'full_name' => $user->full_name,
                    'email' => $user->email,
                    'user_role' => $user->user_role,
                    'employment_id' => EmployeeInformation::where('user_id', $user->id)->value('employment_id'),
                ],
            ],
        ], 200);
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'status' => 0,
            'message' => 'You are not authorized to perform this action.',
        ], 403);
    }

    private function serverError(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status' => 0,
            'message' => 'server error',
        ], 500);
    }
}