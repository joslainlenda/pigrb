<?php

use App\Modules\Pigrb\Http\Controllers\CartographieController;
use App\Modules\Pigrb\Http\Controllers\EvaluationController;
use App\Modules\Pigrb\Http\Controllers\FicheRisqueController;
use App\Modules\Pigrb\Http\Controllers\MethodeController;
use App\Modules\Pigrb\Http\Controllers\NomenclatureController;
use Illuminate\Support\Facades\Route;

/*
 * Routes du module PIGRB (préfixe /api/v1/pigrb). Chaque route porte la permission indiquée
 * par « x-permission » dans contrats/pigrb.openapi.yaml ; l'auteur et la séparation
 * des fonctions sont contrôlés dans Registre\CycleFiche (le registre est commun à toute la DEAMB).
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
        Route::get('evaluations', [EvaluationController::class, 'index'])->name('evaluations');
        Route::post('evaluations', [EvaluationController::class, 'store'])->middleware('permission:pigrb.risque.evaluer')->name('evaluations.creer');
    });

    // Étape 5b : évaluations, méthode et cartographie.
    Route::post('evaluations/apercu', [EvaluationController::class, 'apercu'])->middleware('permission:pigrb.risque.evaluer')->name('evaluations.apercu');
    Route::prefix('evaluations/{uuid}')->whereUuid('uuid')->name('evaluations.')->group(function () {
        Route::get('', [EvaluationController::class, 'show'])->name('show');
        Route::patch('', [EvaluationController::class, 'update'])->middleware('permission:pigrb.risque.evaluer')->name('update');
        Route::post('transitions', [EvaluationController::class, 'transition'])
            ->middleware('permission:pigrb.risque.evaluer|pigrb.risque.valider')->name('transitions');
        Route::get('historique', [EvaluationController::class, 'historique'])->name('historique');
    });
    Route::get('methodes', [MethodeController::class, 'index'])->name('methodes.index');
    Route::post('methodes', [MethodeController::class, 'store'])->middleware('permission:pigrb.methode.gerer')->name('methodes.store');
    Route::get('cartographie', CartographieController::class)->name('cartographie');
});
