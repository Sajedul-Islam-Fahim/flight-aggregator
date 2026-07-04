<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FlightSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from'       => ['required', 'string', 'size:3', 'alpha'],
            'to'         => ['required', 'string', 'size:3', 'alpha'],
            'date'       => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'passengers' => ['sometimes', 'integer', 'min:1', 'max:9'],
            'sort_by'    => ['sometimes', 'string', 'in:price,duration,departure'],
            'stops'      => ['sometimes', 'string', 'in:0,1,2+'],
            'max_price'  => ['sometimes', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'from.size'  => 'Origin must be a 3-letter IATA code (e.g. DAC).',
            'to.size'    => 'Destination must be a 3-letter IATA code (e.g. DXB).',
            'date.after_or_equal' => 'Travel date cannot be in the past.',
        ];
    }
}
