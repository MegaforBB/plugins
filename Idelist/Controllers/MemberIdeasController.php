<?php

declare(strict_types=1);

namespace Plugins\Idelist\Controllers;

use App\Controllers\MemberController;

/** /member/{kullanıcı}/ideas — çekirdek profil sayfası altyapısını (extraSection) kullanır. */
class MemberIdeasController extends MemberController
{
    public function ideas(string $username): string
    {
        return $this->extraSection($username, 'ideas');
    }
}
