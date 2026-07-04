<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Stable identifier returned by the search endpoint
            'flight_id'  => ['required', 'string', 'size:64'],

            // Must match the number of passenger_details entries
            'passengers' => ['required', 'integer', 'min:1', 'max:9'],

            'passenger_details'                      => ['required', 'array', 'min:1'],
            'passenger_details.*.first_name'         => ['required', 'string', 'max:80'],
            'passenger_details.*.last_name'          => ['required', 'string', 'max:80'],
            'passenger_details.*.date_of_birth'      => ['required', 'date_format:Y-m-d'],
            'passenger_details.*.passport_number'    => ['required', 'string', 'max:20'],
            'passenger_details.*.nationality'        => ['required', 'string', 'size:2'],   // ISO 3166-1 alpha-2
        ];
    }

    /**
     * Additional validation after individual field rules pass.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $passengers = $this->integer('passengers');
            $details    = $this->input('passenger_details', []);

            if (count($details) !== $passengers) {
                $v->errors()->add(
                    'passenger_details',
                    "passenger_details must contain exactly {$passengers} entr" . ($passengers === 1 ? 'y' : 'ies') . "."
                );
            }
        });
    }
}
