<?php
declare(strict_types=1);

namespace App\Tests\Validators;

use App\Validators\PasswordValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordValidatorTest extends TestCase
{
    private PasswordValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new PasswordValidator();
    }

    // ---- Cambio de la contraseña propia ---------------------------------

    public function testAcceptsAValidPasswordChange(): void
    {
        self::assertSame([], $this->validator->validateCambio($this->validChange()));
    }

    #[DataProvider('invalidChangeFieldProvider')]
    public function testRejectsInvalidPasswordChangeFields(string $field, mixed $value): void
    {
        $change = $this->validChange();
        $change[$field] = $value;

        self::assertArrayHasKey($field, $this->validator->validateCambio($change));
    }

    public static function invalidChangeFieldProvider(): array
    {
        return [
            'blank current password' => ['password_actual', ''],
            'missing current password' => ['password_actual', null],
            'new password too short' => ['password_nueva', 'Nu1#'],
            'new password without uppercase' => ['password_nueva', 'nueva123#'],
            'new password without a number' => ['password_nueva', 'NuevaClave#'],
            'new password without a symbol' => ['password_nueva', 'Nueva1234'],
            'confirmation does not match' => ['password_confirmacion', 'Otra123#'],
            'missing confirmation' => ['password_confirmacion', null],
        ];
    }

    public function testRejectsANewPasswordEqualToTheCurrentOne(): void
    {
        $errors = $this->validator->validateCambio([
            'password_actual' => 'Actual123*',
            'password_nueva' => 'Actual123*',
            'password_confirmacion' => 'Actual123*',
        ]);

        self::assertArrayHasKey('password_nueva', $errors);
    }

    public function testRejectsUnsupportedFieldsOnChange(): void
    {
        $change = $this->validChange();
        $change['usuario_id'] = 5;

        self::assertArrayHasKey('usuario_id', $this->validator->validateCambio($change));
    }

    // ---- Reseteo por el Admin -------------------------------------------

    public function testAcceptsAValidTemporaryPassword(): void
    {
        self::assertSame([], $this->validator->validateReset(['password' => 'Temporal1*']));
    }

    #[DataProvider('invalidResetProvider')]
    public function testRejectsInvalidTemporaryPasswords(array $data, string $field): void
    {
        self::assertArrayHasKey($field, $this->validator->validateReset($data));
    }

    public static function invalidResetProvider(): array
    {
        return [
            'missing password' => [[], 'password'],
            'weak password' => [['password' => '12345678'], 'password'],
            'password without a symbol' => [['password' => 'Temporal12'], 'password'],
            'non-string password' => [['password' => 12345678], 'password'],
            'unsupported field' => [['password' => 'Temporal1*', 'rol_id' => 1], 'rol_id'],
        ];
    }

    private function validChange(): array
    {
        return [
            'password_actual' => 'Actual123*',
            'password_nueva' => 'Nueva123#',
            'password_confirmacion' => 'Nueva123#',
        ];
    }
}
