<?php

namespace App\Console\Commands;

use App\Domain\Agreements\Actions\RemindAgreements;
use Illuminate\Console\Command;

/** Reminds owners who have not signed their customer agreement (RemindAgreements). Scheduled daily. */
class AgreementsRemindCommand extends Command
{
    protected $signature = 'agreements:remind';

    protected $description = 'Email a reminder to owners who have not signed their customer agreement';

    public function handle(RemindAgreements $remind): int
    {
        $this->info('Reminders sent: '.$remind->handle());

        return self::SUCCESS;
    }
}
