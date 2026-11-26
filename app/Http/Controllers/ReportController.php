<?php

namespace App\Http\Controllers;

use App\Services\RankingReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    /** @return array{string, string} */
    private function range(Request $request): array
    {
        $days = in_array((int) $request->query('days', 30), [7, 30, 90], true) ? (int) $request->query('days', 30) : 30;

        return [today()->subDays($days - 1)->toDateString(), today()->toDateString()];
    }

    public function index(Request $request): View
    {
        $access = $this->access($request);
        $org = $access->org;
        $sites = $access->sites()->orderBy('name')->get();
        $schedules = DB::table('report_schedules')->join('sites', 'sites.id', '=', 'report_schedules.site_id')->tap($access->scopeSites('report_schedules.site_id', 'report_schedules.organization_id'))->whereNull('report_schedules.archived_at')->select('report_schedules.*', 'sites.name as site_name')->get();
        $deliveries = DB::table('report_deliveries')->join('report_schedules', 'report_schedules.id', '=', 'report_deliveries.report_schedule_id')->tap($access->scopeSites('report_schedules.site_id', 'report_schedules.organization_id'))->select('report_deliveries.*', 'report_schedules.recipient_email as schedule_recipient_email')->orderByDesc('report_deliveries.created_at')->limit(20)->get();
        foreach ($deliveries as $delivery) {
            $delivery->recipient_email ??= $delivery->schedule_recipient_email;
        }

        return view('workspace.reports', compact('org', 'sites', 'schedules', 'deliveries'));
    }

    public function downloadPdf(Request $request, RankingReport $report): Response
    {
        $access = $this->access($request);
        $org = $access->org;
        $siteId = (int) $request->validate(['site' => ['required', 'integer']])['site'];
        $site = $access->sites()->where('sites.id', $siteId)->first();
        abort_unless($site, 404);
        [$from, $to] = $this->range($request);
        $rows = $report->rows($site->id, $from, $to);

        return Pdf::loadView('reports.pdf', compact('org', 'site', 'rows', 'from', 'to'))->setPaper('a4')->download('rankpulse-report-'.$site->id.'-'.$to.'.pdf');
    }

    public function schedule(Request $request): RedirectResponse
    {
        $access = $this->access($request);
        $org = $access->org;
        $data = $request->validate(['site_id' => ['required', 'integer'], 'recipient_email' => ['required', 'email', 'max:255'], 'frequency' => ['required', 'in:weekly,monthly']]);
        $site = $access->sites()->where('sites.id', $data['site_id'])->first();
        abort_unless($site, 404);
        DB::table('report_schedules')->insert(['organization_id' => $org->id, 'site_id' => $site->id, 'recipient_email' => $data['recipient_email'], 'frequency' => $data['frequency'], 'active' => true, 'next_send_at' => $data['frequency'] === 'weekly' ? now()->addWeek() : now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('audit_events')->insert(['organization_id' => $org->id, 'user_id' => $request->user()->id, 'event' => 'report_schedule.created', 'metadata' => json_encode(['site_id' => $site->id, 'recipient' => $data['recipient_email']]), 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('reports')->with('success', 'Report schedule created. Delivery starts on its next due date.');
    }

    public function toggleSchedule(Request $request, int $id): RedirectResponse
    {
        $access = $this->access($request);
        $org = $access->org;
        $schedule = DB::table('report_schedules')->tap($access->scopeSites('report_schedules.site_id', 'report_schedules.organization_id'))->whereNull('archived_at')->where('id', $id)->first();
        abort_unless($schedule, 404);
        DB::table('report_schedules')->where('id', $id)->update(['active' => ! $schedule->active, 'updated_at' => now()]);

        return back()->with('success', $schedule->active ? 'Report schedule paused.' : 'Report schedule resumed.');
    }

    public function updateSchedule(Request $request, int $id): RedirectResponse
    {
        $access = $this->access($request);
        $org = $access->org;
        $schedule = DB::table('report_schedules')->tap($access->scopeSites('report_schedules.site_id', 'report_schedules.organization_id'))->whereNull('archived_at')->where('id', $id)->first();
        abort_unless($schedule, 404);
        $data = $request->validate(['recipient_email' => ['required', 'email', 'max:255'], 'frequency' => ['required', 'in:weekly,monthly']]);
        DB::table('report_schedules')->where('id', $id)->update([
            'recipient_email' => $data['recipient_email'], 'frequency' => $data['frequency'],
            'next_send_at' => $data['frequency'] === 'weekly' ? now()->addWeek() : now()->addMonth(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Report schedule updated. Next delivery is recalculated from today.');
    }

    public function archiveSchedule(Request $request, int $id): RedirectResponse
    {
        $access = $this->access($request);
        $org = $access->org;
        $updated = DB::table('report_schedules')->tap($access->scopeSites('report_schedules.site_id', 'report_schedules.organization_id'))->whereNull('archived_at')->where('id', $id)
            ->update(['active' => false, 'archived_at' => now(), 'updated_at' => now()]);
        abort_unless($updated, 404);

        return back()->with('success', 'Report schedule archived. Past delivery history is retained.');
    }
}
