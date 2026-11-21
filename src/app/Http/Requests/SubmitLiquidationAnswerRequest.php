<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitLiquidationAnswerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $answer = $this->input('answer');
        if (is_int($answer) || is_float($answer)) {
            $this->merge(['answer' => (string) $answer]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'answer' => ['required', 'string', 'max:200'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ];
    }
}
