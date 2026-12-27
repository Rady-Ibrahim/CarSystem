<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Auth\Models\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'admin_id' => ['sometimes', 'nullable', 'integer'],
            'action' => ['sometimes', 'nullable', 'string', 'max:100'],
            'entity_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'entity_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $logs = $this->query($filters)->paginate(30)->withQueryString();

        return view('admin.audit-logs.index', [
            'logs' => $logs,
            'admins' => Admin::query()->orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'admin_id' => ['sometimes', 'nullable', 'integer'],
            'action' => ['sometimes', 'nullable', 'string', 'max:100'],
            'entity_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'entity_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
        ]);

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
        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', $filters['to'].' 23:59:59');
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
