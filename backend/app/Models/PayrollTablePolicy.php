<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The payroll tables (contribution, tax, rate, deduction types, earning types):
 * Admin maintains them, Payroll can only look at them (role matrix: "tables view only").
 * HR, Head and Employee have no access. A row that is in use is never deleted: it is retired with an end date.
 * Only a row that has not started yet can be removed (the service checks that).
 * Each table has its own small policy class that extends this one, so Laravel finds it by the model name.
 */
abstract class PayrollTablePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    public function view(User $user, Model $row): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Model $row): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Model $row): bool
    {
        return $user->isAdmin();
    }
}