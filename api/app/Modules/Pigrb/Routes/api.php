<?php

use App\Modules\Pigrb\Http\Controllers\FicheRisqueController;
use App\Modules\Pigrb\Http\Controllers\NomenclatureController;
use Illuminate\Support\Facades\Route;

/*
 * Routes du module PIGRB (préfixe /api/v1/pigrb). Chaque route porte la permission indiquée
 * par « x-permission » dans contrats/pigrb.openapi.yaml ; le périmètre, l'auteur et la
 * séparation des fonctions sont contrôlés dans Registre\CycleFiche.
 */
Route::middleware(['auth:sanctum', 'compte.actif', 'permission:pigrb.risque.consulter'])->group(function () {
    Route::get('nomenclature', [NomenclatureController::class, 'index'])->name('nomenclature');

    Route::get('fiches', [FicheRisqueController::class, 'index'])->name('fiches.index');
    Route::post('fiches', [FicheRisqueController::class, 'store'])->middleware('permission:pigrb.risque.saisir')->name('fiches.store');
    Route::prefix('fiches/{uuid}')->whereUuid('uuid')->name('fiches.')->group(function () {
        Route::get('', [FicheRisqueController::class, 'show'])->name('show');
        Route::patch('', [FicheRisqueController::class, 'update'])->middleware('permission:pigrb.risque.saisir')->name('update');
        Route::post('transitions', [FicheRisqueController::class, 'transition'])
            ->middleware('permission:pigrb.risque.saisir|pigrb.risque.valider_technique|pigrb.risque.valider|pigrb.risque.cloturer')
            ->name('transitions');
        Route::get('historique', [FicheRisqueController::class, 'historique'])->name('historique');
        Route::get('commentaires', [FicheRisqueController::class, 'commentaires'])->name('commentaires');
        Route::post('commentaires', [FicheRisqueController::class, 'commenter'])->name('commenter');
        Route::get('sources', [FicheRisqueController::class, 'sources'])->name('sources');
        Route::post('sources', [FicheRisqueController::class, 'ajouterSource'])->middleware('permission:pigrb.risque.saisir')->name('sources.ajouter');
        Route::delete('sources/{source}', [FicheRisqueController::class, 'retirerSource'])->whereUuid('source')
            ->middleware('permission:pigrb.risque.saisir')->name('sources.retirer');
        Route::get('sources/{source}/lien', [FicheRisqueController::class, 'lienSource'])->whereUuid('source')->name('sources.lien');
    });
});
