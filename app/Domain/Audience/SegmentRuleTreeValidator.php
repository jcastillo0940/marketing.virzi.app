<?php

namespace App\Domain\Audience;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SegmentRuleTreeValidator
{
    private const MAX_DEPTH = 4;

    private const MAX_NODES = 40;

    private const MAX_CHILDREN = 12;

    /** @return array{type: 'group', operator: 'all'|'any', children: list<array<string, mixed>>} */
    public function validate(mixed $tree): array
    {
        $count = 0;
        $errors = [];
        $normalized = $this->normalizeNode($tree, 1, true, $count, $errors);

        if ($errors !== [] || ! is_array($normalized) || ($normalized['type'] ?? null) !== 'group') {
            throw ValidationException::withMessages(['rules' => $errors[0] ?? 'La definición del segmento no es válida.']);
        }

        /** @var array{type: 'group', operator: 'all'|'any', children: list<array<string, mixed>>} $normalized */
        return $normalized;
    }

    /** @param list<string> $errors
     * @return array<string, mixed>|null
     */
    private function normalizeNode(mixed $node, int $depth, bool $root, int &$count, array &$errors): ?array
    {
        if (! is_array($node) || array_is_list($node) || $depth > self::MAX_DEPTH) {
            $errors[] = 'La estructura de grupos no es válida o excede la profundidad permitida.';

            return null;
        }

        $count++;
        if ($count > self::MAX_NODES) {
            $errors[] = 'El segmento excede el máximo de condiciones y grupos.';

            return null;
        }

        if (($node['type'] ?? null) === 'group') {
            if (array_diff(array_keys($node), ['type', 'operator', 'children']) !== []
                || ! in_array($node['operator'] ?? null, ['all', 'any'], true)
                || ! is_array($node['children'] ?? null)
                || ! array_is_list($node['children'])
                || count($node['children']) > self::MAX_CHILDREN
                || (! $root && $node['children'] === [])) {
                $errors[] = 'Revisa el operador y las condiciones de cada grupo.';

                return null;
            }

            $children = [];
            foreach ($node['children'] as $child) {
                $normalizedChild = $this->normalizeNode($child, $depth + 1, false, $count, $errors);
                if ($normalizedChild !== null) {
                    $children[] = $normalizedChild;
                }
            }

            return ['type' => 'group', 'operator' => $node['operator'], 'children' => $children];
        }

        if (($node['type'] ?? null) !== 'rule'
            || array_diff(array_keys($node), ['type', 'field', 'operator', 'value']) !== []
            || ! in_array($node['field'] ?? null, ['gender', 'branch', 'preferred_branch', 'province', 'contact_type', 'company', 'origin', 'created_at', 'date_of_birth', 'tag'], true)
            || ! array_key_exists('value', $node)) {
            $errors[] = 'Una condición contiene campos u operadores no permitidos.';

            return null;
        }

        $field = $node['field'];
        $value = $node['value'];
        $operator = $node['operator'] ?? null;
        $dateFields = ['created_at', 'date_of_birth'];
        if (in_array($field, $dateFields, true)) {
            if (! in_array($operator, ['on', 'before', 'after'], true) || ! is_string($value)
                || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
                || ! Carbon::hasFormat($value, 'Y-m-d')) {
                $errors[] = 'El operador o la fecha de la condición no son válidos.';

                return null;
            }
        } elseif ($field === 'tag' && in_array($operator, ['has_any', 'has_all'], true)) {
            if (! is_array($value) || ! array_is_list($value) || $value === [] || count($value) > 20) {
                $errors[] = 'Selecciona de 1 a 20 etiquetas para esta condición.';

                return null;
            }
            $tagIds = [];
            foreach ($value as $id) {
                if (! is_int($id) && (! is_string($id) || ! ctype_digit($id))) {
                    $errors[] = 'Una o más etiquetas no son válidas.';

                    return null;
                }
                $tagIds[] = (int) $id;
            }
            if (count($tagIds) !== count(array_unique($tagIds))
                || DB::table('tags')->whereIn('id', $tagIds)->whereNull('archived_at')->count() !== count($tagIds)) {
                $errors[] = 'Una o más etiquetas ya no existen o están archivadas.';

                return null;
            }
            $value = $tagIds;
        } elseif (! in_array($operator, ['is', 'is_not'], true)) {
            $errors[] = 'El operador de la condición no es válido.';

            return null;
        } elseif ($field === 'gender') {
            if (! is_string($value) || ! in_array($value, ['male', 'female', 'other', 'unspecified'], true)) {
                $errors[] = 'El valor de género no es válido.';

                return null;
            }
        } elseif ($field === 'contact_type') {
            if (! is_string($value) || ! in_array($value, ['individual', 'company'], true)) {
                $errors[] = 'El tipo de contacto no es válido.';

                return null;
            }
        } elseif (in_array($field, ['province', 'company', 'origin'], true)) {
            if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > 120) {
                $errors[] = 'El valor de la condición debe tener entre 1 y 120 caracteres.';

                return null;
            }
            $value = trim($value);
        } elseif (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            $errors[] = 'Selecciona una sucursal válida.';

            return null;
        } elseif ($field === 'tag'
            ? ! DB::table('tags')->where('id', (int) $value)->whereNull('archived_at')->exists()
            : ! DB::table('branches')->where('id', (int) $value)->exists()) {
            $errors[] = $field === 'tag' ? 'La etiqueta seleccionada ya no existe.' : 'La sucursal seleccionada ya no existe.';

            return null;
        } else {
            $value = (int) $value;
        }

        return ['type' => 'rule', 'field' => $field, 'operator' => $operator, 'value' => $value];
    }
}
