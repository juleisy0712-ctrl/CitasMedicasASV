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
     * Devuelve el rol del usuario y los ids que le corresponden en
     * medicos / pacientes / administradores (null si no aplica).
     * Business lo usa para verificar la pertenencia de las citas.
     */
    public function perfil(Request $request, Response $response, array $args): Response
    {
        $eloquent = $this->container->get('eloquent');
        $usuario = User::find((int) $args['id']);
        if ($usuario === null) {
            return $this->json($response, ['error' => 'Usuario no encontrado.'], 404);
        }

        $idDe = fn (string $tabla) => $eloquent->table($tabla)->where('usuario_id', $usuario->id)->value('id');

        return $this->json($response, [
            'data' => [
                'usuario_id' => $usuario->id,
                'rol_id' => $usuario->rol_id,
                'medico_id' => $idDe('medicos'),
                'paciente_id' => $idDe('pacientes'),
                'administrador_id' => $idDe('administradores'),
            ],
        ], 200);
    }

    private function json(Response $response, array $payload, int $status): Response
    {
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}
