<?php

it('expose les 8 rôles système et leurs permissions', function () {
    $this->actingAs(compteAvecRole('GEST_UTILISATEURS'));

    $roles = collect($this->getJson('/api/v1/noyau/roles')->assertOk()->json())->keyBy('code');

    expect($roles->keys()->all())->toBe(['ADMIN_GENERAL', 'ADMIN_TECHNIQUE', 'ADMIN_FONCTIONNEL', 'GEST_AGENTS',
        'GEST_UTILISATEURS', 'DCS', 'CHEF_DIVISION', 'AUDITEUR'])
        ->and($roles['ADMIN_GENERAL']['permissions'])->toHaveCount(16)
        ->and($roles['AUDITEUR']['systeme'])->toBeTrue()
        ->and($roles['AUDITEUR']['module'])->toBe('NOYAU');
});

it('expose le catalogue des 16 permissions', function () {
    $this->actingAs(compteAvecRole('GEST_UTILISATEURS'));

    $permissions = collect($this->getJson('/api/v1/noyau/permissions')->assertOk()->json())->keyBy('code');

    expect($permissions)->toHaveCount(16)
        ->and($permissions['noyau.agent.consulter_sensible'])->toMatchArray(['module' => 'NOYAU', 'sensible' => true, 'limitee_au_perimetre' => true])
        ->and($permissions['noyau.audit.consulter']['limitee_au_perimetre'])->toBeFalse();
});
