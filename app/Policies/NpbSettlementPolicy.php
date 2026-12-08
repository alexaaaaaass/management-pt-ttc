<?php

namespace App\Policies;

use App\Models\User;
use App\Models\NpbSettlement;
use Illuminate\Auth\Access\HandlesAuthorization;

class NpbSettlementPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_npb::settlement');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, NpbSettlement $npbSettlement): bool
    {
        return $user->can('view_npb::settlement');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('create_npb::settlement');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, NpbSettlement $npbSettlement): bool
    {
        return $user->can('update_npb::settlement');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, NpbSettlement $npbSettlement): bool
    {
        return $user->can('delete_npb::settlement');
    }

    /**
     * Determine whether the user can bulk delete.
     */
    public function deleteAny(User $user): bool
    {
        return $user->can('delete_any_npb::settlement');
    }

    /**
     * Determine whether the user can permanently delete.
     */
    public function forceDelete(User $user, NpbSettlement $npbSettlement): bool
    {
        return $user->can('force_delete_npb::settlement');
    }

    /**
     * Determine whether the user can permanently bulk delete.
     */
    public function forceDeleteAny(User $user): bool
    {
        return $user->can('force_delete_any_npb::settlement');
    }

    /**
     * Determine whether the user can restore.
     */
    public function restore(User $user, NpbSettlement $npbSettlement): bool
    {
        return $user->can('restore_npb::settlement');
    }

    /**
     * Determine whether the user can bulk restore.
     */
    public function restoreAny(User $user): bool
    {
        return $user->can('restore_any_npb::settlement');
    }

    /**
     * Determine whether the user can replicate.
     */
    public function replicate(User $user, NpbSettlement $npbSettlement): bool
    {
        return $user->can('replicate_npb::settlement');
    }

    /**
     * Determine whether the user can reorder.
     */
    public function reorder(User $user): bool
    {
        return $user->can('reorder_npb::settlement');
    }
}
