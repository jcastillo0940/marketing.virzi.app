<?php

namespace App\Domain\Automations;

use App\Jobs\ProcessAutomationExecution;
use Illuminate\Support\Facades\DB;

class DispatchDueAutomations
{
    public function dispatch(): int
    {
        $now = now();
        DB::table('automation_executions')->where('status', 'processing')
            ->where('updated_at', '<', $now->copy()->subMinutes(5))
            ->update(['status' => 'queued', 'next_run_at' => $now, 'updated_at' => $now]);
        DB::table('automation_executions')->where('status', 'waiting')->where('next_run_at', '<=', $now)
            ->update(['status' => 'queued', 'updated_at' => $now]);

        $count = 0;
        foreach (DB::table('automation_executions')->where('status', 'queued')->where('next_run_at', '<=', $now)
            ->orderBy('id')->limit(100)->get(['id']) as $candidate) {
            $claimed = DB::transaction(function () use ($candidate, $now): bool {
                $row = DB::table('automation_executions')->where('id', $candidate->id)->lockForUpdate()->first();
                if ($row === null || $row->status !== 'queued' || $row->next_run_at === null
                    || $row->next_run_at > $now->toDateTimeString()) {
                    return false;
                }
                DB::table('automation_executions')->where('id', $row->id)
                    ->update(['status' => 'processing', 'updated_at' => $now]);
                ProcessAutomationExecution::dispatch((int) $row->id)->afterCommit();

                return true;
            });
            $count += (int) $claimed;
        }

        return $count;
    }
}
