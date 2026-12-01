<?php

namespace App\Domain\Audience;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContactCsv
{
    public const MAX_ROWS = 1000;

    /** @return array{headers: list<string>, rows: list<array<string, string|null>>} */
    public function inspect(UploadedFile $file): array
    {
        $stream = fopen($file->getPathname(), 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'No se pudo leer el archivo.']);
        }

        try {
            $headerLine = fgets($stream);
            if ($headerLine === false) {
                throw ValidationException::withMessages(['file' => 'El archivo está vacío.']);
            }
            $headerLine = Str::startsWith($headerLine, "\xEF\xBB\xBF") ? substr($headerLine, 3) : $headerLine;
            $delimiter = $this->delimiter($headerLine);
            $headers = array_map(fn (?string $value) => trim($value ?? ''), str_getcsv($headerLine, $delimiter, '"', ''));
            $normalized = array_map($this->normalizeHeader(...), $headers);
            if (in_array('', $normalized, true) || count($normalized) > 80
                || count($normalized) !== count(array_unique($normalized))
                || in_array('_ row number', $normalized, true)) {
                throw ValidationException::withMessages(['file' => 'Usa encabezados no vacíos, únicos y hasta 80 columnas.']);
            }

            $rows = [];
            $rowNumber = 1;
            while (($record = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
                $rowNumber++;
                if ($rowNumber > self::MAX_ROWS + 1) {
                    throw ValidationException::withMessages(['file' => 'El archivo admite hasta 1000 filas de datos.']);
                }
                if ($record === [null]) {
                    continue;
                }
                if (! mb_check_encoding($record, 'UTF-8')) {
                    throw ValidationException::withMessages(['file' => 'El CSV debe estar codificado en UTF-8.']);
                }

                $row = [];
                foreach ($headers as $index => $header) {
                    $row[$header] = isset($record[$index]) ? trim($record[$index]) : null;
                }
                $row['_row_number'] = (string) $rowNumber;
                $rows[] = $row;
            }

            return compact('headers', 'rows');
        } finally {
            fclose($stream);
        }
    }

    /** @param list<string> $headers
     * @return array<string, string|null>
     */
    public function defaultMapping(array $headers): array
    {
        $aliases = [
            'email' => ['email', 'e-mail', 'correo', 'correo electronico', 'email address', 'correo de contacto'],
            'first_name' => ['first_name', 'first name', 'nombre', 'nombre de contacto'],
            'last_name' => ['last_name', 'last name', 'apellido', 'apellidos'],
            'phone' => ['phone', 'telefono', 'teléfono', 'mobile', 'celular'],
            'date_of_birth' => ['date_of_birth', 'fecha de nacimiento', 'birth date', 'birthday'],
            'province' => ['province', 'provincia'],
            'contact_type' => ['contact_type', 'tipo de contacto'],
            'company' => ['company', 'empresa'],
            'origin' => ['origin', 'origen', 'source', 'fuente'],
            'tags' => ['tags', 'etiquetas'],
        ];
        $byNormalized = [];
        foreach ($headers as $header) {
            $byNormalized[$this->normalizeHeader($header)] = $header;
        }

        $mapping = [];
        $used = [];
        foreach ($aliases as $field => $names) {
            foreach ($names as $name) {
                $key = $this->normalizeHeader($name);
                if (isset($byNormalized[$key]) && ! isset($used[$key])) {
                    $mapping[$field] = $byNormalized[$key];
                    $used[$key] = true;
                    break;
                }
            }
        }

        foreach (array_keys($aliases) as $field) {
            $mapping[$field] ??= null;
        }

        return $mapping;
    }

    /** @param list<array<string, string|null>> $sourceRows
     * @param  array<string, string|null>  $mapping
     * @return array{rows: list<array<string, mixed>>, issues: list<array{row: int, message: string}>, invalid: int, duplicates: int}
     */
    public function mapRows(array $sourceRows, array $mapping): array
    {
        $archivedKeys = [];
        if (($mapping['tags'] ?? null) !== null) {
            $tagKeys = [];
            foreach ($sourceRows as $source) {
                foreach (explode('|', (string) ($source[$mapping['tags']] ?? '')) as $name) {
                    if (trim($name) !== '') {
                        $tagKeys[TagKey::fromName($name)] = true;
                    }
                }
            }
            if ($tagKeys !== []) {
                $archivedKeys = array_fill_keys(DB::table('tags')->whereIn('tag_key', array_keys($tagKeys))
                    ->whereNotNull('archived_at')->pluck('tag_key')->all(), true);
            }
        }
        $rows = [];
        $issues = [];
        $seen = [];
        $invalid = 0;
        $duplicates = 0;
        foreach ($sourceRows as $index => $source) {
            $sourceRowNumber = (int) ($source['_row_number'] ?? $index + 2);
            $value = fn (string $field): ?string => isset($mapping[$field], $source[$mapping[$field]])
                ? trim((string) $source[$mapping[$field]]) ?: null
                : null;
            $row = [
                'email' => $value('email') ?? '',
                'first_name' => $value('first_name'),
                'last_name' => $value('last_name'),
                'phone' => $value('phone'),
                'date_of_birth' => $value('date_of_birth'),
                'province' => $value('province'),
                'contact_type' => $value('contact_type') !== null ? Str::lower((string) $value('contact_type')) : null,
                'company' => $value('company'),
                'origin' => $value('origin'),
            ];
            $tagNames = $value('tags') === null ? [] : array_values(array_unique(array_filter(array_map('trim', explode('|', (string) $value('tags'))))));
            $row['tags'] = $tagNames;

            foreach ($tagNames as $tagName) {
                if (isset($archivedKeys[TagKey::fromName($tagName)])) {
                    $invalid++;
                    $issues[] = ['row' => $sourceRowNumber, 'message' => 'La fila contiene una etiqueta no disponible.'];

                    continue 2;
                }
            }

            $validator = Validator::make($row, [
                'email' => ['required', 'email', 'max:254'],
                'first_name' => ['nullable', 'string', 'max:120'],
                'last_name' => ['nullable', 'string', 'max:120'],
                'phone' => ['nullable', 'string', 'max:40'],
                'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
                'province' => ['nullable', 'string', 'max:120'],
                'contact_type' => ['nullable', 'in:individual,company'],
                'company' => ['nullable', 'string', 'max:120'],
                'origin' => ['nullable', 'string', 'max:120'],
                'tags' => ['array', 'max:20'],
                'tags.*' => ['string', 'min:1', 'max:80', 'not_regex:/,/'],
            ]);

            if ($validator->fails()) {
                $invalid++;
                $issues[] = ['row' => $sourceRowNumber, 'message' => 'Correo, atributos o formato de fila inválidos.'];

                continue;
            }

            $key = Str::lower($row['email']);
            if (isset($seen[$key])) {
                $duplicates++;
                $issues[] = ['row' => $sourceRowNumber, 'message' => 'Dirección duplicada en el archivo.'];

                continue;
            }

            $seen[$key] = true;
            $mapped = [...$row, 'email_key' => $key];
            if (! array_key_exists('tags', $mapping) || $mapping['tags'] === null) {
                unset($mapped['tags']);
            }
            $rows[] = $mapped;
        }

        return compact('rows', 'issues', 'invalid', 'duplicates');
    }

    /** Backwards-compatible reader for canonical CSV headers. */
    /** @return array{rows: list<array<string, mixed>>, issues: list<array{row: int, message: string}>, invalid: int, duplicates: int} */
    public function read(UploadedFile $file): array
    {
        $inspected = $this->inspect($file);

        return $this->mapRows($inspected['rows'], $this->defaultMapping($inspected['headers']));
    }

    private function delimiter(string $header): string
    {
        $delimiters = [',', ';', "\t"];
        usort($delimiters, fn (string $left, string $right) => substr_count($header, $right) <=> substr_count($header, $left));

        return $delimiters[0];
    }

    private function normalizeHeader(string $header): string
    {
        return Str::of($header)->lower()->replaceMatches('/[^\pL\pN]+/u', ' ')->trim()->toString();
    }
}
