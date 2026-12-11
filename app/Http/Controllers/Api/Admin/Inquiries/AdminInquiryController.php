<?php

namespace App\Http\Controllers\Api\Admin\Inquiries;

use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AdminInquiryController extends Controller
{
    /**
     * GET /api/admin/inquiries?days=30&status=new&q=abc&page=1
     */
    public function index(Request $request)
    {
        $days = (int) $request->query('days', 30);
        $days = max(1, min($days, 365));
        $from = Carbon::now()->subDays($days);

        $status = $request->query('status'); // new / contacted / closed / null(all)
        $q = trim((string) $request->query('q', ''));

        $query = Inquiry::query()
            ->where('created_at', '>=', $from);

        if ($status && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($q !== '') {
            $query->where(function ($qq) use ($q) {
                $qq->where('full_name', 'like', "%{$q}%")
                   ->orWhere('email', 'like', "%{$q}%")
                   ->orWhere('phone', 'like', "%{$q}%")
                   ->orWhere('message', 'like', "%{$q}%")
                   ->orWhere('business_type', 'like', "%{$q}%");
            });
        }

        $rows = $query
            ->orderByDesc('created_at')
            ->paginate(12);

        return response()->json([
            'ok' => true,
            'days' => $days,
            'filters' => [
                'status' => $status ?? 'all',
                'q' => $q ?: null,
            ],
            'inquiries' => $rows->items(),
            'pagination' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    /**
     * GET /api/admin/inquiries/{id}
     */
    public function show(int $id)
    {
        $row = Inquiry::query()->findOrFail($id);

        return response()->json([
            'ok' => true,
            'inquiry' => $row,
        ]);
    }

    /**
     * PATCH /api/admin/inquiries/{id}
     * body: { status: "contacted" }
     */
    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => 'required|in:new,contacted,closed',
        ]);

        $row = Inquiry::query()->findOrFail($id);
        $row->status = $data['status'];
        $row->save();

        return response()->json([
            'ok' => true,
            'inquiry' => $row,
        ]);
    }

    /**
     * DELETE /api/admin/inquiries/{id}
     */
    public function destroy(int $id)
    {
        $row = Inquiry::query()->findOrFail($id);
        $row->delete();

        return response()->json(['ok' => true]);
    }
}
