<?php

namespace Whilesmart\Paywall\Console;

use Illuminate\Console\Command;
use Whilesmart\Paywall\Jobs\ReportUsageToMicroservice;

class FlushUsageBufferCommand extends Command
{
    protected $signature = 'paywall:flush-usage';

    protected $description = 'Flush buffered usage records to the subscriptions microservice';

    public function handle(): int
    {
        ReportUsageToMicroservice::dispatch();

        $this->info('Usage buffer flush job dispatched.');

        return self::SUCCESS;
    }
}
