<?php

namespace App\Domain\Audience;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

class ContactXlsx
{
    private const MAX_ENTRIES = 50;

    private const MAX_EXPANDED_BYTES = 10_485_760;

    private const MAX_COMPRESSION_RATIO = 100;

    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /** @return array{headers: list<string>, rows: list<array<string, string|null>>} */
    public function inspect(UploadedFile $file): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getPathname()) !== true) {
            throw ValidationException::withMessages(['file' => 'El libro XLSX no es válido.']);
        }

        try {
            $this->validateArchive($zip);
            $sharedStrings = $this->sharedStrings($zip);
            $dateStyles = $this->dateStyles($zip);
            $sheetPath = $this->firstWorksheetPath($zip);
            $sheet = $this->xml($this->entry($zip, $sheetPath));
            if ($sheet === null) {
                throw ValidationException::withMessages(['file' => 'La primera hoja del libro no es XML válido.']);
            }

            $xmlRows = $this->xpath($sheet, '//x:sheetData/x:row') ?: [];
            if (count($xmlRows) > ContactCsv::MAX_ROWS + 1) {
                throw ValidationException::withMessages(['file' => 'El libro admite hasta 1000 filas de datos.']);
            }
            $sourceRows = [];
            $headers = [];
            $maxRow = 0;
            foreach ($xmlRows as $row) {
                $rowNumber = (int) ($row['r'] ?? 0);
                if ($rowNumber < 1 || $rowNumber > ContactCsv::MAX_ROWS + 1) {
                    throw ValidationException::withMessages(['file' => 'El libro excede el límite de filas permitido.']);
                }
                $maxRow = max($maxRow, $rowNumber);
                $cells = [];
                foreach ($this->xpath($row, './x:c') ?: [] as $cell) {
                    if ($this->xpath($cell, './x:f') !== []) {
                        throw ValidationException::withMessages(['file' => 'El libro contiene fórmulas; reemplázalas por valores antes de importarlo.']);
                    }
                    $reference = (string) ($cell['r'] ?? '');
                    if (! preg_match('/^([A-Z]{1,3})[1-9][0-9]*$/', $reference, $match)) {
                        throw ValidationException::withMessages(['file' => 'El libro contiene una referencia de celda inválida.']);
                    }
                    $column = $this->columnIndex($match[1]);
                    if ($column > 80) {
                        throw ValidationException::withMessages(['file' => 'El libro admite hasta 80 columnas.']);
                    }
                    $cells[$column] = $this->cellValue($cell, $sharedStrings, $dateStyles);
                }

                if ($rowNumber === 1) {
                    if ($cells === []) {
                        throw ValidationException::withMessages(['file' => 'La primera hoja no tiene encabezados.']);
                    }
                    ksort($cells);
                    $headers = [];
                    for ($index = 1; $index <= max(array_keys($cells)); $index++) {
                        $headers[] = trim($cells[$index] ?? '');
                    }

                    continue;
                }

                if ($headers === []) {
                    continue;
                }
                $record = [];
                foreach ($headers as $index => $header) {
                    $record[$header] = $cells[$index + 1] ?? null;
                }
                if (array_filter($record, fn (?string $value) => $value !== null && $value !== '') !== []) {
                    $record['_row_number'] = (string) $rowNumber;
                    $sourceRows[] = $record;
                }
            }

            $normalizedHeaders = array_map(fn (string $header) => mb_strtolower(trim($header)), $headers);
            if ($headers === [] || in_array('', $headers, true)
                || count($headers) !== count(array_unique($normalizedHeaders))
                || in_array('_row_number', $normalizedHeaders, true)) {
                throw ValidationException::withMessages(['file' => 'Usa encabezados no vacíos y únicos en la primera fila.']);
            }
            if (count($sourceRows) > ContactCsv::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => 'El libro admite hasta 1000 filas de datos.']);
            }

            return ['headers' => $headers, 'rows' => $sourceRows];
        } finally {
            $zip->close();
        }
    }

    private function validateArchive(ZipArchive $zip): void
    {
        if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
            throw ValidationException::withMessages(['file' => 'El libro contiene una cantidad no permitida de archivos internos.']);
        }
        $expanded = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            $name = (string) ($stat['name'] ?? '');
            if ($name === '' || str_starts_with($name, '/') || str_contains($name, '..') || str_contains($name, '\\')) {
                throw ValidationException::withMessages(['file' => 'El libro contiene rutas internas inválidas.']);
            }
            $lowerName = strtolower($name);
            if (str_contains($lowerName, 'vbaproject') || str_contains($lowerName, 'externallinks')
                || str_contains($lowerName, 'activex') || str_contains($lowerName, 'embeddings')) {
                throw ValidationException::withMessages(['file' => 'No se permiten macros, objetos activos ni vínculos externos en el libro.']);
            }
            $size = (int) ($stat['size'] ?? 0);
            $compressed = (int) ($stat['comp_size'] ?? 0);
            $expanded += $size;
            if ($size > self::MAX_EXPANDED_BYTES || $expanded > self::MAX_EXPANDED_BYTES
                || ($size > 0 && ($compressed === 0 || $size / $compressed > self::MAX_COMPRESSION_RATIO))) {
                throw ValidationException::withMessages(['file' => 'El libro excede los límites de compresión permitidos.']);
            }
            if (str_ends_with(strtolower($name), '.rels')) {
                $relationships = $this->xml($this->entry($zip, $name));
                if ($relationships !== null && $this->xpath($relationships, '//*[@TargetMode="External"]') !== []) {
                    throw ValidationException::withMessages(['file' => 'El libro no puede contener relaciones externas.']);
                }
            }
        }
        if ($zip->locateName('xl/workbook.xml') === false || $zip->locateName('[Content_Types].xml') === false) {
            throw ValidationException::withMessages(['file' => 'El archivo no es un libro XLSX válido.']);
        }
    }

    /** @return list<string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }
        $xml = $this->xml($this->entry($zip, 'xl/sharedStrings.xml'));
        if ($xml === null) {
            throw ValidationException::withMessages(['file' => 'La tabla de texto compartido del libro no es válida.']);
        }
        $strings = [];
        foreach ($this->xpath($xml, '//x:si') ?: [] as $item) {
            $text = '';
            foreach ($this->xpath($item, './/x:t') ?: [] as $part) {
                $text .= (string) $part;
            }
            $strings[] = $text;
        }

        return $strings;
    }

    /** @return array<int, true> */
    private function dateStyles(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/styles.xml') === false) {
            return [];
        }
        $xml = $this->xml($this->entry($zip, 'xl/styles.xml'));
        if ($xml === null) {
            throw ValidationException::withMessages(['file' => 'Los formatos de celdas del libro no son válidos.']);
        }
        $formats = [];
        foreach ($this->xpath($xml, '//x:numFmts/x:numFmt') ?: [] as $format) {
            $code = preg_replace('/"[^"]*"|\\\\./', '', (string) ($format['formatCode'] ?? '')) ?? '';
            if (preg_match('/[ymdhis]/i', $code)) {
                $formats[(int) ($format['numFmtId'] ?? 0)] = true;
            }
        }
        $dates = [];
        foreach ($this->xpath($xml, '//x:cellXfs/x:xf') ?: [] as $index => $style) {
            $formatId = (int) ($style['numFmtId'] ?? 0);
            if (isset($formats[$formatId]) || in_array($formatId, [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47], true)) {
                $dates[$index] = true;
            }
        }

        return $dates;
    }

    private function firstWorksheetPath(ZipArchive $zip): string
    {
        $workbook = $this->xml($this->entry($zip, 'xl/workbook.xml'));
        $relationships = $this->xml($this->entry($zip, 'xl/_rels/workbook.xml.rels'));
        if ($workbook === null || $relationships === null) {
            throw ValidationException::withMessages(['file' => 'El libro no identifica una primera hoja válida.']);
        }
        $sheets = $this->xpath($workbook, '//x:sheets/x:sheet') ?: [];
        $sheet = null;
        foreach ($sheets as $candidate) {
            $state = (string) ($candidate['state'] ?? 'visible');
            if ($state === 'visible') {
                $sheet = $candidate;
                break;
            }
        }
        if ($sheet === null) {
            throw ValidationException::withMessages(['file' => 'El libro no contiene una hoja visible.']);
        }
        $attributes = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $relationshipId = (string) ($attributes['id'] ?? '');
        foreach ($this->xpath($relationships, '//p:Relationship') ?: [] as $relationship) {
            if ((string) ($relationship['Id'] ?? '') !== $relationshipId
                || ! str_ends_with((string) ($relationship['Type'] ?? ''), '/worksheet')) {
                continue;
            }
            $target = (string) ($relationship['Target'] ?? '');
            if (! preg_match('#^worksheets/[A-Za-z0-9_.-]+\.xml$#', $target)) {
                break;
            }

            return 'xl/'.$target;
        }

        throw ValidationException::withMessages(['file' => 'La relación de la primera hoja no es válida.']);
    }

    /** @param list<string> $sharedStrings
     * @param  array<int, true>  $dateStyles
     */
    private function cellValue(SimpleXMLElement $cell, array $sharedStrings, array $dateStyles): ?string
    {
        $type = (string) ($cell['t'] ?? 'n');
        if ($type === 'inlineStr') {
            $parts = $this->xpath($cell, './x:is//x:t') ?: [];
            $value = implode('', array_map(fn (SimpleXMLElement $part) => (string) $part, $parts));
        } else {
            $nodes = $this->xpath($cell, './x:v');
            $value = isset($nodes[0]) ? (string) $nodes[0] : '';
        }
        if ($type === 's') {
            $index = filter_var($value, FILTER_VALIDATE_INT);
            if (! is_int($index) || ! array_key_exists($index, $sharedStrings)) {
                throw ValidationException::withMessages(['file' => 'El libro tiene una referencia de texto compartido inválida.']);
            }
            $value = $sharedStrings[$index];
        } elseif (! in_array($type, ['n', 'inlineStr', 'str', 'b', 'e'], true)) {
            throw ValidationException::withMessages(['file' => 'El libro contiene un tipo de celda no admitido.']);
        }
        if ($type === 'e') {
            return null;
        }
        if ($value !== '' && isset($dateStyles[(int) ($cell['s'] ?? -1)]) && is_numeric($value)) {
            $value = Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')->addDays((int) floor((float) $value))->toDateString();
        }

        return trim($value) === '' ? null : trim($value);
    }

    private function xml(string $contents): ?SimpleXMLElement
    {
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $contents)) {
            throw ValidationException::withMessages(['file' => 'El XML del libro contiene declaraciones no permitidas.']);
        }
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($contents, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
        libxml_clear_errors();
        if ($xml instanceof SimpleXMLElement) {
            $xml->registerXPathNamespace('x', self::MAIN_NS);
            $xml->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $xml->registerXPathNamespace('p', 'http://schemas.openxmlformats.org/package/2006/relationships');
        }

        return $xml instanceof SimpleXMLElement ? $xml : null;
    }

    private function entry(ZipArchive $zip, string $name): string
    {
        $contents = $zip->getFromName($name);
        if (! is_string($contents)) {
            throw ValidationException::withMessages(['file' => 'Falta un componente requerido del libro.']);
        }

        return $contents;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return $index;
    }

    /** @return array<SimpleXMLElement>|false */
    private function xpath(SimpleXMLElement $xml, string $expression): array|false
    {
        $xml->registerXPathNamespace('x', self::MAIN_NS);
        $xml->registerXPathNamespace('p', 'http://schemas.openxmlformats.org/package/2006/relationships');

        $result = $xml->xpath($expression);

        return is_array($result) ? array_values($result) : false;
    }
}
