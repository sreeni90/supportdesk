<?php

use App\Support\ReplyDeliveries;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('supportdesk:deliveries', function (ReplyDeliveries $deliveries) {
    $ids = $deliveries->due()->orderBy('id')->limit(10)->pluck('id');
    foreach ($ids as $id) {
        $deliveries->deliver($id);
    }

    $this->info('Processed '.$ids->count().' eligible deliveries.');
})->purpose('Retry due SupportDesk reply notifications');

Schedule::command('supportdesk:deliveries')->everyMinute()->withoutOverlapping(5);
