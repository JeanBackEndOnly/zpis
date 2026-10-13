<?php

namespace App\Http\Controllers;

use App\Http\Requests\Account\ChangePasswordRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Account Settings for the signed-in user (every role): profile + change password,
 * plus their own leave credits (read only, so every employee knows their balance).
 */
class AccountController extends Controller
{
    // Fields only an admin may change on their own profile. Everyone else edits the contact number only.
    private const ADMIN_EDITABLE = ['first_name', 'middle_name', 'last_name', 'suffix', 'email'];

    // Leave types that have credits (shown in this order)
    private const CREDIT_TYPES = ['vacation', 'sick', 'special', 'others'];

    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'status'  => 1,
            'message' => 'Profile retrieved successfully.',
            'data'    => $this->payload($request->user()),
        ]);
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $allowed = $user->isAdmin()
            ? array_merge(self::ADMIN_EDITABLE, ['contact'])
            : ['contact'];

        $data = collect($request->validated())->only($allowed)->all();

        $user->fill($data);
        $changes = $user->getDirty();

        if ($changes) {
            $old = collect($changes)->mapWithKeys(fn ($v, $k) => [$k => $user->getOriginal($k)])->all();
            $user->save();

            AuditTrail::record($request, 'accounts', 'profile_updated', $user, $old, $changes);
        }

        return response()->json([
            'status'  => 1,
            'message' => $changes ? 'Your profile has been updated.' : 'No changes were made.',
            'data'    => $this->payload($user->fresh()),
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($request->input('current_password'), $user->password)) {
            return response()->json([
                'message' => 'The current password is incorrect.',
                'errors'  => ['current_password' => ['The current password is incorrect.']],
            ], 422);
        }

        // The model's "hashed" cast hashes this automatically
        $user->password = $request->input('password');
        $user->save();

        // Sign out every other device / browser, keep this one
        $currentTokenId = $user->currentAccessToken()?->id;
        $user->tokens()
            ->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))
            ->delete();

        // Never store the password itself, only the fact that it changed
        AuditTrail::record($request, 'accounts', 'password_changed', $user);

        return response()->json([
            'status'  => 1,
            'message' => 'Your password has been changed. Other devices were signed out.',
        ]);
    }

    private function payload(User $user): array
    {
        $user->loadMissing([
            'employee_information.department',
            'employee_information.unit_section',
            'employee_information.position',
            'employee_information.leaveCredits',
        ]);
        $info = $user->employee_information;

        // Own leave credits, read only (HR / admin edit them in the employee profile).
        // total = everything earned so far (used + remaining); credits add up every year.
        $credits = $info ? $info->leaveCredits->keyBy('leave_type') : collect();

        $leaveCredits = collect(self::CREDIT_TYPES)->map(function (string $type) use ($credits) {
            $credit = $credits->get($type);
            $used = (float) ($credit?->used ?? 0);
            $remaining = (float) ($credit?->remaining ?? 0);

            return [
                'leave_type' => $type,
                'used'       => $used,
                'remaining'  => $remaining,
                'total'      => $used + $remaining,
            ];
        })->values()->all();

        return [
            'id'          => $user->id,
            'first_name'  => $user->first_name,
            'middle_name' => $user->middle_name,
            'last_name'   => $user->last_name,
            'suffix'      => $user->suffix,
            'full_name'   => $user->full_name,
            'email'       => $user->email,
            'contact'     => $user->contact,
            'user_role'   => $user->user_role,
            'status'      => $user->status,
            'employment_id' => $info?->employment_id,
            'department'    => $info?->department?->department_name,
            'unit_section'  => $info?->unit_section?->unit_section_name,
            'position'      => $info?->position?->position_title,
            'leave_credits' => $leaveCredits,
            // Which fields this user is allowed to edit (the frontend locks the rest)
            'editable'      => $user->isAdmin()
                ? array_merge(self::ADMIN_EDITABLE, ['contact'])
                : ['contact'],
        ];
    }
}