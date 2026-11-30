<?php

declare(strict_types=1);

namespace App\controllers;

use App\Models\AdministradorModel;
use App\Models\User;
use Illuminate\Database\QueryException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class Administrador
{
    public function __construct(private ContainerInterface $container)
    {
    }

    public function read(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');

        if (isset($args['id'])) {
            $administrador = $this->consultaBase()->where('administradores.id', (int) $args['id'])->first();
            if ($administrador === null) {
                return $this->json($response, ['error' => 'Administrativo no encontrado.'], 404);
            }
            return $this->json($response, ['data' => $administrador->toArray()], 200);
        }

        $administradores = $this->consultaBase()
            ->orderBy('administradores.nombre_completo')
            ->get()
            ->toArray();
        return $this->json($response, ['data' => $administradores], 200);
    }

    public function filter(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');

        $offset = filter_var($args['offset'] ?? 0, FILTER_VALIDATE_INT);
        $limit = filter_var($args['limit'] ?? 20, FILTER_VALIDATE_INT);
        if ($offset === false || $offset < 0 || $limit === false || $limit < 1 || $limit > 100) {
            return $this->json($response,
                ['error' => 'El offset debe ser mayor o igual a 0 y el límite debe estar entre 1 y 100'], 422);
        }

        $nombre = trim((string) ($request->getQueryParams()['nombre'] ?? ''));
        $query = $this->consultaBase();
        if ($nombre !== '') {
            $query->where('administradores.nombre_completo', 'like', "%{$nombre}%");
        }

        $total = (clone $query)->count('administradores.id');
        $administradores = $query
            ->orderBy('administradores.nombre_completo')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->toArray();

        return $this->json($response, [
            'data' => $administradores,
            'pagination' => ['offset' => $offset, 'limit' => $limit, 'total' => $total],
        ], 200);
    }

    /** Crea el usuario (rol Administrador) y el administrativo en una transacción. */
    public function create(Request $request, Response $response, array $args): Response
    {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];

        $nombre = trim((string) ($data['nombre_completo'] ?? ''));
        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        $errors = [];
        if ($nombre === '' || mb_strlen($nombre) > 150) {
            $errors['nombre_completo'] = 'Es obligatorio y debe tener máximo 150 caracteres.';
        }
        if ($username === '' || mb_strlen($username) > 50) {
            $errors['username'] = 'Es obligatorio y debe tener máximo 50 caracteres.';
        }
        if (mb_strlen($password) < 8) {
            $errors['password'] = 'Debe tener al menos 8 caracteres.';
        }
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        try {
            $eloquent = $this->container->get('eloquent');
            $administrador = $eloquent->connection()->transaction(
                static function () use ($nombre, $username, $password): AdministradorModel {
                    $rolId = User::query()->from('roles')->where('nombre', 'Administrador')->value('id');
                    if ($rolId === null) {
                        throw new \RuntimeException('El rol Administrador no está configurado.');
                    }

                    $usuario = User::create([
                        'username' => $username,
                        'password' => password_hash($password, PASSWORD_DEFAULT),
                        'rol_id' => $rolId,
                        'activo' => true,
                    ]);

                    return AdministradorModel::create([
                        'usuario_id' => $usuario->id,
                        'nombre_completo' => $nombre,
                    ]);
                }
            );
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                return $this->json($response, ['error' => 'El nombre de usuario ya está registrado.'], 409);
            }
            throw $exception;
        }

        $creado = $this->consultaBase()->where('administradores.id', $administrador->id)->first();
        return $this->json($response, ['data' => $creado->toArray()], 201);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $eloquent = $this->container->get('eloquent');
        $administrador = AdministradorModel::find((int) $args['id']);
        if ($administrador === null) {
            return $this->json($response, ['error' => 'Administrativo no encontrado.'], 404);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];

        if (isset($data['nombre_completo'])) {
            $nombre = trim((string) $data['nombre_completo']);
            if ($nombre === '' || mb_strlen($nombre) > 150) {
                return $this->json($response, ['errors' => ['nombre_completo' => 'Nombre completo inválido.']], 422);
            }
            $administrador->nombre_completo = $nombre;
        }

        try {
            $eloquent->connection()->transaction(static function () use ($administrador, $data): void {
                if (isset($data['username'])) {
                    $usuario = User::find($administrador->usuario_id);
                    $usuario->username = trim((string) $data['username']);
                    $usuario->save();
                }
                $administrador->save();
            });
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                return $this->json($response, ['error' => 'El nombre de usuario ya está registrado.'], 409);
            }
            throw $exception;
        }

        $actualizado = $this->consultaBase()->where('administradores.id', $administrador->id)->first();
        return $this->json($response, ['data' => $actualizado->toArray()], 200);
    }

    /** Elimina el administrativo y su usuario en una transacción. */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $eloquent = $this->container->get('eloquent');
        $administrador = AdministradorModel::find((int) $args['id']);
        if ($administrador === null) {
            return $this->json($response, ['error' => 'Administrativo no encontrado.'], 404);
        }

        $eloquent->connection()->transaction(static function () use ($administrador): void {
            $usuarioId = $administrador->usuario_id;
            $administrador->delete();
            User::find($usuarioId)?->delete();
        });

        return $this->json($response, ['message' => 'Administrativo eliminado exitosamente.'], 200);
    }

    /** Administrativos con su username (nunca la contraseña). */
    private function consultaBase()
    {
        return AdministradorModel::query()
            ->select([
                'administradores.id',
                'administradores.usuario_id',
                'administradores.nombre_completo',
                'usuarios.username',
            ])
            ->join('usuarios', 'administradores.usuario_id', '=', 'usuarios.id');
    }

    private function json(Response $response, array $payload, int $status): Response
    {
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}
