<?php
declare (strict_types=1);

namespace App\Validators;

use Respect\Validation\ValidatorBuilder as v;

final class AdministradorValidator {
    private function reglas(): array {
        return [
            'nombre_completo' => [
                'regla' => v::stringType()
                    ->notBlank()
                    ->length(v::between(11, 150))
                    ->regex('/^[A-Za-zÑñÁÉÍÓÚáéíóú]{2,}(?: [A-Za-zÑñÁÉÍÓÚáéíóú]{2,}){1,3}$/u'),
                'mensaje' => 'El nombre completo es obligatorio y debe tener entre 11 y 150 caracteres, solo letras y espacios.',
            ],
            'username' => [
                'regla' => v::stringType()
                    ->notBlank()
                    ->length(v::between(8, 16))
                    ->regex('/^[a-z0-9]{8,64}$/'),
                'mensaje' => 'El username es obligatorio, debe tener entre 8 y 16 caracteres y solo letras minúsculas y números, sin espacios.',
            ],
            'password' => [
                'regla' => v::stringType()
                    ->notBlank()
                    ->length(v::between(8, 64))
                    ->regex('/^(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[#$@*])[\s\S]{8,64}$/'),
                'mensaje' => 'La contraseña debe tener entre 8 y 64 caracteres, incluir mayúscula, minúscula, número y un símbolo especial (#$@*).',
            ],
        ];
    }

    /** Al crear todos los campos son obligatorios. */
    public function validateCreate(array $data): array {
        $errores = [];

        foreach (array_diff(array_keys($data), array_keys($this->reglas())) as $campo) {
            $errores[$campo] = 'Este campo no se puede enviar al crear un administrativo.';
        }
        foreach ($this->reglas() as $campo => $config) {
            if ($config['regla']->validate($data[$campo] ?? null)->hasFailed()) {
                $errores[$campo] = $config['mensaje'];
            }
        }

        return $errores;
    }

    /**
     * Al modificar solo se aceptan nombre_completo y username (al menos uno).
     * La contraseña se cambia con los endpoints de contraseña.
     */
    public function validateUpdate(array $data): array {
        $errores = [];
        $permitidos = ['nombre_completo', 'username'];

        if (array_key_exists('password', $data)) {
            $errores['password'] = 'La contraseña no se modifica aquí; use el reseteo de contraseña.';
        }
        foreach (array_diff(array_keys($data), [...$permitidos, 'password']) as $campo) {
            $errores[$campo] = 'Este campo no se puede actualizar en un administrativo.';
        }
        if (array_intersect(array_keys($data), $permitidos) === []) {
            $errores['body'] = 'Debe indicar al menos un campo válido para actualizar.';
        }

        $reglas = $this->reglas();
        foreach ($permitidos as $campo) {
            if (array_key_exists($campo, $data) && $reglas[$campo]['regla']->validate($data[$campo])->hasFailed()) {
                $errores[$campo] = $reglas[$campo]['mensaje'];
            }
        }

        return $errores;
    }

    public function validateId(mixed $id): array {
        $validado = filter_var($id, FILTER_VALIDATE_INT);
        if ($validado === false || $validado < 1) {
            return ['id' => 'Debe ser un entero positivo.'];
        }
        return [];
    }
}
