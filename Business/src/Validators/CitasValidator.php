<?php

declare(strict_types=1);

namespace App\Validators;

final class CitasValidator
{
    public const ESTADOS = ['Programada', 'Completada', 'Cancelada'];
    public const MOTIVO_MAX = 500;
    private const CAMPOS = ['paciente_id', 'medico_id', 'fecha_hora', 'motivo'];

    private \DateTimeImmutable $ahora;

    // $ahora se puede fijar en las pruebas para que la fecha no cambie
    public function __construct(?\DateTimeImmutable $ahora = null)
    {
        $this->ahora = $ahora ?? new \DateTimeImmutable();
    }

    public function validateId(mixed $id, string $field = 'id'): array
    {
        $validatedId = filter_var($id, FILTER_VALIDATE_INT);
        if ($validatedId === false || $validatedId < 1) {
            return [$field => 'Debe ser un entero positivo.'];
        }

        return [];
    }

    public function validateCreate(array $data): array
    {
        $errors = [];

        foreach (array_diff(array_keys($data), self::CAMPOS) as $field) {
            $errors[$field] = 'Este campo no se puede enviar al crear una cita.';
        }

        foreach (['paciente_id', 'medico_id'] as $field) {
            $errors += $this->validateId($data[$field] ?? null, $field);
        }

        $errors += $this->validateFechaHora($data['fecha_hora'] ?? null);
        $errors += $this->validateMotivo($data);

        return $errors;
    }

    public function validateUpdate(array $data): array
    {
        $errors = [];

        foreach (array_diff(array_keys($data), self::CAMPOS) as $field) {
            $errors[$field] = 'Este campo no se puede actualizar en una cita.';
        }

        if (array_intersect(array_keys($data), self::CAMPOS) === []) {
            $errors['body'] = 'Debe indicar al menos un campo válido para actualizar.';
        }

        foreach (['paciente_id', 'medico_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $errors += $this->validateId($data[$field], $field);
            }
        }

        if (array_key_exists('fecha_hora', $data)) {
            $errors += $this->validateFechaHora($data['fecha_hora']);
        }

        $errors += $this->validateMotivo($data);

        return $errors;
    }

    // Solo se puede pasar a Completada o Cancelada
    public function validateEstado(array $data): array
    {
        $estado = $data['estado'] ?? null;
        if (!in_array($estado, ['Completada', 'Cancelada'], true)) {
            return ['estado' => 'Debe ser Completada o Cancelada.'];
        }

        return [];
    }

    // Valida la paginación y los filtros del listado
    public function validateFiltro(mixed $offset, mixed $limit, array $params): array
    {
        $errors = [];

        $offsetValido = filter_var($offset, FILTER_VALIDATE_INT);
        if ($offsetValido === false || $offsetValido < 0) {
            $errors['offset'] = 'Debe ser un entero mayor o igual a 0.';
        }
        $limitValido = filter_var($limit, FILTER_VALIDATE_INT);
        if ($limitValido === false || $limitValido < 1 || $limitValido > 100) {
            $errors['limit'] = 'Debe ser un entero entre 1 y 100.';
        }

        if (($params['estado'] ?? '') !== '' && !in_array($params['estado'], self::ESTADOS, true)) {
            $errors['estado'] = 'Debe ser Programada, Completada o Cancelada.';
        }
        foreach (['medico_id', 'paciente_id'] as $field) {
            if (($params[$field] ?? '') !== '') {
                $errors += $this->validateId($params[$field], $field);
            }
        }

        $desde = $params['desde'] ?? '';
        $hasta = $params['hasta'] ?? '';
        foreach (['desde' => $desde, 'hasta' => $hasta] as $field => $valor) {
            if ($valor !== '' && !$this->esFecha((string) $valor)) {
                $errors[$field] = 'Debe tener el formato Y-m-d.';
            }
        }
        if (!isset($errors['desde']) && !isset($errors['hasta']) && $desde !== '' && $hasta !== '' && $desde > $hasta) {
            $errors['hasta'] = 'Debe ser igual o posterior a la fecha desde.';
        }

        return $errors;
    }

    // Formato correcto y que no sea en el pasado (RN-08, RN-01)
    private function validateFechaHora(mixed $value): array
    {
        if (!$this->isValidDateTime($value)) {
            return ['fecha_hora' => 'Debe tener el formato Y-m-d H:i:s.'];
        }

        $fecha = new \DateTimeImmutable(trim($value));
        if ($fecha <= $this->ahora) {
            return ['fecha_hora' => 'La fecha y hora de la cita no puede estar en el pasado.'];
        }

        return [];
    }

    // Motivo opcional, máximo 500 caracteres (RN-06)
    private function validateMotivo(array $data): array
    {
        if (!array_key_exists('motivo', $data) || $data['motivo'] === null) {
            return [];
        }
        if (!is_string($data['motivo'])) {
            return ['motivo' => 'El motivo debe ser texto o null.'];
        }
        if (mb_strlen(trim($data['motivo'])) > self::MOTIVO_MAX) {
            return ['motivo' => 'El motivo debe tener máximo ' . self::MOTIVO_MAX . ' caracteres.'];
        }

        return [];
    }

    private function isValidDateTime(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $dateTime = trim($value);
        $parsedDateTime = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $dateTime);
        $dateErrors = \DateTimeImmutable::getLastErrors();

        return $parsedDateTime !== false
            && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
            && $parsedDateTime->format('Y-m-d H:i:s') === $dateTime;
    }

    private function esFecha(string $value): bool
    {
        $fecha = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $fecha !== false && $fecha->format('Y-m-d') === $value;
    }
}
