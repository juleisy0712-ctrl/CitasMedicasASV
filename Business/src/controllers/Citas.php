<?php

declare(strict_types=1);

namespace App\controllers;

use App\Middleware\Roles;
use App\Services\DataService;
use App\Validators\CitasValidator;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Gestión de citas (RF-01 y RF-02).
 * Los atributos "usuario_id" y "rol_id" los coloca RoleMiddleware a partir
 * del token, nunca se toman de la URL ni del cuerpo de la petición.
 */
final class Citas
{
    public function __construct(private ContainerInterface $container)
    {
    }

    /** GET /api/citas/filter/{offset}/{limit} (Admin) */
    public function filter(Request $request, Response $response, array $args): Response
    {
        $params = array_intersect_key(
            $request->getQueryParams(),
            array_flip(['estado', 'medico_id', 'paciente_id', 'desde', 'hasta'])
        );
        $errors = (new CitasValidator())->validateFiltro($args['offset'] ?? null, $args['limit'] ?? null, $params);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        return $this->ejecutar($response, fn () => $this->data()->get(
            'citas/filter/' . (int) $args['offset'] . '/' . (int) $args['limit'],
            $params
        ));
    }

    /** GET /api/citas/mis-citas (Médico, Paciente) */
    public function misCitas(Request $request, Response $response, array $args): Response
    {
        return $this->conServicio($response, function () use ($request, $response) {
            $perfil = $this->perfil($request);
            if ((int) $request->getAttribute('rol_id') === Roles::MEDICO && $perfil['medico_id'] !== null) {
                return $this->reenviar($response, $this->data()->get('citas/medico/' . $perfil['medico_id']));
            }
            if ((int) $request->getAttribute('rol_id') === Roles::PACIENTE && $perfil['paciente_id'] !== null) {
                return $this->reenviar($response, $this->data()->get('citas/paciente/' . $perfil['paciente_id']));
            }
            return $this->json($response, ['error' => 'El usuario no está registrado como médico ni como paciente.'], 404);
        });
    }

    /** GET /api/citas/paciente/{id} (Admin o el paciente dueño) */
    public function readPaciente(Request $request, Response $response, array $args): Response
    {
        return $this->readPorPersona($request, $response, $args['id'] ?? null, 'paciente');
    }

    /** GET /api/citas/medico/{id} (Admin o el médico dueño) */
    public function readMedico(Request $request, Response $response, array $args): Response
    {
        return $this->readPorPersona($request, $response, $args['id'] ?? null, 'medico');
    }

    /** POST /api/citas (Admin) */
    public function create(Request $request, Response $response, array $args): Response
    {
        $data = $this->cuerpo($request);
        if ($data === null) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        $errors = (new CitasValidator())->validateCreate($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        return $this->ejecutar($response, fn () => $this->data()->post('citas', $this->aJson($this->normalize($data))));
    }

    /** PUT /api/citas/{id} (Admin) */
    public function update(Request $request, Response $response, array $args): Response
    {
        $validator = new CitasValidator();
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
            'citas/' . (int) $args['id'],
            $this->aJson($this->normalize($data))
        ));
    }

    /** PATCH /api/citas/cancel/{id} (Admin, o el paciente dueño con la anticipación mínima) */
    public function cancel(Request $request, Response $response, array $args): Response
    {
        $errors = (new CitasValidator())->validateId($args['id'] ?? null);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        return $this->conServicio($response, function () use ($request, $response, $args) {
            $cita = $this->buscarCita((int) $args['id']);
            if ($cita === null) {
                return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
            }

            if ((int) $request->getAttribute('rol_id') === Roles::PACIENTE) {
                if ($this->perfil($request)['paciente_id'] !== $cita['paciente_id']) {
                    return $this->json($response, ['error' => 'Solo puede cancelar sus propias citas.'], 403);
                }

                $horasMinimas = $this->container->get('config')->horas_min_cancelacion;
                $horasFaltantes = (strtotime($cita['fecha_hora']) - time()) / 3600;
                if ($cita['estado'] === 'Programada' && $horasFaltantes < $horasMinimas) {
                    return $this->json($response, [
                        'error' => "Solo puede cancelar con al menos {$horasMinimas} horas de anticipación.",
                    ], 403);
                }
            }

            if ($cita['estado'] !== 'Programada') {
                return $this->json($response, ['error' => 'Solo se pueden cancelar citas en estado Programada.'], 409);
            }

            return $this->reenviar($response, $this->data()->patch('citas/cancel/' . $cita['id'], '{}'));
        });
    }

    /** PATCH /api/citas/estado/{id} (Admin, o el médico dueño solo hacia Completada) */
    public function updateEstado(Request $request, Response $response, array $args): Response
    {
        $validator = new CitasValidator();
        $errors = $validator->validateId($args['id'] ?? null);
        $data = $this->cuerpo($request);
        $errors += $validator->validateEstado($data ?? []);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        return $this->conServicio($response, function () use ($request, $response, $args, $data) {
            $cita = $this->buscarCita((int) $args['id']);
            if ($cita === null) {
                return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
            }

            if ((int) $request->getAttribute('rol_id') === Roles::MEDICO) {
                if ($this->perfil($request)['medico_id'] !== $cita['medico_id']) {
                    return $this->json($response, ['error' => 'Solo puede cambiar el estado de sus propias citas.'], 403);
                }
                if ($data['estado'] !== 'Completada') {
                    return $this->json($response, ['error' => 'El médico solo puede marcar citas como atendidas.'], 403);
                }
            }

            // RN-04
            if ($cita['estado'] !== 'Programada') {
                return $this->json($response, ['error' => 'Solo se puede cambiar el estado de citas Programadas.'], 409);
            }
            // RN-05
            if ($data['estado'] === 'Completada' && strtotime($cita['fecha_hora']) > time()) {
                return $this->json($response, [
                    'error' => 'La cita no se puede marcar como atendida antes de su fecha y hora.',
                ], 409);
            }

            return $this->reenviar($response, $this->data()->patch(
                'citas/estado/' . $cita['id'],
                $this->aJson(['estado' => $data['estado']])
            ));
        });
    }

    /** DELETE /api/citas/{id} (Admin) */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $errors = (new CitasValidator())->validateId($args['id'] ?? null);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        return $this->conServicio($response, function () use ($response, $args) {
            $cita = $this->buscarCita((int) $args['id']);
            if ($cita === null) {
                return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
            }
            // RN-07
            if ($cita['estado'] !== 'Cancelada') {
                return $this->json($response, ['error' => 'Solo se pueden eliminar citas en estado Cancelada.'], 409);
            }

            return $this->reenviar($response, $this->data()->delete('citas/' . $cita['id']));
        });
    }

    private function readPorPersona(Request $request, Response $response, mixed $id, string $tipo): Response
    {
        $errors = (new CitasValidator())->validateId($id, $tipo . '_id');
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        return $this->conServicio($response, function () use ($request, $response, $id, $tipo) {
            $rol = (int) $request->getAttribute('rol_id');
            if ($rol !== Roles::ADMIN) {
                $rolDueno = $tipo === 'medico' ? Roles::MEDICO : Roles::PACIENTE;
                if ($rol !== $rolDueno || $this->perfil($request)[$tipo . '_id'] !== (int) $id) {
                    return $this->json($response, ['error' => 'No tiene permiso para ver estas citas.'], 403);
                }
            }

            return $this->reenviar($response, $this->data()->get('citas/' . $tipo . '/' . (int) $id));
        });
    }

    /** Ids de médico/paciente del usuario autenticado (resueltos con usuario_id). */
    private function perfil(Request $request): array
    {
        $upstream = $this->data()->get('usuarios/perfil/' . (int) $request->getAttribute('usuario_id'));
        $perfil = json_decode((string) $upstream->getBody(), true)['data'] ?? [];

        return [
            'medico_id' => isset($perfil['medico_id']) ? (int) $perfil['medico_id'] : null,
            'paciente_id' => isset($perfil['paciente_id']) ? (int) $perfil['paciente_id'] : null,
        ];
    }

    private function buscarCita(int $id): ?array
    {
        $upstream = $this->data()->get('citas/' . $id);
        if ($upstream->getStatusCode() !== 200) {
            return null;
        }
        $cita = json_decode((string) $upstream->getBody(), true)['data'] ?? null;
        if (!is_array($cita)) {
            return null;
        }
        $cita['paciente_id'] = (int) $cita['paciente_id'];
        $cita['medico_id'] = (int) $cita['medico_id'];

        return $cita;
    }

    private function normalize(array $data): array
    {
        foreach (['paciente_id', 'medico_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = (int) $data[$field];
            }
        }
        if (array_key_exists('fecha_hora', $data)) {
            $data['fecha_hora'] = trim($data['fecha_hora']);
        }
        if (array_key_exists('motivo', $data) && $data['motivo'] !== null) {
            $data['motivo'] = trim($data['motivo']);
            if ($data['motivo'] === '') {
                $data['motivo'] = null;
            }
        }

        return $data;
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

    /** Llama a Data y devuelve su respuesta tal cual. */
    private function ejecutar(Response $response, callable $llamada): Response
    {
        return $this->conServicio($response, fn () => $this->reenviar($response, $llamada()));
    }

    /** Ejecuta la lógica traduciendo las fallas de conexión con Data a 502. */
    private function conServicio(Response $response, callable $logica): Response
    {
        try {
            return $logica();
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
