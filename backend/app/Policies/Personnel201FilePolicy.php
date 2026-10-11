<?php

namespace App\Policies;

use App\Models\Personnel201File;
use App\Models\User;

class Personnel201FilePolicy
{
    // Admin and HR keep the employees' 201 files
    public function manage(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_HR);
    }

    public function viewAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function view(User $user, Personnel201File $file): bool
    {
        return $this->manage($user);
    }

    // Head and Employee: My 201 File. They may only view / download documents of their OWN 201 file.
    public function viewOwn(User $user, Personnel201File $file): bool
    {
        if (! $user->isHead() && ! $user->isEmployee()) {
            return false;
        }

        $owner = $file->employee_information()->value('user_id');

        return $owner !== null && (int) $owner === (int) $user->id;
    }

    // Head: add a document to their OWN 201 file (the controller always uses the signed-in
    // Head's own employee record). Replace / edit / remove stay with Admin and HR.
    public function createOwn(User $user): bool
    {
        return $user->isHead();
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    // Edit details or replace the file (the old file is kept as version history)
    public function update(User $user, Personnel201File $file): bool
    {
        return $this->manage($user);
    }

    // Remove with reason (archive). Protected documents need an admin.
    public function delete(User $user, Personnel201File $file): bool
    {
        if (! $this->manage($user)) {
            return false;
        }

        return $file->is_protected ? $user->isAdmin() : true;
    }

    // Permanent purge (with a logged reason): admin only
    public function purge(User $user, Personnel201File $file): bool
    {
        return $user->isAdmin();
    }
}