<?php

namespace App\Http\Requests\API;

use App\Models\Cliente;
use App\Http\Requests\APIRequest;
use App\Rules\TelefonoValido;

class CreateUpdateClienteAPIRequest extends APIRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = Cliente::$rules;

        if ($this->get('cuit','')) {
            $rules['cuit'] = str_replace('{:id}',$this->get('id'),$rules['cuit']);
        } else {
            unset ($rules['cuit']);
        }

        // Contacto: al menos un telefono obligatorio (humana y juridica); email opcional.
        // El formato del telefono se valida siempre que venga cargado (reduce datos erroneos).
        $rules['telefonos'] = 'required|array';
        $rules['telefonos.*.val'] = ['required', new TelefonoValido];
        $rules['emails'] = 'nullable|array';
        $rules['emails.*.val'] = 'nullable|email';

        //\Log::info($rules);
        return $rules;
    }

    /**
     * Mensajes de validacion personalizados.
     *
     * @return array
     */
    public function messages()
    {
        return [
            'telefonos.required' => 'Ingrese al menos un teléfono.',
        ];
    }
}
