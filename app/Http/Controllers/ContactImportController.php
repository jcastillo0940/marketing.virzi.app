<?php

namespace App\Http\Controllers;

use App\Domain\Audience\ContactCsv;
use App\Domain\Audience\ContactImportTemplate;
use App\Domain\Audience\ContactXlsx;
use App\Jobs\ImportContacts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactImportController extends Controller
{
    public function template(string $format, ContactImportTemplate $template): \Illuminate\Http\Response
    {
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);
        $xlsx = $format === 'xlsx';

        return response($xlsx ? $template->xlsx() : $template->csv(), 200, [
            'Content-Type' => $xlsx
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla-contactos.'.$format.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Imports', [
            'imports' => DB::table('imports')->where('user_id', $request->user()?->getAuthIdentifier())
                ->orderByDesc('id')->paginate(20, [
                    'id', 'status', 'valid_count', 'processed_count', 'created_count', 'skipped_count',
                ]),
            'selected' => null,
        ]);
    }

    public function show(Request $request, int $import): Response
    {
        $record = $this->ownedImport($request, $import);
        $rows = json_decode($record->rows ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        if ($record->status === 'mapping') {
            $record->headers = json_decode($record->headers ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            $record->mapping = json_decode($record->mapping ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $record->sample = array_slice($rows, 0, 5);
            $record->preview = [];
        } else {
            $record->preview = array_slice($rows, 0, 5);
        }
        $record->issues = json_decode($record->issues, true, flags: JSON_THROW_ON_ERROR);
        unset($record->rows);

        return Inertia::render('Imports', ['imports' => null, 'selected' => $record]);
    }

    public function store(Request $request, ContactCsv $csv, ContactXlsx $xlsx): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'extensions:csv,xlsx', 'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream', 'max:1024']]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        $extension = strtolower($file->getClientOriginalExtension());
        $inspected = $extension === 'xlsx' ? $xlsx->inspect($file) : $csv->inspect($file);
        $mapping = $csv->defaultMapping($inspected['headers']);
        $usedHeaders = array_values(array_filter($mapping));
        $requiresMapping = ! in_array('email', $mapping, true)
            || count(array_diff($inspected['headers'], $usedHeaders)) > 0;
        $parsed = $requiresMapping ? null : $csv->mapRows($inspected['rows'], $mapping);
        $id = DB::table('imports')->insertGetId([
            'user_id' => $request->user()?->getAuthIdentifier(),
            'status' => 'mapping',
            'valid_count' => $parsed === null ? 0 : count($parsed['rows']),
            'invalid_count' => $parsed['invalid'] ?? 0,
            'duplicate_count' => $parsed['duplicates'] ?? 0,
            'rows' => json_encode($inspected['rows'], JSON_THROW_ON_ERROR),
            'issues' => json_encode([], JSON_THROW_ON_ERROR),
            'headers' => json_encode($inspected['headers'], JSON_THROW_ON_ERROR),
            'mapping' => json_encode($mapping, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return to_route('imports.show', $id);
    }

    public function map(Request $request, int $import, ContactCsv $csv): RedirectResponse
    {
        $record = $this->ownedImport($request, $import);
        if ($record->status !== 'mapping') {
            throw ValidationException::withMessages(['mapping' => 'Esta importación ya fue mapeada o no se puede modificar.']);
        }
        $headers = json_decode($record->headers ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        $fields = ['email', 'first_name', 'last_name', 'phone', 'date_of_birth', 'province', 'contact_type', 'company', 'origin', 'tags'];
        $rules = ['mapping' => ['required', 'array:'.implode(',', $fields)], 'mapping.email' => ['required', 'string', Rule::in($headers)]];
        foreach (array_diff($fields, ['email']) as $field) {
            $rules["mapping.{$field}"] = ['nullable', 'string', Rule::in($headers)];
        }
        $input = $request->validate($rules);
        $mapping = array_replace(array_fill_keys($fields, null), $input['mapping']);
        $selected = array_values(array_filter($mapping, fn ($source) => is_string($source) && $source !== ''));
        if (count($selected) !== count(array_unique($selected))) {
            throw ValidationException::withMessages(['mapping' => 'Asigna cada columna fuente a un solo campo.']);
        }

        DB::transaction(function () use ($request, $import, $csv, $mapping): void {
            $locked = DB::table('imports')->where('id', $import)
                ->where('user_id', $request->user()?->getAuthIdentifier())->lockForUpdate()->first();
            abort_if($locked === null, 404);
            if ($locked->status !== 'mapping') {
                throw ValidationException::withMessages(['mapping' => 'La importación ya no espera un mapeo.']);
            }
            $sourceRows = json_decode($locked->rows, true, flags: JSON_THROW_ON_ERROR);
            $parsed = $csv->mapRows($sourceRows, $mapping);
            DB::table('imports')->where('id', $import)->update([
                'status' => 'preview',
                'valid_count' => count($parsed['rows']),
                'invalid_count' => $parsed['invalid'],
                'duplicate_count' => $parsed['duplicates'],
                'rows' => json_encode($parsed['rows'], JSON_THROW_ON_ERROR),
                'issues' => json_encode($parsed['issues'], JSON_THROW_ON_ERROR),
                'headers' => null,
                'mapping' => json_encode($mapping, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        });

        return to_route('imports.show', $import);
    }

    public function exportErrors(Request $request, int $import): StreamedResponse
    {
        $record = $this->ownedImport($request, $import);
        $issues = json_decode($record->issues, true, flags: JSON_THROW_ON_ERROR);
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()?->getAuthIdentifier(),
            'action' => 'contact_import.errors_exported',
            'subject_type' => 'import',
            'subject_id' => $import,
            'created_at' => now(),
        ]);

        return response()->streamDownload(function () use ($issues): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['fila', 'problema']);
            foreach ($issues as $issue) {
                fputcsv($stream, [(int) $issue['row'], $this->spreadsheetSafe((string) $issue['message'])]);
            }
            fclose($stream);
        }, "importacion-{$import}-errores.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function confirm(Request $request, int $import): RedirectResponse
    {
        $record = $this->ownedImport($request, $import);

        if ($record->valid_count > 0) {
            $queued = DB::table('imports')->where('id', $import)
                ->where('user_id', $request->user()?->getAuthIdentifier())
                ->whereIn('status', ['preview', 'failed'])
                ->update(['status' => 'queued', 'updated_at' => now()]);

            if ($queued === 1) {
                ImportContacts::dispatch($import)->afterCommit();
            }
        }

        return to_route('imports.show', $import);
    }

    public function cancel(Request $request, int $import): RedirectResponse
    {
        DB::transaction(function () use ($request, $import): void {
            $record = DB::table('imports')->where('id', $import)
                ->where('user_id', $request->user()?->getAuthIdentifier())
                ->lockForUpdate()->first();
            abort_if($record === null, 404);

            if (! in_array($record->status, ['mapping', 'preview', 'queued', 'processing', 'failed'], true)) {
                throw ValidationException::withMessages(['import' => 'Esta importación ya no se puede cancelar.']);
            }

            DB::table('imports')->where('id', $import)->update([
                'status' => 'cancelled',
                'rows' => null,
                'headers' => null,
                'mapping' => null,
                'updated_at' => now(),
            ]);
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'action' => 'contact_import.cancelled',
                'subject_type' => 'import',
                'subject_id' => $import,
                'created_at' => now(),
            ]);
        });

        return to_route('imports.show', $import);
    }

    private function ownedImport(Request $request, int $id): stdClass
    {
        $record = DB::table('imports')->where('id', $id)
            ->where('user_id', $request->user()?->getAuthIdentifier())->first();

        abort_if($record === null, 404);

        return $record;
    }

    private function spreadsheetSafe(string $value): string
    {
        return preg_match('/^[=+@\\-\t\r]/', $value) ? "'".$value : $value;
    }
}
