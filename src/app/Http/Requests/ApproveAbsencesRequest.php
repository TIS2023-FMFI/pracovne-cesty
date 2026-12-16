<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The trips whose absences the approver approves; the route lets in only the approver. */
class ApproveAbsencesRequest extends FormRequest
{
    public function rules(): array
    {
        return ['trips' => 'required|array', 'trips.*' => 'string'];
    }

    /** @return array<int, string> id of a trip => the dates shown for it */
    public function trips(): array
    {
        return $this->validated('trips');
    }
}
