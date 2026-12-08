<?php

/*
 * Messages de validation en français (règles utilisées par l'API).
 * Une règle absente d'ici retombe sur le message anglais du framework : l'ajouter au besoin.
 */
return [
    'accepted' => 'Le champ :attribute doit être accepté.',
    'after' => 'Le champ :attribute doit être une date postérieure au :date.',
    'after_or_equal' => 'Le champ :attribute doit être une date postérieure ou égale à :date.',
    'array' => 'Le champ :attribute doit être une liste.',
    'before' => 'Le champ :attribute doit être une date antérieure au :date.',
    'before_or_equal' => 'Le champ :attribute ne peut pas être une date future.',
    'boolean' => 'Le champ :attribute doit être vrai ou faux.',
    'date' => 'Le champ :attribute n\'est pas une date valide.',
    'date_format' => 'Le champ :attribute doit respecter le format :format.',
    'distinct' => 'Le champ :attribute est en double.',
    'different' => 'Les champs :attribute et :other doivent être différents.',
    'email' => 'Le champ :attribute doit être une adresse électronique valide.',
    'enum' => 'La valeur du champ :attribute est invalide.',
    'exists' => 'La valeur du champ :attribute est inconnue.',
    'in' => 'La valeur du champ :attribute est invalide.',
    'integer' => 'Le champ :attribute doit être un nombre entier.',
    'file' => 'Le champ :attribute doit être un fichier.',
    'mimes' => 'Le fichier :attribute doit être de type :values.',
    'max' => [
        'file' => 'Le fichier :attribute ne peut pas dépasser :max Ko.',
        'array' => 'Le champ :attribute ne peut pas contenir plus de :max éléments.',
        'numeric' => 'Le champ :attribute ne peut pas dépasser :max.',
        'string' => 'Le champ :attribute ne peut pas dépasser :max caractères.',
    ],
    'min' => [
        'array' => 'Le champ :attribute doit contenir au moins :min éléments.',
        'numeric' => 'Le champ :attribute doit valoir au moins :min.',
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'present' => 'Le champ :attribute doit être présent.',
    'password' => [
        'letters' => 'Le champ :attribute doit contenir au moins une lettre.',
        'mixed' => 'Le champ :attribute doit contenir au moins une majuscule et une minuscule.',
        'numbers' => 'Le champ :attribute doit contenir au moins un chiffre.',
        'symbols' => 'Le champ :attribute doit contenir au moins un symbole.',
        'uncompromised' => 'Ce :attribute figure dans une fuite de données connue : choisissez-en un autre.',
    ],
    'regex' => 'Le format du champ :attribute est invalide.',
    'required' => 'Le champ :attribute est obligatoire.',
    'required_if_accepted' => 'Le champ :attribute est obligatoire quand :other est coché.',
    'string' => 'Le champ :attribute doit être une chaîne de caractères.',
    'uuid' => 'Le champ :attribute doit être un identifiant UUID valide.',

    'attributes' => [
        'identifiant' => 'identifiant',
        'mot_de_passe' => 'mot de passe',
        'mot_de_passe_actuel' => 'mot de passe actuel',
        'nouveau_mot_de_passe' => 'nouveau mot de passe',
        'date_debut' => 'date de début',
        'date_fin' => 'date de fin',
        'role_code' => 'rôle',
        'perimetre_uuid' => 'périmètre',
        'agent_uuid' => 'agent',
        'par_page' => 'nombre par page',
        'photo' => 'photo',
    ],
];
