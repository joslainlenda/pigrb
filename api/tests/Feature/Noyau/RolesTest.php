<?php

it('expose les rôles système du noyau et du module PIGRB, avec leurs permissions', function () {
    $this->actingAs(compteAvecRole('GEST_UTILISATEURS'));

    $roles = collect($this->getJson('/api/v1/noyau/roles')->assertOk()->json())->keyBy('code');

    expect($roles->keys()->all())->toBe(['ADMIN_GENERAL', 'ADMIN_TECHNIQUE', 'ADMIN_FONCTIONNEL', 'GEST_AGENTS',
        'GEST_UTILISATEURS', 'DCS', 'CHEF_DIVISION', 'AUDITEUR',
        'PIGRB_LECTEUR', 'PIGRB_SAISIE', 'PIGRB_ANALYSTE', 'PIGRB_SUPERVISEUR', 'PIGRB_ADMIN'])
        ->and($roles['ADMIN_GENERAL']['permissions'])->toHaveCount(16)
        ->and($roles['PIGRB_SUPERVISEUR']['module'])->toBe('PIGRB')
        ->and($roles['AUDITEUR']['systeme'])->toBeTrue()
        ->and($roles['AUDITEUR']['module'])->toBe('NOYAU');
});

it('expose le catalogue des 16 permissions du noyau et des 19 du module PIGRB', function () {
    $this->actingAs(compteAvecRole('GEST_UTILISATEURS'));

    $permissions = collect($this->getJson('/api/v1/noyau/permissions')->assertOk()->json())->keyBy('code');

    expect($permissions)->toHaveCount(35)
        ->and($permissions->where('module', 'NOYAU'))->toHaveCount(16)
        ->and($permissions['pigrb.risque.valider']['module'])->toBe('PIGRB')
        ->and($permissions['noyau.agent.consulter_sensible'])->toMatchArray(['module' => 'NOYAU', 'sensible' => true, 'limitee_au_perimetre' => true])
        ->and($permissions['noyau.audit.consulter']['limitee_au_perimetre'])->toBeFalse();
});
