<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Visitas;

use App\Models\VisitEvidence;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVisitaRequest extends FormRequest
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
            'uuid' => ['required', 'string', 'max:255'],
            'status' => ['required', 'string', 'max:50'],
            'route' => ['required', 'string', 'max:100'],
            'is_opportunity' => ['required'],
            'client_id' => ['nullable', 'integer'],
            'opportunity_client_name' => ['nullable', 'string', 'max:255'],
            'distance_to_client' => ['nullable', 'numeric'],
            'is_mock_location' => ['nullable'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0'],
            'comments' => ['nullable', 'string'],
            'visited_at' => ['required', 'date_format:Y-m-d H:i:s'],

            // Corte en seco: prohibir campos antiguos de foto única a nivel de visita
            'photo' => ['prohibited'],
            'photo_path' => ['prohibited'],

            // Nueva estructura obligatoria de evidencias (1:N)
            'evidences' => ['required', 'array', 'min:1'],
            'evidences.*.photo' => ['required', 'image', 'max:10240'],
            'evidences.*.activity_type' => [
                'required',
                'string',
                Rule::in(VisitEvidence::ALLOWED_API_ACTIVITY_TYPES),
            ],
            'evidences.*.captured_at' => ['nullable', 'date_format:Y-m-d H:i:s'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.prohibited' => 'El campo photo está deprecado. Envía las fotos dentro del arreglo evidences.',
            'photo_path.prohibited' => 'El campo photo_path está deprecado. Envía las fotos dentro del arreglo evidences.',
            'evidences.required' => 'Debe enviar al menos una evidencia fotográfica en evidences.',
            'evidences.min' => 'Debe enviar al menos una evidencia fotográfica en evidences.',
            'evidences.*.activity_type.in' => 'El tipo de actividad debe ser uno de: ' . implode(', ', VisitEvidence::ALLOWED_API_ACTIVITY_TYPES) . '.',
        ];
    }
}
