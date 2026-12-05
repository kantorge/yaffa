<?php

namespace App\Policies;

use App\Models\InflationRate;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class InflationRatePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, InflationRate $inflationRate): bool
    {
        return $user->id === $inflationRate->user_id;
    }

    public function delete(User $user, InflationRate $inflationRate): bool
    {
        return $user->id === $inflationRate->user_id;
    }
}
