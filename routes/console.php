<?php

use App\Domain\Ai\Models\AiConversation;
use App\Domain\Ai\Models\AiPendingAction;
use App\Domain\Ai\Models\AiUsage;
use App\Domain\Ai\MorningSummary\Models\MorningSummary;
use App\Domain\Anomalies\Models\Anomaly;
use App\Domain\Mail\Models\EmailLog;
use App\Domain\Notifications\Models\AlertNotification;
use App\Domain\Operations\Models\ScheduledTaskRun;
use App\Domain\Purchasing\Actions\PurgeInvoiceImportFiles;
use App\Domain\Purchasing\Models\InvoiceImport;
use App\Domain\Shared\Country\Country;
use App\Domain\Shared\Support\SchedulerHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Licence signing keys (module 1.4): delete retired keys past the keep period.
Schedule::command('licence:keys:prune')->daily()->onOneServer();

// Licences (module 1.3): move stored statuses along their dates (trial → grace → expired). Idempotent.
Schedule::command('licences:refresh')->dailyAt('00:05')->onOneServer()->withoutOverlapping();

// Cash billing (module 1.8): due invoices, overdue → suspension after the grace, trial emails. Idempotent.
Schedule::command('billing:run')->dailyAt('06:00')->onOneServer()->withoutOverlapping();

// GoCardless (module 1.12): heal missed webhooks and amount drift before the billing run.
Schedule::command('billing:reconcile-gocardless')->dailyAt('05:30')->onOneServer()->withoutOverlapping();

// Email log (module 1.7): delete rows older than the retention period (12 months).
Schedule::command('model:prune', ['--model' => [EmailLog::class]])->daily()->onOneServer();

// AI (module 6.1): conversations and proposals after `ai.retention_days`, usage rows after `ai.usage_retention_months`.
Schedule::command('model:prune', ['--model' => [AiConversation::class, AiPendingAction::class, AiUsage::class]])->dailyAt('02:30')->onOneServer();

// Till health (module 2.7): online/offline, versions, sync and clock per till; raises and clears health alerts.
Schedule::command('till-health:refresh')->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);

// Owner alerts (module 7.8): urgent emails two minutes after each health refresh; the daily digest at 07:00 London;
// bell entries after 90 days.
Schedule::command('alerts:check')->cron('2-59/5 * * * *')->onOneServer()->withoutOverlapping(10);
Schedule::command('alerts:digest')->dailyAt('07:00')->timezone(Country::zone())->onOneServer()->withoutOverlapping(60);
// Morning summary (module 6.3): the stored summaries and their AI narratives after `ai.retention_days`.
Schedule::command('model:prune', ['--model' => [MorningSummary::class]])->dailyAt('02:40')->onOneServer();
Schedule::command('model:prune', ['--model' => [AlertNotification::class]])->dailyAt('03:15')->onOneServer();

// Reporting tables (module 3.1): re-queue shop-days whose rebuild job was lost or failed (pushes queue their own).
Schedule::command('reports:process-dirty')->everyMinute()->onOneServer()->withoutOverlapping(10);

// Privacy (module 7.7): count customers past each business's data retention; anonymise only where the owner turned
// on automatic anonymising (the rest stay a dry run).
Schedule::command('privacy:retention', ['--apply'])->dailyAt('03:30')->onOneServer()->withoutOverlapping();

// Online store OS-9: unpaid card orders past their hold become "payment not completed" (their slots are free already).
Schedule::command('online-store:expire-payments')->everyMinute()->onOneServer()->withoutOverlapping(5);
// Online store audit OSA-21, OSA-22: uncollected ready orders closed, customer details removed after the retention period.
Schedule::command('online-store:housekeeping')->hourly()->onOneServer()->withoutOverlapping(30);

// Partner onboarding API: retries of the partner webhook outbox (first attempts are queued at once).
Schedule::command('partners:send-webhooks')->everyMinute()->onOneServer()->withoutOverlapping(10);

// W5 BikeBook connector: retries of the webhook outbox to BikeBook (nothing while WORKSHOP_CONNECTOR is off).
Schedule::command('workshop:send-webhooks')->everyMinute()->onOneServer()->withoutOverlapping(10);

// Shelf labels (gap #6): queue labels for offers that start today or ended yesterday.
Schedule::command('labels:queue-offers')->dailyAt('00:10')->timezone(Country::zone())->onOneServer()->withoutOverlapping(60);

// Customer agreement (owner 2026-12-13): reminders to owners who have not signed (nothing is blocked).
Schedule::command('agreements:remind')->dailyAt('10:00')->timezone(Country::zone())->onOneServer()->withoutOverlapping(30);

// Admin dashboard (module 1.9): a heartbeat so System health can show the scheduler is running.
Schedule::call(fn () => SchedulerHeartbeat::beat())->everyMinute()->name('scheduler:heartbeat')->onOneServer();

// Invoice import (module 6.5): uploaded files go after 90 days, the import rows after 24 months.
Schedule::call(fn () => app(PurgeInvoiceImportFiles::class)->handle())->name('invoice-imports:purge-files')->dailyAt('03:40')->onOneServer();
Schedule::command('model:prune', ['--model' => [InvoiceImport::class]])->dailyAt('03:45')->onOneServer();

// Anomaly alerts (module 6.6): hourly checks of today (sales gaps, out-of-hours sales) and the daily checks of
// yesterday before the 07:00 digest; findings kept 24 months.
Schedule::command('anomalies:detect')->hourlyAt(15)->onOneServer()->withoutOverlapping(30);
Schedule::command('anomalies:detect', ['--daily'])->dailyAt('06:30')->timezone(Country::zone())->onOneServer()->withoutOverlapping(60);
Schedule::command('model:prune', ['--model' => [Anomaly::class]])->dailyAt('03:50')->onOneServer();

// Admin "Sync & jobs": scheduled task run records after 30 days.
Schedule::command('model:prune', ['--model' => [ScheduledTaskRun::class]])->dailyAt('03:55')->onOneServer();

// Pharmacy dm+d release server (W4): NHSBSA publishes on TRUD on Mondays (usually by 06:00 UK); a bank-holiday week
// may come on Tuesday, so Tuesday runs again (idempotent: nothing new → nothing written). Does nothing while
// PHARMACY_DMD is off or no TRUD key is set.
Schedule::command('pharmacy:dmd-fetch')->weeklyOn(1, '07:30')->timezone(Country::zone())->onOneServer()->withoutOverlapping(60);
Schedule::command('pharmacy:dmd-fetch')->weeklyOn(2, '07:30')->timezone(Country::zone())->onOneServer()->withoutOverlapping(60);
