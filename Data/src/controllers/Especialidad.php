<?php

declare(strict_types=1);

namespace App\controllers;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class Especialidad
{
    public function __construct(private ContainerInterface $container)
    {
    }

    // Lista de especialidades para el formulario de médicos
    public function read(Request $request, Response $response, array $args): Response
    {
        $eloquent = $this->container->get('eloquent');
        $especialidades = $eloquent->table('especialidades')
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->toArray();

        $response->getBody()->write(json_encode(['data' => $especialidades], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus(200);
    }
}
