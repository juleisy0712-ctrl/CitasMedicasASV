<?php
declare(strict_types=1);

namespace App\Tests\Validators;

use App\Validators\CitasValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CitasValidatorTest extends TestCase
{
    private CitasValidator $validator;

    protected function setUp(): void
    {
        // Fecha de referencia fija para que RN-01 no dependa del día en que se ejecutan
        $this->validator = new CitasValidator(new \DateTimeImmutable('2026-01-01 08:00:00'));
    }

    public function testAcceptsAValidAppointment(): void
    {
        self::assertSame([], $this->validator->validateCreate($this->validAppointment()));
    }

    public function testAcceptsAnAppointmentWithoutOptionalReason(): void
    {
        $appointment = $this->validAppointment();
        unset($appointment['motivo']);

        self::assertSame([], $this->validator->validateCreate($appointment));
    }

    #[DataProvider('invalidCreateFieldProvider')]
    public function testRejectsInvalidAppointmentFields(string $field, mixed $value): void
    {
        $appointment = $this->validAppointment();
        $appointment[$field] = $value;

        self::assertArrayHasKey($field, $this->validator->validateCreate($appointment));
    }

    public static function invalidCreateFieldProvider(): array
    {
        return [
            'non-positive patient ID' => ['paciente_id', 0],
            'non-numeric doctor ID' => ['medico_id', 'abc'],
            'impossible date' => ['fecha_hora', '2026-02-30 10:00:00'],
            'non-text reason' => ['motivo', 123],
            'unsupported field' => ['id', 1],
        ];
    }

    public function testAcceptsAValidPartialUpdate(): void
    {
        self::assertSame([], $this->validator->validateUpdate(['motivo' => 'Consulta']));
    }

    public function testRejectsAnUpdateWithoutAllowedFields(): void
    {
        self::assertArrayHasKey('body', $this->validator->validateUpdate([]));
    }

    public function testRejectsAnUpdateWithOnlyUnsupportedFields(): void
    {
        $errors = $this->validator->validateUpdate(['id' => 5]);

        self::assertArrayHasKey('id', $errors);
        self::assertArrayHasKey('body', $errors);
    }

    public function testAcceptsAValidPositiveId(): void
    {
        self::assertSame([], $this->validator->validateId('42', 'paciente_id'));
    }

    #[DataProvider('invalidIdProvider')]
    public function testRejectsInvalidIds(mixed $id): void
    {
        self::assertArrayHasKey('id', $this->validator->validateId($id));
    }

    public static function invalidIdProvider(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
            'non-numeric' => ['abc'],
            'fractional' => [1.5],
            'missing' => [null],
        ];
    }

    // ---- RN-01: no se puede crear ni reprogramar en el pasado -------------

    public function testRejectsAnAppointmentInThePast(): void
    {
        $appointment = $this->validAppointment();
        $appointment['fecha_hora'] = '2025-12-31 10:00:00';

        self::assertArrayHasKey('fecha_hora', $this->validator->validateCreate($appointment));
    }

    public function testRejectsAnAppointmentAtTheCurrentMoment(): void
    {
        $appointment = $this->validAppointment();
        $appointment['fecha_hora'] = '2026-01-01 08:00:00';

        self::assertArrayHasKey('fecha_hora', $this->validator->validateCreate($appointment));
    }

    public function testRejectsRescheduleToThePast(): void
    {
        self::assertArrayHasKey('fecha_hora', $this->validator->validateUpdate(['fecha_hora' => '2025-06-01 09:00:00']));
    }

    public function testAcceptsRescheduleToTheFuture(): void
    {
        self::assertSame([], $this->validator->validateUpdate(['fecha_hora' => '2026-03-01 09:00:00']));
    }

    // ---- RN-06: motivo opcional de máximo 500 caracteres ----------------

    public function testAcceptsAReasonOfExactly500Characters(): void
    {
        $appointment = $this->validAppointment();
        $appointment['motivo'] = str_repeat('a', 500);

        self::assertSame([], $this->validator->validateCreate($appointment));
    }

    public function testRejectsAReasonLongerThan500Characters(): void
    {
        $appointment = $this->validAppointment();
        $appointment['motivo'] = str_repeat('a', 501);

        self::assertArrayHasKey('motivo', $this->validator->validateCreate($appointment));
    }

    public function testAcceptsANullReason(): void
    {
        $appointment = $this->validAppointment();
        $appointment['motivo'] = null;

        self::assertSame([], $this->validator->validateCreate($appointment));
    }

    // ---- RN-08: formato Y-m-d H:i:s ------------------------------------

    #[DataProvider('invalidDateFormatProvider')]
    public function testRejectsInvalidDateFormats(mixed $value): void
    {
        $appointment = $this->validAppointment();
        $appointment['fecha_hora'] = $value;

        self::assertArrayHasKey('fecha_hora', $this->validator->validateCreate($appointment));
    }

    public static function invalidDateFormatProvider(): array
    {
        return [
            'date only' => ['2026-10-15'],
            'without seconds' => ['2026-10-15 10:00'],
            'day-month-year' => ['15-10-2026 10:00:00'],
            'non-string' => [20261015],
            'missing' => [null],
        ];
    }

    // ---- Cambio de estado ----------------------------------------------

    #[DataProvider('validStatusProvider')]
    public function testAcceptsValidStatusChanges(string $estado): void
    {
        self::assertSame([], $this->validator->validateEstado(['estado' => $estado]));
    }

    public static function validStatusProvider(): array
    {
        return [
            'completed' => ['Completada'],
            'cancelled' => ['Cancelada'],
        ];
    }

    #[DataProvider('invalidStatusProvider')]
    public function testRejectsInvalidStatusChanges(array $data): void
    {
        self::assertArrayHasKey('estado', $this->validator->validateEstado($data));
    }

    public static function invalidStatusProvider(): array
    {
        return [
            'back to scheduled' => [['estado' => 'Programada']],
            'unknown status' => [['estado' => 'Atendida']],
            'lowercase' => [['estado' => 'completada']],
            'missing' => [[]],
        ];
    }

    // ---- Filtros del listado paginado -----------------------------------

    public function testAcceptsAFilterWithoutParameters(): void
    {
        self::assertSame([], $this->validator->validateFiltro('0', '10', []));
    }

    public function testAcceptsAFilterWithAllParameters(): void
    {
        self::assertSame([], $this->validator->validateFiltro('10', '20', [
            'estado' => 'Programada',
            'medico_id' => '1',
            'paciente_id' => '2',
            'desde' => '2026-01-01',
            'hasta' => '2026-01-31',
        ]));
    }

    #[DataProvider('invalidFilterProvider')]
    public function testRejectsInvalidFilters(mixed $offset, mixed $limit, array $params, string $field): void
    {
        self::assertArrayHasKey($field, $this->validator->validateFiltro($offset, $limit, $params));
    }

    public static function invalidFilterProvider(): array
    {
        return [
            'negative offset' => ['-1', '10', [], 'offset'],
            'zero limit' => ['0', '0', [], 'limit'],
            'limit over 100' => ['0', '101', [], 'limit'],
            'unknown status' => ['0', '10', ['estado' => 'Pendiente'], 'estado'],
            'invalid doctor ID' => ['0', '10', ['medico_id' => '0'], 'medico_id'],
            'invalid patient ID' => ['0', '10', ['paciente_id' => 'abc'], 'paciente_id'],
            'invalid start date' => ['0', '10', ['desde' => '01/01/2026'], 'desde'],
            'end before start' => ['0', '10', ['desde' => '2026-02-01', 'hasta' => '2026-01-01'], 'hasta'],
        ];
    }

    private function validAppointment(): array
    {
        return [
            'paciente_id' => 1,
            'medico_id' => 2,
            'fecha_hora' => '2026-10-15 10:00:00',
            'motivo' => 'Consulta general',
        ];
    }
}
