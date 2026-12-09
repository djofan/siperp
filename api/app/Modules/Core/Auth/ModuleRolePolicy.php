<?php

namespace App\Modules\Core\Auth;

class ModuleRolePolicy
{
    public static function allows(string $module, string $role): bool
    {
        if (! in_array($module, ['sip', 'lazsip', 'sarsip'], true)) {
            return true;
        }

        return $role === 'admin' || array_key_exists($role, config('modules.account_management.'.$module.'.roles', []));
    }
}
