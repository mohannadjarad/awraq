<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;

class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->office_id !== null;
    }

    public function view(User $user, Client $client): bool
    {
        return $user->office_id !== null && $user->office_id === $client->office_id;
    }

    public function create(User $user): bool
    {
        return $user->office_id !== null;
    }

    public function update(User $user, Client $client): bool
    {
        return $user->office_id !== null && $user->office_id === $client->office_id;
    }

    public function delete(User $user, Client $client): bool
    {
        return $user->office_id !== null && $user->office_id === $client->office_id;
    }
}
