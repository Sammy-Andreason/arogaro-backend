<?php

namespace Tests\Feature\Rules;

use App\Rules\BhutanPhoneNumber;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BhutanPhoneNumberTest extends TestCase
{
    /**
     * @return array<string, array{mixed, ?string}>
     */
    public static function phoneInputs(): array
    {
        return [
            'bare' => ['17123456', '+97517123456'],
            'spaced' => ['17 12 34 56', '+97517123456'],
            'plus country code' => ['+97517123456', '+97517123456'],
            'plus country code with dash' => ['+975-17123456', '+97517123456'],
            'double zero country code' => ['0097517123456', '+97517123456'],
            'country code only' => ['97517123456', '+97517123456'],
            'prefix 77' => ['77123456', '+97577123456'],
            'prefix 16' => ['16123456', '+97516123456'],
            'unknown prefix' => ['02123456', null],
            'too short' => ['1712345', null],
            'too long' => ['171234567', null],
            'other country' => ['+9191712345', null],
            'letters' => ['abcdefgh', null],
            'trailing newline' => ["17123456\n", null],
            'empty string' => ['', null],
            'null' => [null, null],
            'array' => [['17123456'], null],
            'integer' => [17123456, null],
        ];
    }

    #[DataProvider('phoneInputs')]
    public function test_normalize(mixed $input, ?string $expected): void
    {
        $this->assertSame($expected, BhutanPhoneNumber::normalize($input));
    }

    public function test_rule_accepts_only_normalized_numbers(): void
    {
        $passes = fn (mixed $value): bool => ! Validator::make(['phone' => $value], ['phone' => [new BhutanPhoneNumber]])->fails();

        $this->assertTrue($passes('+97517123456'));
        $this->assertFalse($passes('17123456'));
        $this->assertFalse($passes("+97517123456\n"));

        $validator = Validator::make(['phone' => '17123456'], ['phone' => [new BhutanPhoneNumber]]);
        $this->assertSame('Enter a valid Bhutan mobile number.', $validator->errors()->first('phone'));
    }
}
