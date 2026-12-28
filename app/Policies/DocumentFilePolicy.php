<?php

namespace App\Policies;

use App\Models\DocumentFile;
use App\Models\User;

class DocumentFilePolicy
{
    public function download(User $user, DocumentFile $file): bool
    {
        return $user->office_id !== null && $user->office_id === $file->office_id;
    }
}
