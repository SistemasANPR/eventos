<?php

declare(strict_types=1);

namespace App\Support\Deletion;

/** Lo que borró una eliminación: filas por tipo y los archivos por borrar tras confirmar la transacción. */
final class ErasureResult
{
    /** @var array<string, int> */
    public array $counts = [];

    public function __construct(public readonly ErasedFiles $files = new ErasedFiles) {}

    public function add(string $key, int $rows): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + $rows;
    }

    public function merge(self $other): void
    {
        foreach ($other->counts as $key => $rows) {
            $this->add($key, $rows);
        }

        $this->files->merge($other->files);
    }
}
