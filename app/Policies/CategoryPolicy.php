<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CategoryPolicy extends MenuEditingPolicy
{
    /** Only empty categories can be deleted ("Move dishes out to delete"). */
    public function delete(User $user, Model $record): bool
    {
        /** @var Category $record */
        return $this->allowed($user) && ! $record->dishes()->withTrashed()->exists();
    }

    /** Bulk delete is off: each category is checked on its own. */
    public function deleteAny(User $user): bool
    {
        return false;
    }
}
