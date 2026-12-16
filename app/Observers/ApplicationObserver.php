<?php

namespace App\Observers;

use App\Jobs\NotifyNewApplicationInMaxJob;
use App\Models\Application;

class ApplicationObserver
{
    public function created(Application $application): void
    {
        if ($application->status !== 'new' || ! config('max_bot.enabled')) {
            return;
        }

        $job = NotifyNewApplicationInMaxJob::dispatch($application->id);
        if ($application->external_source === 'external_requests' && is_numeric($application->external_id)) {
            $job->delay(now()->addSeconds(5));
        }
    }
}
