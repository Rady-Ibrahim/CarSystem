<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Auth\Models\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request, true);

        $logs = $this->query($filters)->paginate(30)->withQueryString();

        return view('admin.audit-logs.index', [
            'logs' => $logs,
            'admins' => Admin::query()->orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request, false);

        return response()->streamDownload(function () use ($filters): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['id', 'admin', 'action', 'entity_type', 'entity_id', 'before', 'after', 'metadata', 'created_at'], ',', '"', '');

            $this->query($filters)->chunk(200, function ($logs) use ($out): void {
                foreach ($logs as $log) {
                    $row = [
                        $log->id,
                        $log->admin?->email,
                        $log->action,
                        $log->entity_type,
                        $log->entity_id,
                        json_encode($log->before, JSON_UNESCAPED_UNICODE),
                        json_encode($log->after, JSON_UNESCAPED_UNICODE),
                        json_encode($log->metadata, JSON_UNESCAPED_UNICODE),
                        $log->created_at?->toIso8601String(),
                    ];

                    fputcsv($out, array_map(fn ($cell) => $this->safeCell((string) $cell), $row), ',', '"', '');
                }
            });

            fclose($out);
        }, 'audit-logs.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request, bool $withPage): array
    {
        $rules = [
            'admin_id' => ['sometimes', 'nullable', 'integer'],
            'action' => ['sometimes', 'nullable', 'string', 'max:100'],
            'entity_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'entity_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'date_from' => ['sometimes', 'nullable', 'date'],
            'date_to' => ['sometimes', 'nullable', 'date'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
        ];

        if ($withPage) {
            $rules['page'] = ['sometimes', 'integer', 'min:1'];
        }

        $filters = $request->validate($rules);

        $filters['date_from'] = $filters['date_from'] ?? $filters['from'] ?? null;
        $filters['date_to'] = $filters['date_to'] ?? $filters['to'] ?? null;
        unset($filters['from'], $filters['to']);

        if (! empty($filters['date_from']) && ! empty($filters['date_to']) && $filters['date_from'] > $filters['date_to']) {
            throw ValidationException::withMessages([
                'date_to' => ['تاريخ البداية يجب ألا يتجاوز تاريخ النهاية.'],
            ]);
        }

        return $filters;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters): Builder
    {
        $query = AdminAuditLog::query()->with('admin');

        if (! empty($filters['admin_id'])) {
            $query->where('admin_id', (int) $filters['admin_id']);
        }
        if (! empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }
        if (! empty($filters['entity_type'])) {
            $query->where('entity_type', $filters['entity_type']);
        }
        if (! empty($filters['entity_id'])) {
            $query->where('entity_id', $filters['entity_id']);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        return $query->orderByDesc('id');
    }

    private function safeCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }
}
