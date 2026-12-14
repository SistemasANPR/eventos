<?php

declare(strict_types=1);

namespace App\Http\Requests\Public;

use App\Enums\LandingPage;
use App\Models\Event;
use App\Models\Organization;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Lo que el visitante puede pedir a una página de directorio (plan 041, CA-041-8): `q` (texto a buscar), `category` (categoría de
 * patrocinador), `page` y `lang`. Es una página pública de solo lectura: una petición inválida (un texto larguísimo, una página
 * que no es número) no muestra errores, vuelve a la página sin filtros.
 */
final class ShowDirectoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'lang' => ['nullable', 'string', 'max:5'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $organization = $this->route('organization');
        $event = $this->route('event');
        $page = $this->route('directory');

        if (! $organization instanceof Organization || ! $event instanceof Event || ! is_string($page)) {
            parent::failedValidation($validator);

            return;
        }

        throw new HttpResponseException(redirect()->to(
            route(LandingPage::from($page)->routeName(), ['organization' => $organization->slug, 'event' => $event->slug], false),
        ));
    }
}
