<?php

namespace App\Console\Commands;

use App\Services\RankingReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendScheduledReports extends Command
{
    protected $signature = 'rankpulse:send-reports';

    protected $description = 'Send due client reports and record delivery history';

    public function handle(RankingReport $report): int
    {
        if (! app()->environment('testing') && in_array(config('mail.default'), ['log', 'array'], true)) {
            $this->warn('Configure a real mail transport before sending reports.');

            return self::SUCCESS;
        }

        $sent = 0;
        $due = DB::table('report_schedules')->where('active', true)->whereNull('archived_at')->where('next_send_at', '<=', now())->orderBy('next_send_at')->limit(20)->get();
        foreach ($due as $schedule) {
            $deliveryId = DB::transaction(function () use ($schedule): ?int {
                $fresh = DB::table('report_schedules')->where('id', $schedule->id)->lockForUpdate()->first();
                if (! $fresh || ! $fresh->active || $fresh->archived_at || $fresh->next_send_at > now()) {
                    return null;
                }
                // Hold the schedule for an hour while preparing and sending.
                // A failure can retry on the next hourly run.
                DB::table('report_schedules')->where('id', $schedule->id)->update(['next_send_at' => now()->addHour(), 'updated_at' => now()]);

                return DB::table('report_deliveries')->insertGetId(['report_schedule_id' => $schedule->id, 'recipient_email' => $schedule->recipient_email, 'status' => 'preparing', 'created_at' => now(), 'updated_at' => now()]);
            });
            if ($deliveryId === null) {
                continue;
            }

            try {
                $site = DB::table('sites')->where('id', $schedule->site_id)->firstOrFail();
                $org = DB::table('organizations')->where('id', $schedule->organization_id)->firstOrFail();
                $days = $schedule->frequency === 'weekly' ? 7 : 30;
                $from = today()->subDays($days - 1)->toDateString();
                $to = today()->toDateString();
                $rows = $report->rows($site->id, $from, $to);
                $pdf = Pdf::loadView('reports.pdf', compact('org', 'site', 'rows', 'from', 'to'))->setPaper('a4')->output();
                Mail::raw("Your {$site->name} ranking report for {$from} to {$to} is attached.", function ($message) use ($schedule, $site, $pdf, $to): void {
                    $message->to($schedule->recipient_email)->subject("{$site->name} ranking report · {$to}")->attachData($pdf, 'rankpulse-report-'.$to.'.pdf', ['mime' => 'application/pdf']);
                });
                DB::table('report_deliveries')->where('id', $deliveryId)->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
                DB::table('report_schedules')->where('id', $schedule->id)->update(['next_send_at' => $schedule->frequency === 'weekly' ? now()->addWeek() : now()->addMonth(), 'updated_at' => now()]);
                $sent++;
            } catch (Throwable $exception) {
                DB::table('report_deliveries')->where('id', $deliveryId)->update(['status' => 'failed', 'error_message' => mb_substr($exception->getMessage(), 0, 1000), 'updated_at' => now()]);
            }
        }
        $this->info("Sent {$sent} report(s).");

        return self::SUCCESS;
    }
}
