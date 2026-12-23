<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use App\Rules\ValidIban;
use App\Services\PritomnostGateway;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The personal data of a person (Form Request), the same in their own profile and on their card. The name of an
 * account kept by Pritomnost is not taken from the form: the next login would bring the old one back.
 */
abstract class PersonalDataRequest extends FormRequest
{
    private const NAME = ['first_name', 'last_name'];

    private const PERSONAL_DATA = [
        ...self::NAME, 'academic_degrees', 'academic_degrees_after', 'department', 'address', 'iban',
    ];

    abstract public function person(): User;

    /** @return array<string, mixed> columns of the person */
    public function personalData(): array
    {
        return $this->safe()->only(self::PERSONAL_DATA);
    }

    public function attributes(): array
    {
        return [
            'first_name' => __('meno'), 'last_name' => __('priezvisko'), 'department' => __('pracovisko'), 'address' => __('bydlisko'),
            'academic_degrees' => __('tituly pred menom'), 'academic_degrees_after' => __('tituly za menom'), 'email' => __('e-mail'),
        ];
    }

    protected function isKeptByPritomnost(): bool
    {
        return once(fn () => app(PritomnostGateway::class)->keepsAccountOf($this->person()));
    }

    protected function personalDataRules(): array
    {
        $name = $this->isKeptByPritomnost() ? 'exclude' : 'required|string|max:50';

        return array_fill_keys(self::NAME, $name) + [
            'academic_degrees' => 'nullable|string|max:30',
            'academic_degrees_after' => 'nullable|string|max:30',
            'department' => 'required|string|max:10',
            'address' => 'nullable|string|max:200',
            'iban' => ['nullable', 'string', ValidIban::required()],
        ];
    }
}
