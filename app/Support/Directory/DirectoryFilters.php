<?php

declare(strict_types=1);

namespace App\Support\Directory;

use Illuminate\Support\Str;

/**
 * Lo que el visitante pidió en una página de directorio (plan 041, CA-041-8): texto a buscar, categoría y número de página.
 * Todo ya viene validado por `ShowDirectoryRequest`; aquí solo se normaliza.
 */
final readonly class DirectoryFilters
{
    /** Registros por página: nunca más de 100 (AGENTS.md). */
    public const PER_PAGE = 24;

    public function __construct(
        public string $search = '',
        public ?string $category = null,
        public int $page = 1,
    ) {}

    /** @param  array<string, mixed>  $validated */
    public static function from(array $validated): self
    {
        $search = isset($validated['q']) && is_string($validated['q']) ? trim($validated['q']) : '';
        $category = isset($validated['category']) && is_string($validated['category']) && Str::isUuid($validated['category']) ? strtolower($validated['category']) : null;
        $page = isset($validated['page']) ? max(1, (int) $validated['page']) : 1;

        return new self($search, $category, $page);
    }

    /** El texto como patrón `ILIKE` seguro: los comodines propios del patrón se escapan y el valor viaja siempre como enlace. */
    public function likePattern(): ?string
    {
        if ($this->search === '') {
            return null;
        }

        return '%'.addcslashes($this->search, '\%_').'%';
    }

    /** @return array<string, string> lo que se conserva en las direcciones de página siguiente y anterior */
    public function query(): array
    {
        return array_filter(['q' => $this->search, 'category' => $this->category], static fn (?string $value): bool => $value !== null && $value !== '');
    }
}
