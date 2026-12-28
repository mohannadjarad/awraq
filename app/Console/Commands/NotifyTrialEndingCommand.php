<?php

namespace App\Console\Commands;

use App\Actions\Billing\NotifyTrialEnding;
use Illuminate\Console\Command;

class NotifyTrialEndingCommand extends Command
{
    protected $signature = 'billing:notify-trial-ending';

    protected $description = 'Email office owners whose free trial ends within the reminder window';

    public function handle(NotifyTrialEnding $notifyTrialEnding): int
    {
        $notified = $notifyTrialEnding->handle();

        $this->info(__('app.commands.trial_notified', ['count' => $notified]));

        return self::SUCCESS;
    }
}
