<?php

declare(strict_types=1);

namespace Plugins\Blog\Controllers;

use App\Controllers\MemberController;

/** /member/{kullanıcı}/blog — çekirdek profil sayfası altyapısını (extraSection) kullanır. */
class MemberBlogController extends MemberController
{
    public function posts(string $username): string
    {
        return $this->extraSection($username, 'blog');
    }
}
