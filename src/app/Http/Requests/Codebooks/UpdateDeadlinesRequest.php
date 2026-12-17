<?php

namespace App\Http\Requests\Codebooks;

use App\Support\Deadlines;
use Illuminate\Foundation\Http\FormRequest;

/** The deadlines of the trip process. The reminder must come before the report is due, or it would announce the past. */
class UpdateDeadlinesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            Deadlines::REPORT_DUE => 'required|integer|between:2,90',
            Deadlines::REMINDER => 'required|integer|min:1|lt:'.Deadlines::REPORT_DUE,
            Deadlines::DOMESTIC_NOTICE => 'required|integer|between:0,90',
            Deadlines::FOREIGN_NOTICE => 'required|integer|between:0,90',
            Deadlines::INVITATION_VALID => 'required|integer|between:1,90',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => __('Vyplňte počet dní.'),
            'integer' => __('Zadajte celé číslo.'),
            'between' => __('Zadajte číslo od :min do :max.'),
            'min' => __('Zadajte aspoň :min.'),
            'lt' => __('Pripomienka musí prísť skôr, ako uplynie termín na správu.'),
        ];
    }
}
