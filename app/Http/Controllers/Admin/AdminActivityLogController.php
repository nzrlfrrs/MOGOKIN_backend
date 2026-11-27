<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $rawAction = $request->query('action');
        $rawDateFrom = $request->query('date_from');
        $rawDateTo = $request->query('date_to');
        $rawSearch = $request->query('search');

        $action = is_string($rawAction) ? trim($rawAction) : '';
        $dateFrom = is_string($rawDateFrom) ? trim($rawDateFrom) : '';
        $dateTo = is_string($rawDateTo) ? trim($rawDateTo) : '';
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        $query = AdminActivityLog::with('admin')->latest('created_at')->latest('id');

        if ($action !== '' && array_key_exists($action, AdminActivityLog::ACTION_LABELS)) {
            $query->where('action', $action);
        }

        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            try {
                $startUtc = Carbon::createFromFormat('!Y-m-d', $dateFrom, 'Asia/Jakarta')
                    ->startOfDay()
                    ->utc();
                $query->where('created_at', '>=', $startUtc);
            } catch (\Throwable) {
                $dateFrom = '';
            }
        } else {
            $dateFrom = '';
        }

        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            try {
                $endUtc = Carbon::createFromFormat('!Y-m-d', $dateTo, 'Asia/Jakarta')
                    ->endOfDay()
                    ->utc();
                $query->where('created_at', '<=', $endUtc);
            } catch (\Throwable) {
                $dateTo = '';
            }
        } else {
            $dateTo = '';
        }

        if ($search !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('target_label', $like, "%{$search}%")
                    ->orWhere('ip_address', $like, "%{$search}%")
                    ->orWhereHas('admin', function ($adminQuery) use ($search, $like) {
                        $adminQuery->where('name', $like, "%{$search}%")
                            ->orWhere('email', $like, "%{$search}%");
                    });
            });
        }

        $logs = $query->paginate(15)->withQueryString()->through(function (AdminActivityLog $log) {
            $createdAtWib = $log->created_at?->copy()->setTimezone('Asia/Jakarta');

            return [
                'id' => $log->id,
                'action' => $log->action,
                'action_label' => AdminActivityLog::labelFor($log->action),
                'target_type' => $log->target_type,
                'target_id' => $log->target_id,
                'target_label' => $log->target_label,
                'metadata' => $log->metadata ?? [],
                'ip_address' => $log->ip_address ?? '-',
                'admin_name' => $log->admin?->name ?? 'Sistem / Terhapus',
                'admin_email' => $log->admin?->email ?? '-',
                'created_at_formatted' => $createdAtWib ? $createdAtWib->format('d M Y, H:i') : '-',
            ];
        });

        $summary = AdminActivityLog::select('action', DB::raw('COUNT(*) as total'))
            ->groupBy('action')
            ->get()
            ->map(fn ($row) => [
                'action' => $row->action,
                'label' => AdminActivityLog::labelFor($row->action),
                'total' => (int) $row->total,
            ])
            ->values()
            ->all();

        $actionOptions = collect(AdminActivityLog::ACTION_LABELS)
            ->map(fn ($label, $key) => ['value' => $key, 'label' => $label])
            ->values()
            ->all();

        return Inertia::render('Admin/ActivityLogs/Index', [
            'logs' => $logs,
            'summary' => $summary,
            'actionOptions' => $actionOptions,
            'filters' => [
                'action' => $action,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'search' => $search,
            ],
        ]);
    }
}
