<?php

namespace App\Http\Controllers;

use App\Models\AdminAlert;
use App\Support\AdminAlerts;
use Illuminate\Http\Request;

// admin paneļa ziņojumi - kas jāpārbauda vai jāsalabo
class AdminAlertController extends Controller
{
    public function index(Request $request)
    {
        $this->refresh();

        $closed = $request->query('status') === 'closed';

        $alerts = AdminAlert::with('resolver:id,name')
            ->when($closed,
                fn($q) => $q->whereIn('status', ['resolved', 'dismissed'])->latest('resolved_at')->limit(100),
                fn($q) => $q->where('status', 'open')->latest('last_at'))
            ->get()
            ->map(fn($a) => [
                'id' => $a->id,
                'type' => $a->type,
                'data' => $a->data,
                'count' => $a->count,
                'status' => $a->status,
                'last_at' => $a->last_at,
                'resolved_at' => $a->resolved_at,
                // null - atrisinājās pats (piem. apvienoja grāmatas)
                'resolver' => $a->resolver?->name,
            ]);

        return response()->json($alerts);
    }

    public function count()
    {
        AdminAlerts::checkStaleSwaps();

        return response()->json(['count' => AdminAlert::where('status', 'open')->count()]);
    }

    public function resolve(Request $request, AdminAlert $alert)
    {
        return $this->close($request, $alert, 'resolved');
    }

    // par šo lietu vairs neziņot
    public function dismiss(Request $request, AdminAlert $alert)
    {
        return $this->close($request, $alert, 'dismissed');
    }

    public function reopen(AdminAlert $alert)
    {
        $alert->update(['status' => 'open', 'resolved_by' => null, 'resolved_at' => null]);

        return response()->json(['status' => 'open']);
    }

    private function close(Request $request, AdminAlert $alert, string $status)
    {
        $alert->update([
            'status' => $status,
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        return response()->json(['status' => $status]);
    }

    // pirms rādīšanas pārbauda, vai kas nav atrisinājies pats
    private function refresh(): void
    {
        AdminAlerts::checkStaleSwaps();

        AdminAlert::where('type', 'duplicate_book')->where('status', 'open')->get()
            ->each(fn($a) => AdminAlerts::checkTitle($a->data['title']));
    }
}
