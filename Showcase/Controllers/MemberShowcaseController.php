<?php

declare(strict_types=1);

namespace Plugins\Showcase\Controllers;

use App\Controllers\MemberController;

/** /member/{kullanıcı}/vitrin — çekirdek profil sayfası altyapısını (extraSection) kullanır. */
class MemberShowcaseController extends MemberController
{
    public function items(string $username): string
    {
        return $this->extraSection($username, 'showcase');
    }
}
