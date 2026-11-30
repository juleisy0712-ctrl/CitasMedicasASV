<?php

declare(strict_types=1);

namespace App\controllers;

use App\Models\User;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class Usuario
{
    public function __construct(private ContainerInterface $container)
    {
    }

    /**
     * Devuelve el rol del usuario, su nombre completo y los ids que le
     * corresponden en medicos / pacientes / administradores (null si no aplica).
     * Business lo usa para verificar la pertenencia de las citas.
     */
    public function perfil(Request $request, Response $response, array $args): Response
    {
        $eloquent = $this->container->get('eloquent');
        $usuario = User::find((int) $args['id']);
        if ($usuario === null) {
            return $this->json($response, ['error' => 'Usuario no encontrado.'], 404);
        }

        $registros = [];
        foreach (['medicos' => 'medico_id', 'pacientes' => 'paciente_id', 'administradores' => 'administrador_id'] as $tabla => $campo) {
            $registros[$campo] = $eloquent->table($tabla)->where('usuario_id', $usuario->id)->first(['id', 'nombre_completo']);
        }
        $nombre = collect($registros)->filter()->first()?->nombre_completo;

        return $this->json($response, [
            'data' => [
                'usuario_id' => $usuario->id,
                'username' => $usuario->username,
                'rol_id' => $usuario->rol_id,
                'nombre_completo' => $nombre,
                'medico_id' => $registros['medico_id']?->id,
                'paciente_id' => $registros['paciente_id']?->id,
                'administrador_id' => $registros['administrador_id']?->id,
            ],
        ], 200);
    }

    /** Cambio de la contraseña propia: verifica la actual antes de guardar la nueva. */
    public function cambiarPassword(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $usuario = User::find((int) $args['id']);
        if ($usuario === null) {
            return $this->json($response, ['error' => 'Usuario no encontrado.'], 404);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $actual = (string) ($data['password_actual'] ?? '');
        $nueva = (string) ($data['password_nueva'] ?? '');

        if (!password_verify($actual, (string) $usuario->password)) {
            return $this->json($response, ['errors' => ['password_actual' => 'La contraseña actual es incorrecta.']], 422);
        }
        if (mb_strlen($nueva) < 8) {
            return $this->json($response, ['errors' => ['password_nueva' => 'Debe tener al menos 8 caracteres.']], 422);
        }
        if (password_verify($nueva, (string) $usuario->password)) {
            return $this->json($response, ['errors' => ['password_nueva' => 'Debe ser distinta de la contraseña actual.']], 422);
        }

        $usuario->password = password_hash($nueva, PASSWORD_DEFAULT);
        $usuario->save();

        return $this->json($response, ['message' => 'Contraseña actualizada correctamente.'], 200);
    }

    /** Reseteo hecho por el Admin: asigna una contraseña temporal. */
    public function resetPassword(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $usuario = User::find((int) $args['id']);
        if ($usuario === null) {
            return $this->json($response, ['error' => 'Usuario no encontrado.'], 404);
        }

        $data = $request->getParsedBody();
        $password = is_array($data) ? (string) ($data['password'] ?? '') : '';
        if (mb_strlen($password) < 8) {
            return $this->json($response, ['errors' => ['password' => 'Debe tener al menos 8 caracteres.']], 422);
        }

        $usuario->password = password_hash($password, PASSWORD_DEFAULT);
        $usuario->tkRef = null; // obliga a iniciar sesión de nuevo
        $usuario->save();

        return $this->json($response, ['message' => 'Contraseña reseteada correctamente.'], 200);
    }

    private function json(Response $response, array $payload, int $status): Response
    {
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}
