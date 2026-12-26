<?php

declare(strict_types=1);

namespace Modules\Establishment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePosSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'day_start_time' => ['required', 'date_format:H:i'],
            'day_end_time' => ['required', 'date_format:H:i'],
        ];
    }
}
