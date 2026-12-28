<?php

namespace App\Policies;

use App\Models\Template;
use App\Models\User;

class TemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->office_id !== null;
    }

    public function view(User $user, Template $template): bool
    {
        if ($user->office_id === null) {
            return false;
        }

        return $template->is_system || $template->office_id === $user->office_id;
    }

    public function create(User $user): bool
    {
        return $user->office_id !== null;
    }

    public function update(User $user, Template $template): bool
    {
        return $template->canBeEditedBy($user);
    }

    public function delete(User $user, Template $template): bool
    {
        return $template->canBeEditedBy($user);
    }
}
