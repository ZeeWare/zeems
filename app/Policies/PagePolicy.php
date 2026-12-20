<?php

namespace App\Policies;

use App\Auth\Permission;
use App\Models\Page;
use App\Models\User;

/**
 * Editors and admins may change any page. Authors may change their own pages
 * until they are published: after that an editor has to make the changes,
 * so nothing goes live without review. A user limited to some languages
 * changes only pages in those.
 */
class PagePolicy
{
    public function update(User $user, Page $page): bool
    {
        return $user->canWriteLanguage($page->locale)
            && ($user->can(Permission::PAGES_EDIT_ANY) || $this->ownUnpublished($user, $page));
    }

    public function delete(User $user, Page $page): bool
    {
        return $this->update($user, $page) && ! ($page->is_home && $page->isPublished());
    }

    private function ownUnpublished(User $user, Page $page): bool
    {
        return $user->can(Permission::PAGES_CREATE)
            && (int) $page->author_id === (int) $user->id
            && $page->status !== Page::STATUS_PUBLISHED;
    }
}
