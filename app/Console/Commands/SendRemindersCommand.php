<?php

namespace App\Console\Commands;

use App\Actions\Reminders\SendDueReminders;
use Illuminate\Console\Command;

class SendRemindersCommand extends Command
{
    protected $signature = 'reminders:send';

    protected $description = 'Send all due automatic email reminders for active requests';

    public function handle(SendDueReminders $sendDueReminders): int
    {
        $sent = $sendDueReminders->handle();

        $this->info(__('app.commands.reminders_sent', ['count' => $sent]));

        return self::SUCCESS;
    }
}
