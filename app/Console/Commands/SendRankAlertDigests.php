<?php

namespace App\Console\Commands;

use App\Mail\RankAlertDigest;
use App\Services\Access\WorkspaceAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendRankAlertDigests extends Command
{
    protected $signature = 'rankpulse:send-rank-alerts';

    protected $description = 'Send one daily ranking alert summary per user';

    public function handle(): int
    {
        if (! app()->environment('testing') && in_array(config('mail.default'), ['log', 'array'], true)) {
            $this->warn('Configure a real mail transport before sending rank alerts.');

            return self::SUCCESS;
        }

        $date = today()->toDateString();
        $cutoff = now();
        $sent = 0;
        $userIds = DB::table('memberships')->distinct()->pluck('user_id');
        foreach ($userIds as $userId) {
            $access = WorkspaceAccess::forUser((int) $userId);
            $user = DB::table('users')->where('id', $userId)->first();
            if (! $access || ! $user || ! $user->email) {
                continue;
            }
            $lastEnd = DB::table('rank_alert_email_deliveries')->where('user_id', $userId)
                ->where('status', 'sent')->max('period_end');
            $since = $lastEnd ?? '1970-01-01 00:00:00';
            $siteIds = $access->sites()->pluck('sites.id');
            $alerts = DB::table('rank_alerts as a')
                ->join('sites as s', 's.id', '=', 'a.site_id')
                ->join('tracked_keywords as k', 'k.id', '=', 'a.tracked_keyword_id')
                ->whereIn('a.site_id', $siteIds)
                ->where('s.rank_alerts_enabled', true)
                ->where('a.created_at', '>', $since)->where('a.created_at', '<=', $cutoff)
                ->orderBy('s.name')->orderBy('k.term')->orderBy('a.id')
                ->select('a.*', 's.name as site_name', 'k.term')->get();
            if ($alerts->isEmpty()) {
                continue;
            }
            $claimed = DB::table('rank_alert_email_deliveries')->insertOrIgnore([
                'user_id' => $userId, 'digest_date' => $date, 'status' => 'sending',
                'period_end' => $cutoff, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if (! $claimed) {
                continue;
            }

            try {
                Mail::to($user->email)->send(new RankAlertDigest($date, $alerts));
                DB::table('rank_alert_email_deliveries')->where('user_id', $userId)->where('digest_date', $date)
                    ->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
                $sent++;
            } catch (Throwable $exception) {
                DB::table('rank_alert_email_deliveries')->where('user_id', $userId)->where('digest_date', $date)
                    ->update(['status' => 'failed', 'error_message' => mb_substr($exception->getMessage(), 0, 1000), 'updated_at' => now()]);
                report($exception);
            }
        }

        $this->info("Sent {$sent} daily rank alert summaries.");

        return self::SUCCESS;
    }
}
