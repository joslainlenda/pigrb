<?php

use App\Modules\Pigrb\Http\Controllers\AlerteController;
use App\Modules\Pigrb\Http\Controllers\CartographieController;
use App\Modules\Pigrb\Http\Controllers\DonneeController;
use App\Modules\Pigrb\Http\Controllers\DrbController;
use App\Modules\Pigrb\Http\Controllers\EvaluationController;
use App\Modules\Pigrb\Http\Controllers\FicheRisqueController;
use App\Modules\Pigrb\Http\Controllers\MesureController;
use App\Modules\Pigrb\Http\Controllers\MethodeController;
use App\Modules\Pigrb\Http\Controllers\NomenclatureController;
use App\Modules\Pigrb\Http\Controllers\PassifController;
use App\Modules\Pigrb\Http\Controllers\SimulationController;
use App\Modules\Pigrb\Http\Controllers\TableauDeBordController;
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
        Route::get('mesures', [MesureController::class, 'index'])->name('mesures');
        Route::post('mesures', [MesureController::class, 'store'])->middleware('permission:pigrb.mesure.gerer')->name('mesures.creer');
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
    // Étape 5c : mesures d'atténuation et leur suivi.
    Route::prefix('mesures/{uuid}')->whereUuid('uuid')->name('mesures.')->group(function () {
        Route::get('', [MesureController::class, 'show'])->name('show');
        Route::patch('', [MesureController::class, 'update'])->middleware('permission:pigrb.mesure.gerer')->name('update');
        Route::post('suivis', [MesureController::class, 'suivre'])->middleware('permission:pigrb.mesure.gerer')->name('suivis');
        Route::post('justificatifs', [MesureController::class, 'ajouterJustificatif'])->middleware('permission:pigrb.mesure.gerer')->name('justificatifs.ajouter');
        Route::delete('justificatifs/{justificatif}', [MesureController::class, 'retirerJustificatif'])->whereUuid('justificatif')
            ->middleware('permission:pigrb.mesure.gerer')->name('justificatifs.retirer');
        Route::get('justificatifs/{justificatif}/lien', [MesureController::class, 'lienJustificatif'])->whereUuid('justificatif')->name('justificatifs.lien');
    });
    Route::get('methodes', [MethodeController::class, 'index'])->name('methodes.index');
    Route::post('methodes', [MethodeController::class, 'store'])->middleware('permission:pigrb.methode.gerer')->name('methodes.store');
    // Écrans d'analyse et de pilotage : pas pour l'agent de saisie, limité au registre (12/12/2026).
    Route::middleware('permission:pigrb.analyse.consulter')->group(function () {
        Route::get('cartographie', CartographieController::class)->name('cartographie');
        // Étape 5d : alertes et règles d'alerte.
        Route::get('alertes', [AlerteController::class, 'index'])->name('alertes.index');
        Route::post('alertes/controle', [AlerteController::class, 'controler'])->middleware('permission:pigrb.alerte.parametrer')->name('alertes.controle');
        Route::get('alertes/{uuid}', [AlerteController::class, 'show'])->whereUuid('uuid')->name('alertes.show');
        Route::post('alertes/{uuid}/transitions', [AlerteController::class, 'transition'])->whereUuid('uuid')
            ->middleware('permission:pigrb.alerte.traiter')->name('alertes.transitions');
        Route::get('regles-alerte', [AlerteController::class, 'regles'])->name('regles-alerte.index');
        Route::patch('regles-alerte/{uuid}', [AlerteController::class, 'modifierRegle'])->whereUuid('uuid')
            ->middleware('permission:pigrb.alerte.parametrer')->name('regles-alerte.update');
        // Étape 5e : données économiques.
        Route::get('donnees/catalogue', [DonneeController::class, 'catalogue'])->name('donnees.catalogue');
        Route::get('donnees', [DonneeController::class, 'tableau'])->name('donnees.tableau');
        Route::get('donnees/{variable}/{periode}', [DonneeController::class, 'cellule'])->name('donnees.cellule');
        Route::put('donnees/{variable}/{periode}/arbitrage', [DonneeController::class, 'arbitrer'])
            ->middleware('permission:pigrb.donnee.valider')->name('donnees.arbitrer');
        Route::get('indicateurs', [DonneeController::class, 'indicateurs'])->name('indicateurs');
        Route::get('jeux-donnees', [DonneeController::class, 'index'])->name('jeux-donnees.index');
        Route::post('jeux-donnees', [DonneeController::class, 'store'])->middleware('permission:pigrb.donnee.saisir')->name('jeux-donnees.store');
        Route::prefix('jeux-donnees/{uuid}')->whereUuid('uuid')->name('jeux-donnees.')->group(function () {
            Route::get('', [DonneeController::class, 'show'])->name('show');
            Route::patch('', [DonneeController::class, 'update'])->middleware('permission:pigrb.donnee.saisir')->name('update');
            Route::delete('', [DonneeController::class, 'destroy'])->middleware('permission:pigrb.donnee.saisir')->name('destroy');
            Route::post('import', [DonneeController::class, 'importer'])->middleware('permission:pigrb.donnee.saisir')->name('import');
            Route::post('transitions', [DonneeController::class, 'transition'])
                ->middleware('permission:pigrb.donnee.saisir|pigrb.donnee.valider')->name('transitions');
        });
        // Étape 5f : modèles de transmission, simulations et tests de résistance.
        Route::get('simulations/catalogue', [SimulationController::class, 'catalogue'])->name('simulations.catalogue');
        Route::get('modeles-simulation', [SimulationController::class, 'modeles'])->name('modeles-simulation.index');
        Route::post('modeles-simulation', [SimulationController::class, 'creerModele'])->middleware('permission:pigrb.methode.gerer')->name('modeles-simulation.store');
        Route::get('modeles-simulation/{uuid}', [SimulationController::class, 'modele'])->whereUuid('uuid')->name('modeles-simulation.show');
        Route::patch('modeles-simulation/{uuid}', [SimulationController::class, 'modifierModele'])->whereUuid('uuid')
            ->middleware('permission:pigrb.methode.gerer')->name('modeles-simulation.update');
        Route::get('simulations', [SimulationController::class, 'index'])->name('simulations.index');
        Route::post('simulations', [SimulationController::class, 'store'])->middleware('permission:pigrb.simulation.executer')->name('simulations.store');
        Route::prefix('simulations/{uuid}')->whereUuid('uuid')->name('simulations.')->group(function () {
            Route::get('', [SimulationController::class, 'show'])->name('show');
            Route::patch('', [SimulationController::class, 'update'])->middleware('permission:pigrb.simulation.executer')->name('update');
            Route::delete('', [SimulationController::class, 'destroy'])->middleware('permission:pigrb.simulation.executer')->name('destroy');
            Route::post('executions', [SimulationController::class, 'executer'])->middleware('permission:pigrb.simulation.executer')->name('executions');
            Route::post('transitions', [SimulationController::class, 'transition'])
                ->middleware('permission:pigrb.simulation.executer|pigrb.simulation.valider')->name('transitions');
            Route::get('versions/{numero}', [SimulationController::class, 'version'])->whereNumber('numero')->name('versions.show');
        });
        // Étape 5g : passifs éventuels.
        Route::get('passifs/catalogue', [PassifController::class, 'catalogue'])->name('passifs.catalogue');
        Route::get('passifs/synthese', [PassifController::class, 'synthese'])->name('passifs.synthese');
        Route::get('passifs', [PassifController::class, 'index'])->name('passifs.index');
        Route::post('passifs', [PassifController::class, 'store'])->middleware('permission:pigrb.passif.gerer')->name('passifs.store');
        Route::get('passifs/{uuid}', [PassifController::class, 'show'])->whereUuid('uuid')->name('passifs.show');
        Route::patch('passifs/{uuid}', [PassifController::class, 'update'])->whereUuid('uuid')->middleware('permission:pigrb.passif.gerer')->name('passifs.update');
        Route::post('passifs/{uuid}/transitions', [PassifController::class, 'transition'])->whereUuid('uuid')
            ->middleware('permission:pigrb.passif.gerer')->name('passifs.transitions');
        // Étape 5h : tableau de bord et déclaration sur les risques budgétaires (DRB).
        Route::get('tableau-de-bord', TableauDeBordController::class)->name('tableau-de-bord');
        Route::get('drb/criteres', [DrbController::class, 'criteres'])->name('drb.criteres');
        Route::patch('drb/criteres/{code}', [DrbController::class, 'reglerCritere'])->where('code', '[A-Z0-9_]{1,30}')
            ->middleware('permission:pigrb.methode.gerer')->name('drb.criteres.update');
        Route::get('drb', [DrbController::class, 'index'])->name('drb.index');
        Route::post('drb', [DrbController::class, 'store'])->middleware('permission:pigrb.drb.preparer')->name('drb.store');
        Route::prefix('drb/{uuid}')->whereUuid('uuid')->name('drb.')->group(function (): void {
            Route::get('/', [DrbController::class, 'show'])->name('show');
            Route::patch('/', [DrbController::class, 'update'])->middleware('permission:pigrb.drb.preparer')->name('update');
            Route::delete('/', [DrbController::class, 'destroy'])->middleware('permission:pigrb.drb.preparer')->name('destroy');
            Route::post('selection', [DrbController::class, 'selection'])->middleware('permission:pigrb.drb.preparer')->name('selection');
            Route::post('productions', [DrbController::class, 'produire'])->middleware('permission:pigrb.drb.preparer')->name('productions');
            Route::post('transitions', [DrbController::class, 'transition'])
                ->middleware('permission:pigrb.drb.preparer|pigrb.drb.valider')->name('transitions');
        });
    });
});
