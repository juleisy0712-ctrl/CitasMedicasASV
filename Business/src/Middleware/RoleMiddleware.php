<?php

declare(strict_types=1);

namespace App\Middleware;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Response as SlimResponse;

/**
 * Verifica que el rol del token (rol_id) esté entre los roles permitidos
 * para la ruta. Si no lo está responde 403.
 *
 * Además deja en la petición los atributos "usuario_id" y "rol_id" tomados
 * del token, para que los controladores verifiquen la pertenencia de los
 * datos sin confiar en ids enviados por el cliente.
 *
 * Uso en routes.php:
 *   $endpoint->get('/ruta', Controlador::class . ':metodo')
 *            ->add(new RoleMiddleware([Roles::ADMIN]));
 */
final class RoleMiddleware implements MiddlewareInterface
{
    /** @param int[] $rolesPermitidos */
    public function __construct(private array $rolesPermitidos)
    {
    }

    public function process(Request $request, RequestHandler $handler): Response
    {
        $token = $this->tokenDe($request);

        if ($token === null || ($token['typ'] ?? null) !== 'access') {
            return $this->error(401, 'Token inválido o ausente.');
        }

        $rolId = (int) ($token['rol_id'] ?? 0);
        if (!in_array($rolId, $this->rolesPermitidos, true)) {
            return $this->error(403, 'No tiene permisos para realizar esta operación.');
        }

        $request = $request
            ->withAttribute('usuario_id', (int) ($token['sub'] ?? 0))
            ->withAttribute('rol_id', $rolId);

        return $handler->handle($request);
    }

    /**
     * Decodifica el JWT del encabezado Authorization. La firma y el
     * vencimiento ya los validó JwtAuthentication en App.php.
     */
    private function tokenDe(Request $request): ?array
    {
        if (!preg_match('/Bearer\s+(\S+)/i', $request->getHeaderLine('Authorization'), $coincidencia)) {
            return null;
        }

        try {
            $decodificado = JWT::decode($coincidencia[1], new Key($_ENV['KEY'], 'HS256'));
        } catch (\Throwable) {
            return null;
        }

        return (array) $decodificado;
    }

    private function error(int $status, string $mensaje): Response
    {
        $response = new SlimResponse($status);
        $response->getBody()->write(json_encode(['error' => $mensaje], JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
