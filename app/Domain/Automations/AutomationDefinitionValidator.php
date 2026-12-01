<?php

namespace App\Domain\Automations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AutomationDefinitionValidator
{
    private const TRIGGERS = ['consent_confirmed', 'tag_added', 'manual_test'];

    /**
     * @param  array<string, mixed>  $input
     * @return array{trigger_type: string, trigger_config: array<string, mixed>, definition: list<array<string, mixed>>}
     */
    public function validate(array $input): array
    {
        $validator = Validator::make($input, [
            'trigger_type' => ['required', 'string', 'in:'.implode(',', self::TRIGGERS)],
            'trigger_config' => ['nullable', 'array'],
            'trigger_config.tag_id' => ['required_if:trigger_type,tag_added', 'nullable', 'integer', 'exists:tags,id'],
            'definition' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'definition.*' => ['required', 'array'],
            'definition.*.type' => ['required', 'string', 'in:wait,condition,add_tag,end'],
            'definition.*.minutes' => ['sometimes', 'integer'],
            'definition.*.field' => ['sometimes', 'string', 'max:48'],
            'definition.*.operator' => ['sometimes', 'string', 'max:24'],
            'definition.*.value' => ['sometimes', 'string', 'max:120'],
            'definition.*.yes' => ['sometimes', 'integer'],
            'definition.*.no' => ['sometimes', 'integer'],
            'definition.*.tag_id' => ['sometimes', 'integer', 'exists:tags,id'],
        ]);

        $validator->after(function ($validator) use ($input): void {
            $steps = $input['definition'] ?? null;
            if (! is_array($steps) || ! array_is_list($steps) || count($steps) < 1 || count($steps) > 30) {
                return;
            }

            $hasEnd = false;
            foreach ($steps as $index => $step) {
                if (! is_array($step) || ! is_string($step['type'] ?? null)) {
                    continue;
                }

                if ($step['type'] === 'wait' && (! filter_var($step['minutes'] ?? null, FILTER_VALIDATE_INT)
                    || (int) $step['minutes'] < 1 || (int) $step['minutes'] > 43200)) {
                    $validator->errors()->add("definition.{$index}.minutes", 'La espera debe durar entre 1 y 43 200 minutos.');
                }

                if ($step['type'] === 'condition') {
                    if (! in_array($step['field'] ?? null, ['gender', 'province', 'contact_type', 'company', 'origin', 'preferred_branch_id'], true)
                        || ! in_array($step['operator'] ?? null, ['equals', 'not_equals'], true)
                        || ! is_string($step['value'] ?? null) || mb_strlen($step['value']) > 120) {
                        $validator->errors()->add("definition.{$index}", 'La condición contiene un campo u operador no permitido.');
                    }
                    foreach (['yes', 'no'] as $branch) {
                        $target = $step[$branch] ?? null;
                        if (! filter_var($target, FILTER_VALIDATE_INT) || (int) $target <= $index || (int) $target >= count($steps)) {
                            $validator->errors()->add("definition.{$index}.{$branch}", 'Cada salida debe apuntar a un paso posterior existente.');
                        }
                    }
                }

                if ($step['type'] === 'add_tag') {
                    $tagId = filter_var($step['tag_id'] ?? null, FILTER_VALIDATE_INT);
                    if (! $tagId || ! DB::table('tags')->where('id', $tagId)->whereNull('archived_at')->exists()) {
                        $validator->errors()->add("definition.{$index}.tag_id", 'Selecciona una etiqueta activa.');
                    }
                }

                if ($step['type'] === 'end') {
                    $hasEnd = true;
                }
            }

            if (! $hasEnd) {
                $validator->errors()->add('definition', 'El flujo debe incluir al menos un paso Finalizar.');
            }

            $trigger = $input['trigger_type'] ?? null;
            if ($trigger === 'tag_added') {
                $tagId = filter_var(data_get($input, 'trigger_config.tag_id'), FILTER_VALIDATE_INT);
                if (! $tagId || ! DB::table('tags')->where('id', $tagId)->whereNull('archived_at')->exists()) {
                    $validator->errors()->add('trigger_config.tag_id', 'Selecciona una etiqueta activa para el disparador.');
                }
            }
        });

        $validated = $validator->validate();

        return [
            'trigger_type' => $validated['trigger_type'],
            'trigger_config' => $validated['trigger_config'] ?? [],
            'definition' => array_values($validated['definition']),
        ];
    }
}
