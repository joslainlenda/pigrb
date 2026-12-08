<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Journal d'audit en ajout seul.
 * - audit.evenement : chaîné par empreinte SHA-256, partitionné par année.
 * - audit.connexion : chaque tentative de connexion.
 * Un déclencheur refuse toute modification ou suppression.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE audit.evenement (
                id bigserial NOT NULL,
                horodatage timestamptz NOT NULL,
                compte_id bigint NULL,
                action varchar(100) NOT NULL,
                objet_type varchar(60) NOT NULL,
                objet_uuid uuid NULL,
                avant jsonb NULL,
                apres jsonb NULL,
                ip varchar(45) NULL,
                empreinte_precedente char(64) NOT NULL,
                empreinte char(64) NOT NULL,
                PRIMARY KEY (id, horodatage)
            ) PARTITION BY RANGE (horodatage);

            CREATE TABLE audit.evenement_2026 PARTITION OF audit.evenement FOR VALUES FROM ('2026-01-01') TO ('2027-01-01');
            CREATE TABLE audit.evenement_2027 PARTITION OF audit.evenement FOR VALUES FROM ('2027-01-01') TO ('2028-01-01');
            CREATE TABLE audit.evenement_defaut PARTITION OF audit.evenement DEFAULT;

            CREATE INDEX evenement_objet ON audit.evenement (objet_type, objet_uuid);
            CREATE INDEX evenement_compte ON audit.evenement (compte_id, horodatage);

            CREATE TABLE audit.connexion (
                id bigserial PRIMARY KEY,
                horodatage timestamptz NOT NULL DEFAULT now(),
                compte_id bigint NULL,
                identifiant_saisi varchar(60) NOT NULL,
                resultat varchar(10) NOT NULL CHECK (resultat IN ('SUCCES', 'ECHEC', 'VERROUILLE')),
                ip varchar(45) NULL,
                navigateur varchar(255) NULL
            );

            CREATE INDEX connexion_compte ON audit.connexion (compte_id, horodatage DESC);

            CREATE OR REPLACE FUNCTION audit.refuser_modification() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Le journal d''audit est en ajout seul (% refusé sur %)', TG_OP, TG_TABLE_NAME;
            END;
            $$;

            CREATE TRIGGER evenement_ajout_seul BEFORE UPDATE OR DELETE ON audit.evenement
                FOR EACH ROW EXECUTE FUNCTION audit.refuser_modification();
            CREATE TRIGGER connexion_ajout_seul BEFORE UPDATE OR DELETE ON audit.connexion
                FOR EACH ROW EXECUTE FUNCTION audit.refuser_modification();

            -- Par instruction aussi : couvre TRUNCATE et les requêtes qui ne touchent aucune ligne.
            -- (Les déclencheurs par ligne, eux, sont recopiés sur chaque partition.)
            CREATE TRIGGER evenement_ajout_seul_instruction BEFORE UPDATE OR DELETE OR TRUNCATE ON audit.evenement
                FOR EACH STATEMENT EXECUTE FUNCTION audit.refuser_modification();
            CREATE TRIGGER connexion_ajout_seul_instruction BEFORE UPDATE OR DELETE OR TRUNCATE ON audit.connexion
                FOR EACH STATEMENT EXECUTE FUNCTION audit.refuser_modification();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS audit.connexion;
            DROP TABLE IF EXISTS audit.evenement;
            DROP FUNCTION IF EXISTS audit.refuser_modification();
        SQL);
    }
};
