<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class PersonalAccessToken extends SanctumPersonalAccessToken
{
    protected $table = 'seguridad.personal_access_tokens';
}
