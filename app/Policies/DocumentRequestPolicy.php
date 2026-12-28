<?php

namespace App\Policies;

use App\Models\DocumentRequest;
use App\Models\User;

class DocumentRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->office_id !== null;
    }

    public function view(User $user, DocumentRequest $request): bool
    {
        return $user->office_id !== null && $user->office_id === $request->office_id;
    }

    public function create(User $user): bool
    {
        return $user->office_id !== null;
    }

    public function update(User $user, DocumentRequest $request): bool
    {
        return $user->office_id !== null && $user->office_id === $request->office_id;
    }

    public function manage(User $user, DocumentRequest $request): bool
    {
        return $user->office_id !== null && $user->office_id === $request->office_id;
    }

    public function download(User $user, DocumentRequest $request): bool
    {
        return $user->office_id !== null && $user->office_id === $request->office_id;
    }

    public function delete(User $user, DocumentRequest $request): bool
    {
        return $user->office_id !== null && $user->office_id === $request->office_id;
    }
}
