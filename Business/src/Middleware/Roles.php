<?php

declare(strict_types=1);

namespace App\Middleware;

// Ids de los roles de la tabla roles
final class Roles
{
    public const ADMIN = 1;
    public const MEDICO = 2;
    public const PACIENTE = 3;

    public const TODOS = [self::ADMIN, self::MEDICO, self::PACIENTE];
}
