<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Admin and HR can list accounts.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    /**
     * Admin can view any account.
     * HR can only view Employee, Head, and Payroll accounts.
     */
    public function view(User $user, User $model): bool
    {
        return $user->isAdmin()
            || ($user->isHr() && in_array($model->user_role, User::HR_MANAGEABLE_ROLES, true));
    }

    /**
     * Admin and HR can create accounts.
     * Which roles they may assign is enforced in UsersRequest.
     */
    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    /**
     * Same rule as view: admin any account, HR only Employee/Head/Payroll.
     */
    public function update(User $user, User $model): bool
    {
        return $this->view($user, $model);
    }

    /**
     * Employee profile (personal info, employment details, leave credits, biometrics).
     * Admin and HR can view the profile of ANY role, including Admin and HR, because the
     * profile holds the employment information HRIS must keep. This is separate from
     * view(), which still limits HR's account management to Employee, Head and Payroll.
     */
    public function viewProfile(User $user, User $model): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    /**
     * Same rule as viewProfile: HR can update the profile of any role.
     */
    public function updateProfile(User $user, User $model): bool
    {
        return $this->viewProfile($user, $model);
    }

    /**
     * Only admin can archive accounts, and never their own.
     */
    public function archive(User $user, User $model): bool
    {
        return $user->isAdmin() && ! $user->is($model);
    }
}