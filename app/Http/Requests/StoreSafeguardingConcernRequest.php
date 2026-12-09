<?php

namespace App\Http\Requests;

use App\Support\Safeguarding\ConcernReportAccess;
use App\Support\Safeguarding\ConcernReportForm;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreSafeguardingConcernRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ConcernReportAccess::canSubmit($this->user('sanctum'));
    }

    public function rules(): array
    {
        return ConcernReportForm::rules();
    }

    public function messages(): array
    {
        return ConcernReportForm::messages();
    }

    /** The messages go back; the answers are never echoed, flashed or logged. */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Some answers need another look before the report can be sent.',
            'errors' => $validator->errors(),
        ], 422));
    }

    protected function failedAuthorization()
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Safeguarding reports are not set up for your church in Flock yet. Speak to your Designated Safeguarding Lead.',
        ], 403));
    }
}
