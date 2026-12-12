<?php

use App\Modules\Noyau\Http\Controllers\AgentController;
use App\Modules\Noyau\Http\Controllers\AgentDossierController;
use App\Modules\Noyau\Http\Controllers\AttributionController;
use App\Modules\Noyau\Http\Controllers\AuditController;
use App\Modules\Noyau\Http\Controllers\AuthController;
use App\Modules\Noyau\Http\Controllers\CompteController;
use App\Modules\Noyau\Http\Controllers\DemandeController;
use App\Modules\Noyau\Http\Controllers\DocumentController;
use App\Modules\Noyau\Http\Controllers\NotificationController;
use App\Modules\Noyau\Http\Controllers\PublicController;
use App\Modules\Noyau\Http\Controllers\ReferentielController;
use App\Modules\Noyau\Http\Controllers\RoleController;
use App\Modules\Noyau\Http\Controllers\StatistiqueController;
use App\Modules\Noyau\Http\Controllers\StructureController;
use App\Modules\Noyau\Referentiels;
use Illuminate\Support\Facades\Route;

/*
 * Routes du noyau (préfixe /api/v1/noyau). Chaque route protégée porte la permission
 * indiquée par « x-permission » dans contrats/noyau.openapi.yaml.
 */

// Formulaire public d'enregistrement, sans authentification.
Route::middleware('throttle:noyau-public')->prefix('public')->name('public.')->group(function () {
    Route::get('referentiels', [PublicController::class, 'referentiels'])->name('referentiels');
    Route::get('defi', [PublicController::class, 'defi'])->name('defi');
    Route::post('demandes', [PublicController::class, 'soumettre'])->name('demandes.soumettre');
    Route::post('demandes/suivi', [PublicController::class, 'suivi'])->middleware('throttle:noyau-suivi')->name('demandes.suivi');
    Route::put('demandes/complement', [PublicController::class, 'complement'])->name('demandes.complement');
});

// Lien signé (5 minutes) vers une photo ou une pièce déclarée saine : la signature tient lieu de session.
Route::get('documents/{uuid}/fichier', [DocumentController::class, 'fichier'])
    ->whereUuid('uuid')->middleware('signed:relative')->name('documents.fichier');

// Sans authentification.
Route::middleware('throttle:noyau-auth')->group(function () {
    Route::post('auth/connexion', [AuthController::class, 'connexion'])->name('auth.connexion');
    Route::post('auth/activation', [AuthController::class, 'activation'])->name('auth.activation');
});

Route::middleware(['auth:sanctum', 'compte.actif'])->group(function () {
    Route::post('auth/deconnexion', [AuthController::class, 'deconnexion'])->name('auth.deconnexion');
    Route::get('auth/moi', [AuthController::class, 'moi'])->name('auth.moi');
    Route::get('auth/moi/photo', [AuthController::class, 'maPhoto'])->name('auth.moi.photo');
    Route::put('auth/mot-de-passe', [AuthController::class, 'motDePasse'])->name('auth.mot-de-passe');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::put('notifications/lues', [NotificationController::class, 'toutesLues'])->name('notifications.lues');
    Route::put('notifications/{uuid}/lue', [NotificationController::class, 'lue'])->whereUuid('uuid')->name('notifications.lue');

    Route::get('referentiels/{table}', [ReferentielController::class, 'index'])
        ->whereIn('table', Referentiels::TABLES)
        ->name('referentiels.index');

    Route::get('structures', [StructureController::class, 'index'])->name('structures.index');
    Route::get('statistiques', [StatistiqueController::class, 'index'])->name('statistiques.index');

    Route::middleware('permission:noyau.demande.consulter')->group(function () {
        Route::get('demandes', [DemandeController::class, 'index'])->name('demandes.index');
        Route::get('demandes/{uuid}', [DemandeController::class, 'show'])->whereUuid('uuid')->name('demandes.show');
        Route::get('demandes/{uuid}/historique', [DemandeController::class, 'historique'])->whereUuid('uuid')->name('demandes.historique');
    });
    Route::middleware('permission:noyau.demande.traiter')->group(function () {
        Route::patch('demandes/{uuid}', [DemandeController::class, 'update'])->whereUuid('uuid')->name('demandes.update');
        Route::get('demandes/{uuid}/doublons', [DemandeController::class, 'doublons'])->whereUuid('uuid')->name('demandes.doublons');
    });
    Route::post('demandes/{uuid}/transitions', [DemandeController::class, 'transition'])
        ->whereUuid('uuid')->middleware('permission:noyau.demande.traiter|noyau.demande.decider')->name('demandes.transitions');
    Route::get('documents/{uuid}/lien', [DocumentController::class, 'lien'])
        ->whereUuid('uuid')->middleware('permission:noyau.demande.consulter|noyau.agent.consulter')->name('documents.lien');

    Route::get('agents/export', [AgentController::class, 'export'])->middleware('permission:noyau.agent.exporter')->name('agents.export');
    Route::middleware('permission:noyau.agent.consulter')->group(function () {
        Route::get('agents', [AgentController::class, 'index'])->name('agents.index');
        Route::get('agents/{uuid}', [AgentController::class, 'show'])->whereUuid('uuid')->name('agents.show');
        Route::get('agents/{uuid}/affectations', [AgentDossierController::class, 'affectations'])->whereUuid('uuid')->name('agents.affectations');
        Route::get('agents/{uuid}/transferts', [AgentDossierController::class, 'transferts'])->whereUuid('uuid')->name('agents.transferts');
    });
    Route::middleware('permission:noyau.agent.gerer')->group(function () {
        Route::post('agents', [AgentController::class, 'store'])->name('agents.store');
        Route::patch('agents/{uuid}', [AgentController::class, 'update'])->whereUuid('uuid')->name('agents.update');
        Route::put('agents/{uuid}/statut', [AgentController::class, 'statut'])->whereUuid('uuid')->name('agents.statut');
        Route::post('agents/{uuid}/photo', [AgentController::class, 'photo'])->whereUuid('uuid')->name('agents.photo.post');
        Route::put('agents/{uuid}/photo', [AgentController::class, 'photo'])->whereUuid('uuid')->name('agents.photo');
        Route::post('agents/{uuid}/affectations', [AgentDossierController::class, 'affecter'])->whereUuid('uuid')->name('agents.affecter');
        Route::post('agents/{uuid}/transferts', [AgentDossierController::class, 'ajouterTransfert'])->whereUuid('uuid')->name('agents.transferts.ajouter');
    });
    Route::middleware('permission:noyau.agent.consulter_sensible')->group(function () {
        Route::get('agents/{uuid}/famille', [AgentDossierController::class, 'famille'])->whereUuid('uuid')->name('agents.famille');
        Route::get('agents/{uuid}/remuneration', [AgentDossierController::class, 'remuneration'])->whereUuid('uuid')->name('agents.remuneration');
        Route::get('agents/{uuid}/comptes-bancaires', [AgentDossierController::class, 'comptesBancaires'])->whereUuid('uuid')->name('agents.comptes-bancaires');
        Route::get('agents/{uuid}/comptes-bancaires/{compte_uuid}', [AgentDossierController::class, 'compteBancaire'])
            ->whereUuid(['uuid', 'compte_uuid'])->name('agents.compte-bancaire');
    });
    Route::middleware('permission:noyau.agent.gerer_sensible')->group(function () {
        Route::put('agents/{uuid}/famille', [AgentDossierController::class, 'remplacerFamille'])->whereUuid('uuid')->name('agents.famille.remplacer');
        Route::put('agents/{uuid}/remuneration', [AgentDossierController::class, 'majRemuneration'])->whereUuid('uuid')->name('agents.remuneration.maj');
        Route::post('agents/{uuid}/comptes-bancaires', [AgentDossierController::class, 'ajouterCompte'])->whereUuid('uuid')->name('agents.comptes-bancaires.ajouter');
        Route::patch('agents/{uuid}/comptes-bancaires/{compte_uuid}', [AgentDossierController::class, 'modifierCompte'])
            ->whereUuid(['uuid', 'compte_uuid'])->name('agents.compte-bancaire.modifier');
    });

    Route::middleware('permission:noyau.compte.consulter')->group(function () {
        Route::get('comptes', [CompteController::class, 'index'])->name('comptes.index');
        Route::get('comptes/{uuid}', [CompteController::class, 'show'])->whereUuid('uuid')->name('comptes.show');
        Route::get('comptes/{uuid}/attributions', [AttributionController::class, 'index'])->whereUuid('uuid')->name('attributions.index');
        Route::get('comptes/{uuid}/connexions', [CompteController::class, 'connexions'])->whereUuid('uuid')->name('comptes.connexions');
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::get('permissions', [RoleController::class, 'permissions'])->name('permissions.index');
    });

    Route::middleware('permission:noyau.compte.gerer')->group(function () {
        Route::post('comptes', [CompteController::class, 'store'])->name('comptes.store');
        Route::post('comptes/{uuid}/actions', [CompteController::class, 'action'])->whereUuid('uuid')->name('comptes.actions');
    });

    Route::middleware('permission:noyau.role.attribuer')->group(function () {
        Route::post('comptes/{uuid}/attributions', [AttributionController::class, 'store'])->whereUuid('uuid')->name('attributions.store');
        Route::put('attributions/{uuid}/fin', [AttributionController::class, 'fin'])->whereUuid('uuid')->name('attributions.fin');
    });

    Route::middleware('permission:noyau.audit.consulter')->group(function () {
        Route::get('audit/evenements', [AuditController::class, 'evenements'])->name('audit.evenements');
        Route::get('audit/integrite', [AuditController::class, 'integrite'])->name('audit.integrite');
    });
});
