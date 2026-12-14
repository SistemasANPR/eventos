<?php

declare(strict_types=1);

namespace App\Support\Landings;

use App\Enums\LandingBlockType;
use App\Models\Event;
use App\Models\SponsorCategory;
use App\Models\SubmissionType;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Valida y normaliza la lista completa de bloques que llega del editor (plan 022, CA-022-9, 10, 14).
 * Un bloque es `{id, type, ...campos}` (la forma del borrador del editor). Todo o nada: un error en
 * cualquier bloque rechaza la lista entera, con un error por campo (`blocks.2.title.es`). Los
 * identificadores los fija el servidor: el del cliente solo se conserva si ya existe en el borrador
 * actual (para que un bloque mantenga su identidad entre guardados); cualquier otro se descarta y se
 * genera uno nuevo.
 */
final class LandingBlocks
{
    /**
     * @param  list<string>  $currentIds  identificadores del borrador guardado
     * @param  bool  $forCall  `true` en la landing de una convocatoria: solo ella admite los bloques `call_*` (plan 033)
     * @param  bool  $forPage  `true` en la landing de una página pública (patrocinadores u hospedajes, plan 041): no lleva encabezado ni pie (los toma de la landing del evento) ni bloques `call_*`
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public static function validate(Event $event, mixed $blocks, array $currentIds = [], bool $forCall = false, bool $forPage = false): array
    {
        if (! is_array($blocks) || ! array_is_list($blocks)) {
            throw ValidationException::withMessages(['blocks' => __('landings.errors.invalid')]);
        }

        if (count($blocks) > LandingBlockRules::MAX_BLOCKS) {
            throw ValidationException::withMessages(['blocks' => __('landings.errors.too_many_blocks', ['max' => LandingBlockRules::MAX_BLOCKS])]);
        }

        $errors = [];
        $clean = [];
        $used = [];
        /** @var array<string, array{0: string, 1: string}> $categories ruta del campo => [qué es, id] de lo que el bloque pide (categorías de propuesta y de patrocinador) */
        $categories = [];

        foreach ($blocks as $index => $block) {
            $cleaned = self::cleanBlock($event, $block, "blocks.{$index}", $currentIds, $used, $errors, $categories, $forCall, false, 0, $forPage);

            if ($cleaned !== null) {
                $clean[] = $cleaned;
            }
        }

        // Cada bloque de categoría de propuesta y cada categoría de patrocinador que elige un bloque de patrocinadores (también dentro de
        // una columna) apunta a una de ESTE evento (nunca de otro evento ni de otra organización).
        foreach (self::missingCategories($event, $categories) as $path => $message) {
            $errors[$path] = $message;
        }

        if ($errors === []) {
            $errors = self::limits($clean);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return LandingChrome::pin($clean);
    }

    /**
     * Identificadores de todos los bloques de la lista, también los que van dentro de las columnas: un bloque conserva su
     * identidad entre guardados aunque esté dentro de una columna.
     *
     * @param  array<array-key, mixed>  $blocks
     * @return list<string>
     */
    public static function ids(array $blocks): array
    {
        $ids = [];

        foreach (LandingColumns::flatten($blocks) as $block) {
            if (is_string($block['id'] ?? null)) {
                $ids[] = $block['id'];
            }
        }

        return $ids;
    }

    /**
     * Valida y normaliza un bloque, de nivel superior o dentro de una columna (`$nested`); un `columns` valida además cada
     * uno de los bloques de sus columnas con estas mismas reglas. `$level` son los niveles de contenedores que ya lo envuelven (0 en el
     * nivel superior): un contenedor dentro de otro solo cabe hasta `LandingColumns::MAX_NESTING`. `null` si lo que llega no es un bloque ni de un tipo válido
     * (el error ya quedó en `$errors`).
     *
     * @param  list<string>  $currentIds
     * @param  array<string, true>  $used
     * @param  array<string, string>  $errors
     * @param  array<string, array{0: string, 1: string}>  $categories
     * @return array<string, mixed>|null
     */
    private static function cleanBlock(Event $event, mixed $block, string $path, array $currentIds, array &$used, array &$errors, array &$categories, bool $forCall, bool $nested, int $level, bool $forPage = false): ?array
    {
        if (! is_array($block) || array_is_list($block)) {
            $errors[$path] = self::message('landings.errors.invalid');

            return null;
        }

        $type = is_string($block['type'] ?? null) ? LandingBlockType::tryFrom($block['type']) : null;

        if ($type === null || (! $forCall && $type->isForCall()) || (($forCall || $forPage) && $type->isChrome()) || ($nested && ! LandingColumns::acceptsAt($type, $forCall, $level))) {
            $errors["{$path}.type"] = self::message('landings.errors.block_type');

            return null;
        }

        // Las columnas que llegan en la forma anterior (texto o imagen) se convierten en bloques antes de validar.
        $block = LandingColumns::normalize($block);

        $checked = LandingBlockRules::check($type, array_diff_key($block, ['id' => 1, 'type' => 1]), $event->offeredLocales(), $event->default_locale);

        foreach ($checked['errors'] as $field => $message) {
            $errors["{$path}.{$field}"] = $message;
        }

        $content = $checked['content'];

        if ($type === LandingBlockType::Category && is_string($content['submissionTypeId'] ?? null) && ! isset($checked['errors']['submissionTypeId'])) {
            $categories["{$path}.submissionTypeId"] = [SubmissionType::class, $content['submissionTypeId']];
        }

        // El ancla de un «Editor de texto» es única en toda la landing (también entre los bloques de las columnas) y no puede ser una de las
        // que ya usa la página. Se anota en `$used` con un prefijo que un identificador de bloque (uuid) nunca tiene.
        if (in_array($type, [LandingBlockType::HtmlText, LandingBlockType::CustomHtml], true) && is_string($content['anchor'] ?? null) && ! isset($checked['errors']['anchor'])) {
            $anchor = $content['anchor'];

            if (LandingBlockRules::anchorIsReserved($anchor) || isset($used["#anchor:{$anchor}"])) {
                $errors["{$path}.anchor"] = self::message('landings.errors.anchor_taken');
            } else {
                $used["#anchor:{$anchor}"] = true;
            }
        }

        if ($type === LandingBlockType::Sponsors) {
            self::checkSponsorCategories($content, $path, $checked['errors'], $errors, $categories);
        }

        if ($type === LandingBlockType::Columns) {
            $content['columns'] = self::cleanColumns($event, $block['columns'] ?? null, "{$path}.columns", $currentIds, $used, $errors, $categories, $forCall, $level + 1, $forPage);
        }

        return ['id' => self::resolveId($block['id'] ?? null, $currentIds, $used), 'type' => $type->value, ...$content];
    }

    /**
     * Las columnas (1 a 4) de un bloque `columns`, cada una `{blocks: [...]}` con hasta `MAX_BLOCKS_PER_COLUMN` bloques validados.
     *
     * @param  list<string>  $currentIds
     * @param  array<string, true>  $used
     * @param  array<string, string>  $errors
     * @param  array<string, array{0: string, 1: string}>  $categories
     * @return list<array{blocks: list<array<string, mixed>>}>
     */
    private static function cleanColumns(Event $event, mixed $columns, string $path, array $currentIds, array &$used, array &$errors, array &$categories, bool $forCall, int $level, bool $forPage = false): array
    {
        if (! is_array($columns) || ! array_is_list($columns) || count($columns) < LandingColumns::MIN_COLUMNS || count($columns) > LandingColumns::MAX_COLUMNS) {
            $errors[$path] = self::message('landings.errors.invalid');

            return [['blocks' => []], ['blocks' => []]];
        }

        $out = [];

        foreach ($columns as $position => $column) {
            $columnPath = "{$path}.{$position}";
            $blocks = [];

            if (! is_array($column) || array_is_list($column)) {
                $errors[$columnPath] = self::message('landings.errors.invalid');
                $out[] = ['blocks' => []];

                continue;
            }

            foreach (array_keys($column) as $key) {
                if (! in_array($key, ['id', 'blocks'], true)) {
                    $errors["{$columnPath}.{$key}"] = self::message('landings.errors.unknown_field');
                }
            }

            $inner = $column['blocks'] ?? [];

            if (! is_array($inner) || ! array_is_list($inner)) {
                $errors["{$columnPath}.blocks"] = self::message('landings.errors.invalid');
            } elseif (count($inner) > LandingColumns::MAX_BLOCKS_PER_COLUMN) {
                $errors["{$columnPath}.blocks"] = self::message('landings.errors.too_many', ['max' => LandingColumns::MAX_BLOCKS_PER_COLUMN]);
            } else {
                foreach ($inner as $index => $child) {
                    $cleaned = self::cleanBlock($event, $child, "{$columnPath}.blocks.{$index}", $currentIds, $used, $errors, $categories, $forCall, true, $level, $forPage);

                    if ($cleaned !== null) {
                        $blocks[] = $cleaned;
                    }
                }
            }

            $out[] = ['blocks' => $blocks];
        }

        return $out;
    }

    /**
     * El borrador tal como lo edita el cliente (`LandingBlockDraft[]`): textos completos por idioma, imágenes
     * con su URL de editor y claves de lista.
     *
     * @param  array<array-key, mixed>  $blocks
     * @param  list<string>  $locales
     * @param  Closure(string): ?string  $imageUrl
     * @return list<array<string, mixed>>
     */
    public static function forEditor(array $blocks, array $locales, Closure $imageUrl): array
    {
        $out = [];

        foreach (LandingColumns::normalizeAll($blocks) as $block) {
            $type = LandingBlockType::tryFrom((string) ($block['type'] ?? ''));

            if ($type !== null) {
                $id = (string) $block['id'];
                $out[] = ['id' => $id, 'type' => $type->value, ...LandingBlockRules::present($type, $block, $locales, $imageUrl, $id)];
            }
        }

        return $out;
    }

    /**
     * ¿Dos listas de bloques dicen lo mismo? `jsonb` no conserva el orden de las claves de un objeto, así
     * que se compara en forma canónica (claves ordenadas; el orden de las listas sí cuenta).
     *
     * @param  array<array-key, mixed>|null  $a
     * @param  array<array-key, mixed>|null  $b
     */
    public static function same(?array $a, ?array $b): bool
    {
        return $a !== null && $b !== null && self::canonical($a) === self::canonical($b);
    }

    /**
     * Identificadores de imagen que referencian los bloques ya normalizados.
     *
     * @param  array<array-key, mixed>  $blocks
     * @return list<string>
     */
    public static function imageIds(array $blocks): array
    {
        $ids = [];

        foreach (LandingColumns::normalizeAll($blocks) as $block) {
            $type = LandingBlockType::tryFrom((string) ($block['type'] ?? ''));

            if ($type !== null) {
                $ids = [...$ids, ...LandingBlockRules::imageIds($type, $block)];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function canonical(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::canonical($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * Los bloques de patrocinadores: en modo «solo estas categorías» hace falta elegir al menos una, y cada categoría elegida se
     * anota para comprobar después que es de este evento.
     *
     * @param  array<string, mixed>  $content  el contenido ya normalizado del bloque
     * @param  array<string, string>  $fieldErrors  los errores de campo que ya dio el esquema
     * @param  array<string, string>  $errors
     * @param  array<string, array{0: string, 1: string}>  $categories
     */
    private static function checkSponsorCategories(array $content, string $path, array $fieldErrors, array &$errors, array &$categories): void
    {
        $chosen = is_array($content['categories'] ?? null) ? $content['categories'] : [];

        if (($content['mode'] ?? 'all') === 'custom' && $chosen === [] && ! isset($fieldErrors['categories'])) {
            $errors["{$path}.categories"] = self::message('landings.errors.sponsor_categories_required');
        }

        foreach ($chosen as $index => $item) {
            $id = is_array($item) ? ($item['categoryId'] ?? null) : null;

            if (is_string($id) && ! isset($fieldErrors["categories.{$index}.categoryId"])) {
                $categories["{$path}.categories.{$index}.categoryId"] = [SponsorCategory::class, $id];
            }
        }
    }

    /**
     * Los campos cuya categoría (de propuesta o de patrocinador) no existe en el evento, con su mensaje de error.
     *
     * @param  array<string, array{0: string, 1: string}>  $categories  ruta del campo => [modelo, id de la categoría]
     * @return array<string, string>
     */
    private static function missingCategories(Event $event, array $categories): array
    {
        $missing = [];

        foreach ([SubmissionType::class => 'landings.errors.category_not_found', SponsorCategory::class => 'landings.errors.sponsor_category_not_found'] as $model => $key) {
            $wanted = array_filter($categories, static fn (array $reference): bool => $reference[0] === $model);

            if ($wanted === []) {
                continue;
            }

            $found = $model::query()
                ->where('organization_id', $event->organization_id)
                ->where('event_id', $event->id)
                ->whereIn('id', array_values(array_unique(array_column($wanted, 1))))
                ->pluck('id')
                ->map(static fn (mixed $id): string => strtolower((string) $id))
                ->all();

            foreach ($wanted as $path => $reference) {
                if (! in_array($reference[1], $found, true)) {
                    $missing[$path] = self::message($key);
                }
            }
        }

        return $missing;
    }

    /**
     * @param  list<array<string, mixed>>  $clean
     * @return array<string, string>
     */
    private static function limits(array $clean): array
    {
        // Los bloques que van dentro de una columna cuentan contra el mismo máximo de la landing.
        $all = LandingColumns::flatten($clean);

        if (count($all) > LandingBlockRules::MAX_BLOCKS) {
            return ['blocks' => __('landings.errors.too_many_blocks', ['max' => LandingBlockRules::MAX_BLOCKS])];
        }

        $count = static fn (LandingBlockType $type): int => count(array_filter($all, static fn (array $block): bool => $block['type'] === $type->value));

        if ($count(LandingBlockType::Category) > LandingBlockRules::MAX_CATEGORY_BLOCKS) {
            return ['blocks' => __('landings.errors.too_many_categories', ['max' => LandingBlockRules::MAX_CATEGORY_BLOCKS])];
        }

        if ($count(LandingBlockType::Sponsors) > LandingBlockRules::MAX_SPONSORS_BLOCKS) {
            return ['blocks' => __('landings.errors.too_many_sponsors_blocks', ['max' => LandingBlockRules::MAX_SPONSORS_BLOCKS])];
        }

        if ($count(LandingBlockType::SiteHeader) > 1 || $count(LandingBlockType::SiteFooter) > 1) {
            return ['blocks' => __('landings.errors.one_header')];
        }

        if (count(self::imageIds($clean)) > LandingBlockRules::MAX_IMAGES) {
            return ['blocks' => __('landings.errors.too_many_images', ['max' => LandingBlockRules::MAX_IMAGES])];
        }

        if (strlen(json_encode($clean, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > LandingBlockRules::MAX_DRAFT_BYTES) {
            return ['blocks' => __('landings.errors.too_large', ['max' => intdiv(LandingBlockRules::MAX_DRAFT_BYTES, 1024)])];
        }

        return [];
    }

    /**
     * Mensaje traducido. `__()` puede devolver un arreglo si la clave apunta a un grupo; aquí siempre es una cadena.
     *
     * @param  array<string, int|string>  $replace
     */
    private static function message(string $key, array $replace = []): string
    {
        $message = __($key, $replace);

        return is_string($message) ? $message : $key;
    }

    /**
     * @param  list<string>  $currentIds
     * @param  array<string, true>  $used
     */
    private static function resolveId(mixed $sent, array $currentIds, array &$used): string
    {
        $id = is_string($sent) && in_array($sent, $currentIds, true) && ! isset($used[$sent]) ? $sent : (string) Str::uuid();
        $used[$id] = true;

        return $id;
    }
}
