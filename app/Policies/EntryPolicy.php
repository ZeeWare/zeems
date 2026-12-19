<?php

namespace App\Policies;

use App\Auth\Permission;
use App\Models\Entry;
use App\Models\Page;
use App\Models\User;

/** The same rules as for pages: authors change their own entries until they are published. */
class EntryPolicy
{
    public function update(User $user, Entry $entry): bool
    {
        return $user->canWriteLanguage($entry->locale) && ($user->can(Permission::PAGES_EDIT_ANY)
            || ($user->can(Permission::PAGES_CREATE)
                && (int) $entry->author_id === (int) $user->id
                && $entry->status !== Page::STATUS_PUBLISHED));
    }

    public function delete(User $user, Entry $entry): bool
    {
        return $this->update($user, $entry);
    }
}
