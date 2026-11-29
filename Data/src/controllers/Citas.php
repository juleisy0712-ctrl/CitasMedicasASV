<?php

declare(strict_types=1);

namespace App\controllers;

use App\Models\CitasModel;
use Illuminate\Database\QueryException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class Citas
{
    private const CAMPOS_MODIFICABLES = ['paciente_id', 'medico_id', 'fecha_hora', 'motivo'];

    public function __construct(private ContainerInterface $container)
    {
    }

    /**
     * Listado paginado con filtros opcionales por query string:
     * estado, medico_id, paciente_id, desde (Y-m-d), hasta (Y-m-d).
     */
    public function filter(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');

        $offset = filter_var($args['offset'] ?? 0, FILTER_VALIDATE_INT);
        $limit = filter_var($args['limit'] ?? 20, FILTER_VALIDATE_INT);
        if ($offset === false || $offset < 0 || $limit === false || $limit < 1 || $limit > 100) {
            return $this->json($response,
                ['error' => 'El offset debe ser mayor o igual a 0 y el límite debe estar entre 1 y 100'], 422);
        }

        $params = $request->getQueryParams();
        $query = $this->consultaBase();

        if (($params['estado'] ?? '') !== '') {
            $query->where('citas.estado', $params['estado']);
        }
        if (($params['medico_id'] ?? '') !== '') {
            $query->where('citas.medico_id', (int) $params['medico_id']);
        }
        if (($params['paciente_id'] ?? '') !== '') {
            $query->where('citas.paciente_id', (int) $params['paciente_id']);
        }
        if (($params['desde'] ?? '') !== '') {
            $query->where('citas.fecha_hora', '>=', $params['desde'] . ' 00:00:00');
        }
        if (($params['hasta'] ?? '') !== '') {
            $query->where('citas.fecha_hora', '<=', $params['hasta'] . ' 23:59:59');
        }

        $total = (clone $query)->count('citas.id');
        $citas = $query
            ->orderBy('citas.fecha_hora', 'desc')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->toArray();

        return $this->json($response, [
            'data' => $citas,
            'pagination' => ['offset' => $offset, 'limit' => $limit, 'total' => $total],
        ], 200);
    }

    public function read(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $cita = $this->consultaBase()->where('citas.id', (int) $args['id'])->first();

        if ($cita === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }
        return $this->json($response, ['data' => $cita->toArray()], 200);
    }

    public function readPaciente(Request $request, Response $response, array $args): Response
    {
        $eloquent = $this->container->get('eloquent');
        $citas = $eloquent->connection()->select('CALL sp_obtener_citas_paciente(?)', [(int) $args['id']]);
        return $this->json($response, ['data' => $citas], 200);
    }

    public function readMedico(Request $request, Response $response, array $args): Response
    {
        $eloquent = $this->container->get('eloquent');
        $citas = $eloquent->connection()->select('CALL sp_obtener_citas_medico(?)', [(int) $args['id']]);
        return $this->json($response, ['data' => $citas], 200);
    }

    public function create(Request $request, Response $response, array $args): Response
    {
        $eloquent = $this->container->get('eloquent');
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];

        $motivo = isset($data['motivo']) ? trim((string) $data['motivo']) : null;
        if ($motivo === '') {
            $motivo = null;
        }

        try {
            // sp_crear_cita valida RN-01, RN-02 y RN-03
            $eloquent->connection()->statement(
                'CALL sp_crear_cita(?, ?, ?, ?, @resultado)',
                [$data['paciente_id'] ?? null, $data['medico_id'] ?? null, trim((string) ($data['fecha_hora'] ?? '')), $motivo]
            );
            $resultado = $eloquent->connection()->selectOne('SELECT @resultado AS resultado');
            $mensaje = (string) ($resultado->resultado ?? '');
        } catch (QueryException) {
            return $this->json($response, [
                'error' => 'No fue posible agendar la cita. Verifique que el paciente y el médico existan.',
            ], 422);
        }

        if (str_contains($mensaje, 'pasado')) {
            return $this->json($response, ['error' => $mensaje], 422);
        }
        if (str_starts_with($mensaje, 'Error:')) {
            return $this->json($response, ['error' => $mensaje], 409);
        }

        return $this->json($response, ['message' => $mensaje], 201);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $cita = CitasModel::find((int) $args['id']);
        if ($cita === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }
        // RN-04
        if ($cita->estado !== 'Programada') {
            return $this->json($response, ['error' => 'Solo se pueden modificar citas en estado Programada.'], 409);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $cambios = array_intersect_key($data, array_flip(self::CAMPOS_MODIFICABLES));

        $fechaHora = $cambios['fecha_hora'] ?? $cita->fecha_hora;
        $medicoId = $cambios['medico_id'] ?? $cita->medico_id;
        $pacienteId = $cambios['paciente_id'] ?? $cita->paciente_id;

        // RN-01 (solo si se reprograma)
        if (isset($cambios['fecha_hora']) && strtotime($fechaHora) <= time()) {
            return $this->json($response, ['error' => 'No se puede reprogramar una cita en el pasado.'], 422);
        }
        // RN-02
        if ($this->hayChoque('medico_id', $medicoId, $fechaHora, $cita->id)) {
            return $this->json($response, ['error' => 'El médico ya tiene una cita programada en ese horario.'], 409);
        }
        // RN-03
        if ($this->hayChoque('paciente_id', $pacienteId, $fechaHora, $cita->id)) {
            return $this->json($response, ['error' => 'El paciente ya tiene una cita programada en ese horario.'], 409);
        }

        try {
            $cita->fill($cambios);
            $cita->save();
        } catch (QueryException) {
            return $this->json($response, [
                'error' => 'No fue posible actualizar la cita. Verifique que el paciente y el médico existan.',
            ], 422);
        }

        return $this->json($response, ['data' => $cita->toArray()], 200);
    }

    public function cancel(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $cita = CitasModel::find((int) $args['id']);
        if ($cita === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }
        // RN-04
        if ($cita->estado !== 'Programada') {
            return $this->json($response, ['error' => 'Solo se pueden cancelar citas en estado Programada.'], 409);
        }

        $cita->estado = 'Cancelada';
        $cita->save();

        return $this->json($response, ['data' => $cita->toArray()], 200);
    }

    public function updateEstado(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $cita = CitasModel::find((int) $args['id']);
        if ($cita === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }

        $data = $request->getParsedBody();
        $estado = is_array($data) ? ($data['estado'] ?? null) : null;
        if (!in_array($estado, ['Completada', 'Cancelada'], true)) {
            return $this->json($response, ['error' => 'El estado debe ser Completada o Cancelada.'], 422);
        }
        // RN-04
        if ($cita->estado !== 'Programada') {
            return $this->json($response, ['error' => 'Solo se puede cambiar el estado de citas Programadas.'], 409);
        }
        // RN-05
        if ($estado === 'Completada' && strtotime($cita->fecha_hora) > time()) {
            return $this->json($response, ['error' => 'La cita no se puede marcar como atendida antes de su fecha y hora.'], 409);
        }

        $cita->estado = $estado;
        $cita->save();

        return $this->json($response, ['data' => $cita->toArray()], 200);
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $cita = CitasModel::find((int) $args['id']);
        if ($cita === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }
        // RN-07
        if ($cita->estado !== 'Cancelada') {
            return $this->json($response, ['error' => 'Solo se pueden eliminar citas en estado Cancelada.'], 409);
        }

        $cita->delete();

        return $this->json($response, ['message' => 'Cita eliminada exitosamente.'], 200);
    }

    /** Consulta de citas con nombres de paciente, médico y especialidad. */
    private function consultaBase()
    {
        return CitasModel::query()
            ->select([
                'citas.id',
                'citas.paciente_id',
                'citas.medico_id',
                'citas.fecha_hora',
                'citas.estado',
                'citas.motivo',
                'pacientes.nombre_completo as paciente',
                'medicos.nombre_completo as medico',
                'especialidades.nombre as especialidad',
            ])
            ->join('pacientes', 'citas.paciente_id', '=', 'pacientes.id')
            ->join('medicos', 'citas.medico_id', '=', 'medicos.id')
            ->join('especialidades', 'medicos.especialidad_id', '=', 'especialidades.id');
    }

    private function hayChoque(string $campo, mixed $id, string $fechaHora, int $excluirId): bool
    {
        return CitasModel::query()
            ->where($campo, $id)
            ->where('fecha_hora', $fechaHora)
            ->where('estado', 'Programada')
            ->where('id', '<>', $excluirId)
            ->exists();
    }

    private function json(Response $response, array $payload, int $status): Response
    {
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}
