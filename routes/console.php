<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Avisos diários de vencimento e estoque baixo (requer o cron do "schedule:run" na hospedagem).
Schedule::command('avisos:diarios')->dailyAt('08:00')->timezone('America/Sao_Paulo');

// Reduz fotos antigas que ficaram pesadas (as novas já são reduzidas ao enviar).
Schedule::command('fotos:reduzir')->dailyAt('03:30')->timezone('America/Sao_Paulo');
