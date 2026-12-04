<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreLeaderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'member_id' => 'required|exists:members,id,deleted_at,NULL|unique:leaders,member_id,NULL,id,deleted_at,NULL',
            'username' => 'required|string|max:255|unique:leaders,username,NULL,id,deleted_at,NULL',
            'password' => 'required|string|min:8',
        ];
    }
}
