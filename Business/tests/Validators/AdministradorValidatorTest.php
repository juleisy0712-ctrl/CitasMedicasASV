<?php
declare(strict_types=1);

namespace App\Tests\Validators;

use App\Validators\AdministradorValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AdministradorValidatorTest extends TestCase
{
    private AdministradorValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new AdministradorValidator();
    }

    public function testAcceptsAValidAdministrator(): void
    {
        self::assertSame([], $this->validator->validateCreate($this->validAdministrator()));
    }

    #[DataProvider('invalidCreateFieldProvider')]
    public function testRejectsInvalidFieldsOnCreate(string $field, mixed $value): void
    {
        $administrator = $this->validAdministrator();
        $administrator[$field] = $value;

        self::assertArrayHasKey($field, $this->validator->validateCreate($administrator));
    }

    public static function invalidCreateFieldProvider(): array
    {
        return [
            'short full name' => ['nombre_completo', 'Ana'],
            'full name with digits' => ['nombre_completo', 'Laura Jimenez 2'],
            'blank full name' => ['nombre_completo', '   '],
            'short username' => ['username', 'admin'],
            'username with symbols' => ['username', 'laura.jimenez'],
            'username with uppercase' => ['username', 'LauraJimenez'],
            'password without uppercase' => ['password', 'clave123#'],
            'password without a symbol' => ['password', 'Clave1234'],
            'short password' => ['password', 'Cl1#'],
            'unsupported field' => ['rol_id', 1],
        ];
    }

    #[DataProvider('requiredFieldProvider')]
    public function testRequiresEveryFieldOnCreate(string $field): void
    {
        $administrator = $this->validAdministrator();
        unset($administrator[$field]);

        self::assertArrayHasKey($field, $this->validator->validateCreate($administrator));
    }

    public static function requiredFieldProvider(): array
    {
        return [
            'full name' => ['nombre_completo'],
            'username' => ['username'],
            'password' => ['password'],
        ];
    }

    public function testAcceptsAValidPartialUpdate(): void
    {
        self::assertSame([], $this->validator->validateUpdate(['nombre_completo' => 'Laura Jimenez Mora']));
    }

    public function testAcceptsAUsernameUpdate(): void
    {
        self::assertSame([], $this->validator->validateUpdate(['username' => 'laurajimenez2']));
    }

    public function testRejectsAnEmptyUpdate(): void
    {
        self::assertArrayHasKey('body', $this->validator->validateUpdate([]));
    }

    public function testRejectsAPasswordInAnUpdate(): void
    {
        $errors = $this->validator->validateUpdate([
            'nombre_completo' => 'Laura Jimenez Mora',
            'password' => 'Clave123#',
        ]);

        self::assertArrayHasKey('password', $errors);
    }

    #[DataProvider('invalidUpdateProvider')]
    public function testRejectsInvalidUpdates(array $data, string $field): void
    {
        self::assertArrayHasKey($field, $this->validator->validateUpdate($data));
    }

    public static function invalidUpdateProvider(): array
    {
        return [
            'invalid full name' => [['nombre_completo' => 'Ana'], 'nombre_completo'],
            'invalid username' => [['username' => 'Laura Jimenez'], 'username'],
            'unsupported field' => [['usuario_id' => 3], 'usuario_id'],
        ];
    }

    public function testAcceptsAValidId(): void
    {
        self::assertSame([], $this->validator->validateId('3'));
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
            'negative' => [-4],
            'non-numeric' => ['abc'],
            'missing' => [null],
        ];
    }

    private function validAdministrator(): array
    {
        return [
            'nombre_completo' => 'Laura Jimenez Castro',
            'username' => 'laurajimenez',
            'password' => 'Clave123#',
        ];
    }
}
