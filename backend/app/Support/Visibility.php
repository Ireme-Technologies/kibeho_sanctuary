<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

/**
 * Who sees unpublished items. Only the admin screens (which send X-Admin-View) list them,
 * and only for staff. Public pages show visitors' view to everyone, signed in or not.
 */
class Visibility
{
    public static function seesDrafts(): bool
    {
        return request()->header('X-Admin-View') === '1'
            && (bool) Auth::guard('web')->user()?->isStaff();
    }
}
