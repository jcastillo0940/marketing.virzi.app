<?php

namespace App\Http\Controllers;

use App\Domain\Reports\CampaignReport;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignReportController extends Controller
{
    public function index(Request $request, CampaignReport $report): Response
    {
        $filters = $report->filters($this->validatedInput($request), $this->user($request));

        return Inertia::render('Reports', [
            'filters' => $filters,
            'options' => $report->options($filters, $this->user($request)),
            'summary' => $report->summary($filters, $this->user($request)),
            'runs' => $report->campaignRows($filters, $this->user($request))->withQueryString(),
            'insights' => $report->insights($filters, $this->user($request)),
            'businessTimezone' => (string) config('app.business_timezone', 'America/Panama'),
            'exportUrl' => route('reports.export', array_filter($filters, fn ($value): bool => $value !== null)),
        ]);
    }

    public function export(Request $request, CampaignReport $report): StreamedResponse
    {
        $user = $this->user($request);
        $filters = $report->filters($this->validatedInput($request), $user);
        $rows = $report->csvRows($filters, $user);

        return response()->streamDownload(function () use ($rows): void {
            $stream = fopen('php://output', 'wb');
            if (! is_resource($stream)) {
                return;
            }
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                'Ejecución', 'Campaña', 'Asunto', 'Segmento', 'Estado', 'Creada UTC',
                'Elegibles', 'Aceptados', 'Entrega confirmada', 'Aperturas únicas estimadas',
                'Clics únicos', 'Bajas', 'Cobertura tracking %', 'Tasa de entrega %',
                'Open rate %', 'CTR %', 'CTOR %', 'Rebotes permanentes', 'Rebotes temporales', 'Quejas', 'Costo',
            ]);

            foreach ($rows as $row) {
                $eligible = $row->eligible;
                $accepted = $row->accepted;
                $delivered = $row->deliveredConfirmed;
                $opens = $row->uniqueOpens;
                $clicks = $row->uniqueClicks;
                $values = [
                    $row->runId, $row->campaignName, $row->subject, $row->segmentName, $row->status, $row->createdAt,
                    $eligible, $accepted, $delivered, $opens, $clicks, $row->unsubscribes,
                    $this->percentage($row->tracked, $eligible),
                    $this->percentage($delivered, $accepted),
                    $this->percentage($opens, $delivered > 0 ? $delivered : $accepted),
                    $this->percentage($clicks, $delivered > 0 ? $delivered : $accepted),
                    $this->percentage($clicks, $opens),
                    'N/D', 'N/D', 'N/D', 'N/D',
                ];
                fputcsv($stream, array_map($this->spreadsheetSafe(...), $values));
            }

            fclose($stream);
        }, 'reportes-campanas-'.Date::now('America/Panama')->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array<string, mixed> */
    private function validatedInput(Request $request): array
    {
        $input = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'run' => ['nullable', 'integer', 'min:1'],
            'segment' => ['nullable', 'integer', 'min:1'],
            'branch' => ['nullable', 'string', 'max:24'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other', 'unspecified'])],
        ]);
        if (isset($input['from'], $input['to']) && $input['from'] > $input['to']) {
            throw ValidationException::withMessages(['to' => 'La fecha final debe ser igual o posterior a la inicial.']);
        }
        if (isset($input['from'], $input['to'])
            && Date::parse($input['from'])->diffInDays(Date::parse($input['to'])) > 365) {
            throw ValidationException::withMessages(['to' => 'El rango máximo por consulta es de 366 días.']);
        }

        return $input;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function percentage(int $numerator, int $denominator): ?float
    {
        return $denominator === 0 ? null : round($numerator * 100 / $denominator, 1);
    }

    private function spreadsheetSafe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^[\s\x00]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }
}
