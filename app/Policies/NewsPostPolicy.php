<?php

namespace App\Policies;

use App\Models\NewsPost;
use App\Models\User;

class NewsPostPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('news.manage');
    }

    public function view(User $user, NewsPost $newsPost): bool
    {
        return $user->can('news.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('news.manage');
    }

    public function update(User $user, NewsPost $newsPost): bool
    {
        return $user->can('news.manage');
    }

    public function delete(User $user, NewsPost $newsPost): bool
    {
        return $user->can('news.manage');
    }

    public function restore(User $user, NewsPost $newsPost): bool
    {
        return $user->can('news.manage');
    }

    public function forceDelete(User $user, NewsPost $newsPost): bool
    {
        return false;
    }
}
