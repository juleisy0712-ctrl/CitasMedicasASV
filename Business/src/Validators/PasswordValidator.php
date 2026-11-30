<?php
declare (strict_types=1);

namespace App\Validators;

use Respect\Validation\ValidatorBuilder as v;

final class PasswordValidator {
    private const MENSAJE_SEGURIDAD = 'Debe tener entre 8 y 64 caracteres, incluir mayúscula, minúscula, número y un símbolo especial (#$@*).';

    private function reglaSegura() {
        return v::stringType()
            ->notBlank()
            ->length(v::between(8, 64))
            ->regex('/^(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[#$@*])[\s\S]{8,64}$/');
    }

    // Cambiar mi contraseña: la actual, una nueva segura y que la confirmación coincida
    public function validateCambio(array $data): array {
        $errores = [];
        $actual = $data['password_actual'] ?? null;
        $nueva = $data['password_nueva'] ?? null;
        $confirmacion = $data['password_confirmacion'] ?? null;

        foreach (array_diff(array_keys($data), ['password_actual', 'password_nueva', 'password_confirmacion']) as $campo) {
            $errores[$campo] = 'Este campo no se puede enviar.';
        }

        if (v::stringType()->notBlank()->validate($actual)->hasFailed()) {
            $errores['password_actual'] = 'La contraseña actual es obligatoria.';
        }
        if ($this->reglaSegura()->validate($nueva)->hasFailed()) {
            $errores['password_nueva'] = 'La nueva contraseña ' . lcfirst(self::MENSAJE_SEGURIDAD);
        } elseif ($nueva === $actual) {
            $errores['password_nueva'] = 'La nueva contraseña debe ser distinta de la actual.';
        }
        if (!is_string($confirmacion) || $confirmacion !== $nueva) {
            $errores['password_confirmacion'] = 'La confirmación no coincide con la nueva contraseña.';
        }

        return $errores;
    }

    // Reseteo del admin: solo valido la contraseña temporal
    public function validateReset(array $data): array {
        $errores = [];

        foreach (array_diff(array_keys($data), ['password']) as $campo) {
            $errores[$campo] = 'Este campo no se puede enviar.';
        }
        if ($this->reglaSegura()->validate($data['password'] ?? null)->hasFailed()) {
            $errores['password'] = 'La contraseña temporal ' . lcfirst(self::MENSAJE_SEGURIDAD);
        }

        return $errores;
    }
}
