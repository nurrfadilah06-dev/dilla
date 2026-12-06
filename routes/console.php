<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune')->daily();
Schedule::command('attendance:mark-absent')->everyThirtyMinutes();
Schedule::command('invoices:mark-overdue')->daily();
Schedule::command('debts:mark-overdue')->daily();
