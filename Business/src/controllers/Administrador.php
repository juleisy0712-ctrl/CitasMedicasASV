<?php

declare(strict_types=1);

namespace App\controllers;

use App\Services\DataService;
use App\Validators\AdministradorValidator;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * CRUD de administrativos (RF-03). Todas las rutas son solo para Admin.
 */
final class Administrador
{
    public function __construct(private ContainerInterface $container)
    {
    }

    public function read(Request $request, Response $response, array $args): Response
    {
        if (isset($args['id']) && ($errors = (new AdministradorValidator())->validateId($args['id'])) !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }
        $path = isset($args['id']) ? 'administradores/' . (int) $args['id'] : 'administradores';

        return $this->ejecutar($response, fn () => $this->data()->get($path));
    }

    public function filter(Request $request, Response $response, array $args): Response
    {
        $offset = filter_var($args['offset'] ?? null, FILTER_VALIDATE_INT);
        $limit = filter_var($args['limit'] ?? null, FILTER_VALIDATE_INT);
        if ($offset === false || $offset < 0 || $limit === false || $limit < 1 || $limit > 100) {
            return $this->json($response, ['errors' => [
                'paginacion' => 'El offset debe ser mayor o igual a 0 y el límite debe estar entre 1 y 100.',
            ]], 422);
        }
        $params = array_intersect_key($request->getQueryParams(), ['nombre' => true]);

        return $this->ejecutar($response, fn () => $this->data()->get(
            "administradores/filter/{$offset}/{$limit}",
            $params
        ));
    }

    public function create(Request $request, Response $response, array $args): Response
    {
        $data = $this->cuerpo($request);
        if ($data === null) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        $errors = (new AdministradorValidator())->validateCreate($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        return $this->ejecutar($response, fn () => $this->data()->post('administradores', $this->aJson($data)));
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $validator = new AdministradorValidator();
        $errors = $validator->validateId($args['id'] ?? null);
        $data = $this->cuerpo($request);
        if ($data === null) {
            $errors['body'] = 'Debe enviar un objeto JSON válido.';
        } else {
            $errors += $validator->validateUpdate($data);
        }
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        return $this->ejecutar($response, fn () => $this->data()->put(
            'administradores/' . (int) $args['id'],
            $this->aJson($data)
        ));
    }

    /** CA-3: un administrativo no puede eliminarse a sí mismo. */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $errors = (new AdministradorValidator())->validateId($args['id'] ?? null);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        try {
            $upstream = $this->data()->get('administradores/' . (int) $args['id']);
            if ($upstream->getStatusCode() !== 200) {
                return $this->reenviar($response, $upstream);
            }

            $administrador = json_decode((string) $upstream->getBody(), true)['data'] ?? [];
            if ((int) ($administrador['usuario_id'] ?? 0) === (int) $request->getAttribute('usuario_id')) {
                return $this->json($response, ['error' => 'No puede eliminar su propio usuario administrativo.'], 403);
            }

            return $this->reenviar($response, $this->data()->delete('administradores/' . (int) $args['id']));
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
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
            return $this->reenviar($response, $llamada());
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    private function reenviar(Response $response, Response $upstream): Response
    {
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
