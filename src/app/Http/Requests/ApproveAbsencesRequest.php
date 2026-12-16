<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The trips whose absences the approver approves; the route lets in only the approver. */
class ApproveAbsencesRequest extends FormRequest
{
    public function rules(): array
    {
        return ['trips' => 'required|array', 'trips.*' => 'integer'];
    }

    /** @return list<int> */
    public function trips(): array
    {
        return array_map(intval(...), $this->validated('trips'));
    }
}
