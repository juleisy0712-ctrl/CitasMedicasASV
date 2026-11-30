<?php

declare(strict_types=1);

namespace App\controllers;

use App\Services\DataService;
use App\Validators\PasswordValidator;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Perfil y contraseñas (RF-05). Estas rutas están bajo /api/usuarios y no
 * bajo /api/auth, porque /api/auth no pasa por la validación del JWT.
 */
final class Usuario
{
    public function __construct(private ContainerInterface $container)
    {
    }

    /** GET /api/usuarios/perfil (todos): datos del usuario del token. */
    public function perfil(Request $request, Response $response, array $args): Response
    {
        return $this->ejecutar($response, fn () => $this->data()->get(
            'usuarios/perfil/' . (int) $request->getAttribute('usuario_id')
        ));
    }

    /** PATCH /api/usuarios/password (todos): el usuario se toma del token (sub). */
    public function cambiarPassword(Request $request, Response $response, array $args): Response
    {
        $data = $this->cuerpo($request);
        if ($data === null) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        $errors = (new PasswordValidator())->validateCambio($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        return $this->ejecutar($response, fn () => $this->data()->patch(
            'usuarios/password/' . (int) $request->getAttribute('usuario_id'),
            $this->aJson([
                'password_actual' => $data['password_actual'],
                'password_nueva' => $data['password_nueva'],
            ])
        ));
    }

    /** PATCH /api/usuarios/reset-password/{id} (Admin): id del usuario a resetear. */
    public function resetPassword(Request $request, Response $response, array $args): Response
    {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return $this->json($response, ['errors' => ['id' => 'Debe ser un entero positivo.']], 422);
        }
        if ($id === (int) $request->getAttribute('usuario_id')) {
            return $this->json($response, [
                'error' => 'Para su propia contraseña use la opción Cambiar contraseña.',
            ], 403);
        }

        $data = $this->cuerpo($request);
        if ($data === null) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }
        $errors = (new PasswordValidator())->validateReset($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        return $this->ejecutar($response, fn () => $this->data()->patch(
            'usuarios/reset-password/' . $id,
            $this->aJson(['password' => $data['password']])
        ));
    }

    private function data(): DataService
    {
        return $this->container->get(DataService::class);
    }

    private function cuerpo(Request $request): ?array
    {
        $request->getBody()->rewind();
        $data = json_decode((string) $request->getBody(), true);

        return is_array($data) ? $data : null;
    }

    private function aJson(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function ejecutar(Response $response, callable $llamada): Response
    {
        try {
            $upstream = $llamada();
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }

        $response->getBody()->write((string) $upstream->getBody());
        return $response
            ->withHeader('Content-Type', $upstream->getHeaderLine('Content-Type') ?: 'application/json; charset=utf-8')
            ->withStatus($upstream->getStatusCode());
    }

    private function json(Response $response, array $payload, int $status): Response
    {
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}
