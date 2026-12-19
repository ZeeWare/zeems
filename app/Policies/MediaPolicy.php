<?php

namespace App\Policies;

use App\Auth\Permission;
use App\Models\Media;
use App\Models\User;

/** Editors and admins manage every file; authors their own uploads. */
class MediaPolicy
{
    public function update(User $user, Media $media): bool
    {
        return $user->can(Permission::MEDIA_MANAGE_ANY)
            || ($user->can(Permission::MEDIA_UPLOAD) && (int) $media->uploaded_by === (int) $user->id);
    }

    public function delete(User $user, Media $media): bool
    {
        return $this->update($user, $media);
    }
}
