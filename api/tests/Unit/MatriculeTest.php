<?php

use App\Modules\Noyau\Support\Matricule;

it('normalise une saisie de 6 ou 7 chiffres, avec ou sans espaces', function (string $saisie, ?string $attendu) {
    expect(Matricule::normaliser($saisie))->toBe($attendu);
})->with([
    ['1 234 567', '1234567'],
    ['123 456', '123456'],
    ['1234567', '1234567'],
    ['12345', null],
    ['12345678', null],
    ['N.U', null],
    ['12A456', null],
]);

it('restitue le format officiel', function () {
    expect(Matricule::formater('1234567'))->toBe('1 234 567')
        ->and(Matricule::formater('123456'))->toBe('123 456')
        ->and(Matricule::formater(null))->toBeNull();
});

it('construit l\'identifiant de connexion', function () {
    expect(Matricule::identifiant('1234567', 42))->toBe('1234567')
        ->and(Matricule::identifiant(null, 42))->toBe('NU-000042')
        ->and(Matricule::normaliserIdentifiant(' nu-000042 '))->toBe('NU-000042');
});
