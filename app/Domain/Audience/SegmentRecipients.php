<?php

namespace App\Domain\Audience;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SegmentRecipients
{
    public function __construct(private EligibleRecipients $eligible) {}

    /** @param array<array-key, mixed> $rules
     * @return Builder<Contact>
     */
    public function forRules(int $list, string $operator, array $rules): Builder
    {
        $recipients = $this->eligible->forList($list);
        if ($rules === []) {
            return $recipients;
        }

        if (array_is_list($rules)) {
            $rules = [
                'type' => 'group',
                'operator' => $operator === 'any' ? 'any' : 'all',
                'children' => array_map(fn (array $rule): array => [
                    'type' => 'rule',
                    'field' => $rule['field'],
                    'operator' => 'is',
                    'value' => $rule['value'],
                ], $rules),
            ];
        }

        $this->applyNode($recipients, $rules);

        return $recipients;
    }

    /**
     * @param  Builder<Contact>  $query
     * @param  array<array-key, mixed>  $node
     */
    private function applyNode(Builder $query, array $node): void
    {
        if (($node['type'] ?? null) === 'group') {
            $operator = $node['operator'] ?? 'all';
            $children = $node['children'] ?? [];
            if (! is_array($children)) {
                throw new \LogicException('Grupo de segmento inválido.');
            }
            foreach ($children as $index => $child) {
                if (! is_array($child)) {
                    throw new \LogicException('Condición de segmento inválida.');
                }
                $boolean = $index > 0 && $operator === 'any' ? 'or' : 'and';
                $query->where(function (Builder $nested) use ($child): void {
                    $this->applyNode($nested, $child);
                }, null, null, $boolean);
            }

            return;
        }

        $field = $node['field'] ?? null;
        $value = $node['value'] ?? null;
        $operator = $node['operator'] ?? 'is';
        if ($field === 'tag' && in_array($operator, ['has_any', 'has_all'], true) && is_array($value)) {
            if (! array_is_list($value) || array_filter($value, static fn (mixed $id): bool => ! is_int($id)) !== []) {
                throw new \LogicException('Regla de etiquetas múltiples inválida.');
            }
            $this->applyTagSetRule($query, $value, $operator === 'has_all');

            return;
        }
        $negative = $operator === 'is_not';
        if (! is_string($field) || (! is_int($value) && ! is_string($value))) {
            throw new \LogicException('Regla de segmento inválida.');
        }

        match ($field) {
            'gender' => $query->where('contacts.gender', $negative ? '!=' : '=', $value),
            'preferred_branch' => $this->applyPreferredBranchRule($query, (int) $value, $negative),
            'branch' => $this->applyBranchRule($query, (int) $value, $negative),
            'tag' => $this->applyTagRule($query, (int) $value, $negative),
            'province', 'contact_type', 'company', 'origin' => $this->applyTextRule($query, $field, (string) $value, $negative),
            'created_at', 'date_of_birth' => $this->applyDateRule($query, $field, $operator, (string) $value),
            default => throw new \LogicException('Regla de segmento desconocida.'),
        };
    }

    /** @param Builder<Contact> $query */
    private function applyTextRule(Builder $query, string $field, string $value, bool $negative): void
    {
        $columns = ['province' => 'contacts.province', 'contact_type' => 'contacts.contact_type', 'company' => 'contacts.company', 'origin' => 'contacts.origin'];
        $column = $columns[$field];
        if ($negative) {
            $query->where(function (Builder $condition) use ($column, $value): void {
                $condition->whereNull($column)->orWhereRaw('LOWER('.$column.') != ?', [Str::lower($value)]);
            });

            return;
        }
        $query->whereRaw('LOWER('.$column.') = ?', [Str::lower($value)]);
    }

    /** @param Builder<Contact> $query */
    private function applyDateRule(Builder $query, string $field, string $operator, string $value): void
    {
        $column = $field === 'created_at' ? 'contacts.created_at' : 'contacts.date_of_birth';
        match ($operator) {
            'on' => $query->whereDate($column, '=', $value),
            'before' => $query->whereDate($column, '<', $value),
            'after' => $query->whereDate($column, '>', $value),
            default => throw new \LogicException('Operador de fecha desconocido.'),
        };
    }

    /** @param Builder<Contact> $query */
    private function applyBranchRule(Builder $query, int $branchId, bool $negative): void
    {
        $condition = fn ($subquery) => $subquery->from('contact_branches')
            ->whereColumn('contact_branches.contact_id', 'contacts.id')
            ->where('contact_branches.branch_id', $branchId);

        if ($negative) {
            $query->whereNotExists($condition);

            return;
        }

        $query->whereExists($condition);
    }

    /** @param Builder<Contact> $query */
    private function applyPreferredBranchRule(Builder $query, int $branchId, bool $negative): void
    {
        if (! $negative) {
            $query->where('contacts.preferred_branch_id', $branchId);

            return;
        }

        $query->where(function (Builder $condition) use ($branchId): void {
            $condition->whereNull('contacts.preferred_branch_id')
                ->orWhere('contacts.preferred_branch_id', '!=', $branchId);
        });
    }

    /** @param Builder<Contact> $query */
    private function applyTagRule(Builder $query, int $tagId, bool $negative): void
    {
        $condition = fn ($subquery) => $subquery->from('contact_tags')
            ->whereColumn('contact_tags.contact_id', 'contacts.id')
            ->where('contact_tags.tag_id', $tagId);

        if ($negative) {
            $query->whereNotExists($condition);

            return;
        }

        $query->whereExists($condition);
    }

    /** @param Builder<Contact> $query
     * @param  list<int>  $tagIds
     */
    private function applyTagSetRule(Builder $query, array $tagIds, bool $all): void
    {
        $query->whereExists(function ($subquery) use ($tagIds, $all): void {
            $subquery->from('contact_tags')
                ->select('contact_tags.contact_id')
                ->whereColumn('contact_tags.contact_id', 'contacts.id')
                ->whereIn('contact_tags.tag_id', $tagIds);
            if ($all) {
                $subquery->groupBy('contact_tags.contact_id')
                    ->havingRaw('COUNT(DISTINCT contact_tags.tag_id) = ?', [count($tagIds)]);
            }
        });
    }
}
