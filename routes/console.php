<?php

use Illuminate\Support\Facades\Schedule;

// Before the working day starts, so managers find the alert in their inbox.
Schedule::command('stock:reorder-suggestions')
    ->dailyAt('07:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();
