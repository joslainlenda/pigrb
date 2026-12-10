<?php

use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\EvenementAudit;

/*
 * Commande d'amorçage pigrb:role (comptes FICTIFS).
 */

it('attribue un rôle PIGRB à l\'administrateur général et le journalise', function () {
    $admin = compteAvecRole('ADMIN_GENERAL');

    $this->artisan('pigrb:role', ['compte' => $admin->identifiant, 'role' => 'pigrb_superviseur'])
        ->expectsOutputToContain('PIGRB_SUPERVISEUR attribué')
        ->assertSuccessful();

    expect(AttributionRole::query()->where('compte_id', $admin->id)->whereHas('role', fn ($q) => $q->where('code', 'PIGRB_SUPERVISEUR'))->exists())->toBeTrue()
        ->and(EvenementAudit::query()->where('action', 'pigrb.role.amorcage')->exists())->toBeTrue();

    $this->actingAs($admin)->getJson('/api/v1/pigrb/fiches')->assertOk();
});

it('refuse les rôles du noyau, les doublons et le cumul avec Auditeur', function () {
    $admin = compteAvecRole('ADMIN_GENERAL');
    $auditeur = compteAvecRole('AUDITEUR');

    $this->artisan('pigrb:role', ['compte' => $admin->identifiant, 'role' => 'ADMIN_GENERAL'])->assertFailed();
    $this->artisan('pigrb:role', ['compte' => $auditeur->identifiant, 'role' => 'PIGRB_LECTEUR'])
        ->expectsOutputToContain('Auditeur')->assertFailed();

    $this->artisan('pigrb:role', ['compte' => $admin->identifiant, 'role' => 'PIGRB_ADMIN'])->assertSuccessful();
    $this->artisan('pigrb:role', ['compte' => $admin->identifiant, 'role' => 'PIGRB_ADMIN'])
        ->expectsOutputToContain('déjà attribué')->assertFailed();
    $this->artisan('pigrb:role', ['compte' => 'inconnu', 'role' => 'PIGRB_ADMIN'])->assertFailed();
});

it('n\'est plus admise en production une fois un rôle PIGRB attribué', function () {
    $premier = compteAvecRole('ADMIN_GENERAL');
    $second = compteAvecRole('GEST_AGENTS');
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('pigrb:role', ['compte' => $premier->identifiant, 'role' => 'PIGRB_ADMIN'])->assertSuccessful();
    $this->artisan('pigrb:role', ['compte' => $second->identifiant, 'role' => 'PIGRB_LECTEUR'])
        ->expectsOutputToContain('écran des comptes')->assertFailed();
});
