<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Tâches planifiées du noyau (heures de Kinshasa).
 * L'analyse antivirus passe toutes les 5 minutes ; les délais des demandes et les alertes PIGRB une fois par jour.
 */
Schedule::command('noyau:analyser-documents')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('noyau:echeances-demandes')->dailyAt('06:00')->timezone('Africa/Kinshasa')->withoutOverlapping();
Schedule::command('pigrb:controler-alertes')->dailyAt('06:30')->timezone('Africa/Kinshasa')->withoutOverlapping();
