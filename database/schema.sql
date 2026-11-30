-- =====================================================================
--  BNA Assurances — schéma de la base de données (PostgreSQL)
--  Les noms de tables et de colonnes reprennent le modèle relationnel
--  décrit au chapitre 4 du rapport de stage.
-- =====================================================================

CREATE SCHEMA IF NOT EXISTS bna_php;
SET search_path TO bna_php;

DROP TABLE IF EXISTS journal_audit        CASCADE;
DROP TABLE IF EXISTS document             CASCADE;
DROP TABLE IF EXISTS paiement             CASCADE;
DROP TABLE IF EXISTS echeance             CASCADE;
DROP TABLE IF EXISTS sinistre             CASCADE;
DROP TABLE IF EXISTS contrat              CASCADE;
DROP TABLE IF EXISTS vehicule             CASCADE;
DROP TABLE IF EXISTS client               CASCADE;
DROP TABLE IF EXISTS champ_formulaire     CASCADE;
DROP TABLE IF EXISTS jeton_reinitialisation CASCADE;
DROP TABLE IF EXISTS jeton_memorisation   CASCADE;
DROP TABLE IF EXISTS utilisateur          CASCADE;

-- ---------------------------------------------------------------------
-- Utilisateurs de l'application (agents et responsables)
-- ---------------------------------------------------------------------
CREATE TABLE utilisateur (
    id              VARCHAR(32) PRIMARY KEY,
    nom             VARCHAR(120) NOT NULL,
    email           VARCHAR(160) NOT NULL UNIQUE,
    nom_utilisateur VARCHAR(60)  NOT NULL UNIQUE,
    mot_de_passe    VARCHAR(255) NOT NULL,
    role            VARCHAR(10)  NOT NULL DEFAULT 'AGENT'
                    CHECK (role IN ('AGENT', 'MANAGER')),
    image           VARCHAR(255),
    bio             TEXT,
    telephone       VARCHAR(30),
    cree_le         TIMESTAMPTZ NOT NULL DEFAULT now(),
    maj_le          TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- Jeton « se souvenir de moi » : seul le hachage est conservé.
CREATE TABLE jeton_memorisation (
    id             VARCHAR(32) PRIMARY KEY,
    utilisateur_id VARCHAR(32) NOT NULL REFERENCES utilisateur(id) ON DELETE CASCADE,
    jeton_hash     VARCHAR(255) NOT NULL,
    expire_le      TIMESTAMPTZ NOT NULL,
    cree_le        TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_memo_utilisateur ON jeton_memorisation(utilisateur_id);

-- Jeton de réinitialisation du mot de passe, valable une heure et à usage unique.
CREATE TABLE jeton_reinitialisation (
    id         VARCHAR(32) PRIMARY KEY,
    email      VARCHAR(160) NOT NULL,
    jeton_hash VARCHAR(255) NOT NULL,
    expire_le  TIMESTAMPTZ NOT NULL,
    utilise    BOOLEAN NOT NULL DEFAULT FALSE,
    cree_le    TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_reinit_email ON jeton_reinitialisation(email);

-- ---------------------------------------------------------------------
-- Clients
-- ---------------------------------------------------------------------
CREATE TABLE client (
    id                   VARCHAR(32) PRIMARY KEY,
    prenom               VARCHAR(80)  NOT NULL,
    nom                  VARCHAR(80)  NOT NULL,
    cin                  VARCHAR(20)  NOT NULL UNIQUE,
    date_naissance       DATE,
    telephone            VARCHAR(30)  NOT NULL,
    telephone_secondaire VARCHAR(30),
    email                VARCHAR(160),
    adresse              VARCHAR(255),
    ville                VARCHAR(80),
    code_postal          VARCHAR(10),
    profession           VARCHAR(120),
    -- Remplace le score calculé lorsqu'il est renseigné.
    score_manuel         SMALLINT CHECK (score_manuel BETWEEN 0 AND 100),
    champs_personnalises JSONB,
    cree_par_id          VARCHAR(32) REFERENCES utilisateur(id) ON DELETE SET NULL,
    cree_le              TIMESTAMPTZ NOT NULL DEFAULT now(),
    maj_le               TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_client_nom       ON client(nom, prenom);
CREATE INDEX idx_client_telephone ON client(telephone);

-- ---------------------------------------------------------------------
-- Véhicules
-- ---------------------------------------------------------------------
CREATE TABLE vehicule (
    id                   VARCHAR(32) PRIMARY KEY,
    client_id            VARCHAR(32) NOT NULL REFERENCES client(id) ON DELETE RESTRICT,
    type_immatriculation VARCHAR(10) NOT NULL DEFAULT 'TU'
                         CHECK (type_immatriculation IN
                               ('TU','RS','MOTO','TRAC','PAT','CMD','CD','MD',
                                'MC','CC','REM','AA','ES','PE','IT','FOREIGN')),
    matricule            VARCHAR(40) NOT NULL UNIQUE,
    numero_carte_grise   VARCHAR(40),
    vin                  VARCHAR(40),
    numero_moteur        VARCHAR(40),
    marque               VARCHAR(60) NOT NULL,
    modele               VARCHAR(60),
    version              VARCHAR(60),
    annee_fabrication    SMALLINT NOT NULL,
    type_carburant       VARCHAR(10)
                         CHECK (type_carburant IN
                               ('ESSENCE','DIESEL','HYBRID','ELECTRIC','GPL','OTHER')),
    puissance            SMALLINT,
    couleur              VARCHAR(40),
    valeur_estimee       NUMERIC(12,3),
    champs_personnalises JSONB,
    cree_le              TIMESTAMPTZ NOT NULL DEFAULT now(),
    maj_le               TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_vehicule_client ON vehicule(client_id);

-- ---------------------------------------------------------------------
-- Contrats
-- ---------------------------------------------------------------------
CREATE TABLE contrat (
    id                    VARCHAR(32) PRIMARY KEY,
    numero_contrat        VARCHAR(40) NOT NULL UNIQUE,
    numero_police         VARCHAR(40),
    client_id             VARCHAR(32) NOT NULL REFERENCES client(id)   ON DELETE RESTRICT,
    vehicule_id           VARCHAR(32) NOT NULL REFERENCES vehicule(id) ON DELETE RESTRICT,
    compagnie             VARCHAR(120) DEFAULT 'BNA Assurances',
    produit               VARCHAR(120),
    type_assurance        VARCHAR(20)
                          CHECK (type_assurance IN
                                ('THIRD_PARTY','ALL_RISK','THEFT','FIRE','GLASS_BREAKAGE','OTHER')),
    garanties             TEXT,
    agent_assigne_id      VARCHAR(32) REFERENCES utilisateur(id) ON DELETE SET NULL,
    -- Quatre états conservés : brouillon, actif, expiré, résilié.
    statut                VARCHAR(12) NOT NULL DEFAULT 'DRAFT'
                          CHECK (statut IN ('DRAFT','ACTIVE','EXPIRED','TERMINATED')),
    date_debut            DATE,
    date_fin              DATE,
    prime_totale          NUMERIC(12,3),
    premier_versement     NUMERIC(12,3),
    solde_restant         NUMERIC(12,3),
    devise                VARCHAR(5) NOT NULL DEFAULT 'TND',
    periodicite           VARCHAR(20)
                          CHECK (periodicite IN
                                ('ONE_TIME','MONTHLY','EVERY_2_MONTHS','QUARTERLY',
                                 'EVERY_4_MONTHS','SEMI_ANNUAL','ANNUAL')),
    mode_paiement         VARCHAR(20)
                          CHECK (mode_paiement IN
                                ('CASH','CHECK','BANK_TRANSFER','CREDIT_CARD')),
    -- Résiliation anticipée : le montant est figé au moment de l'accord.
    date_resiliation      TIMESTAMPTZ,
    motif_resiliation     VARCHAR(255),
    montant_remboursement NUMERIC(12,3),
    notes_internes        TEXT,
    champs_personnalises  JSONB,
    cree_par_id           VARCHAR(32) REFERENCES utilisateur(id) ON DELETE SET NULL,
    cree_le               TIMESTAMPTZ NOT NULL DEFAULT now(),
    maj_le                TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_contrat_client   ON contrat(client_id);
CREATE INDEX idx_contrat_vehicule ON contrat(vehicule_id);
CREATE INDEX idx_contrat_statut   ON contrat(statut);

-- ---------------------------------------------------------------------
-- Échéancier
-- ---------------------------------------------------------------------
CREATE TABLE echeance (
    id               VARCHAR(32) PRIMARY KEY,
    contrat_id       VARCHAR(32) NOT NULL REFERENCES contrat(id) ON DELETE CASCADE,
    numero_echeance  SMALLINT NOT NULL,
    date_echeance    DATE NOT NULL,
    montant          NUMERIC(12,3) NOT NULL,
    statut           VARCHAR(12) NOT NULL DEFAULT 'PENDING'
                     CHECK (statut IN ('PENDING','PAID','OVERDUE','CANCELLED')),
    date_paiement    TIMESTAMPTZ,
    cree_le          TIMESTAMPTZ NOT NULL DEFAULT now(),
    maj_le           TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (contrat_id, numero_echeance)
);
CREATE INDEX idx_echeance_contrat ON echeance(contrat_id);
CREATE INDEX idx_echeance_statut  ON echeance(statut, date_echeance);

-- ---------------------------------------------------------------------
-- Paiements
-- ---------------------------------------------------------------------
CREATE TABLE paiement (
    id                VARCHAR(32) PRIMARY KEY,
    contrat_id        VARCHAR(32) NOT NULL REFERENCES contrat(id)  ON DELETE CASCADE,
    echeance_id       VARCHAR(32) REFERENCES echeance(id) ON DELETE SET NULL,
    montant           NUMERIC(12,3) NOT NULL,
    mode              VARCHAR(20) NOT NULL
                      CHECK (mode IN ('CASH','CHECK','BANK_TRANSFER','CREDIT_CARD')),
    -- Date et heure exactes de l'encaissement.
    date_paiement     TIMESTAMPTZ NOT NULL DEFAULT now(),
    enregistre_par_id VARCHAR(32) REFERENCES utilisateur(id) ON DELETE SET NULL,
    cree_le           TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_paiement_contrat  ON paiement(contrat_id);
CREATE INDEX idx_paiement_echeance ON paiement(echeance_id);

-- ---------------------------------------------------------------------
-- Sinistres
-- ---------------------------------------------------------------------
CREATE TABLE sinistre (
    id               VARCHAR(32) PRIMARY KEY,
    numero_sinistre  VARCHAR(40) NOT NULL UNIQUE,
    contrat_id       VARCHAR(32) NOT NULL REFERENCES contrat(id) ON DELETE RESTRICT,
    date_incident    DATE NOT NULL,
    description      TEXT NOT NULL,
    statut           VARCHAR(15) NOT NULL DEFAULT 'SUBMITTED'
                     CHECK (statut IN ('SUBMITTED','UNDER_REVIEW','APPROVED','REJECTED','PAID')),
    montant_reclame  NUMERIC(12,3) NOT NULL,
    montant_approuve NUMERIC(12,3),
    cree_par_id      VARCHAR(32) REFERENCES utilisateur(id) ON DELETE SET NULL,
    cree_le          TIMESTAMPTZ NOT NULL DEFAULT now(),
    maj_le           TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_sinistre_contrat ON sinistre(contrat_id);

-- ---------------------------------------------------------------------
-- Documents rattachés à un contrat
-- ---------------------------------------------------------------------
CREATE TABLE document (
    id                VARCHAR(32) PRIMARY KEY,
    contrat_id        VARCHAR(32) REFERENCES contrat(id) ON DELETE CASCADE,
    type              VARCHAR(20) NOT NULL
                      CHECK (type IN ('CIN','DRIVER_LICENSE','CARTE_GRISE','SIGNED_CONTRACT','OTHER')),
    nom_fichier       VARCHAR(255) NOT NULL,
    chemin            VARCHAR(255) NOT NULL,
    type_mime         VARCHAR(100) NOT NULL,
    taille            INTEGER NOT NULL,
    televerse_par_id  VARCHAR(32) REFERENCES utilisateur(id) ON DELETE SET NULL,
    cree_le           TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_document_contrat ON document(contrat_id);

-- ---------------------------------------------------------------------
-- Champs du formulaire de contrat, paramétrables par le responsable.
-- Les champs intégrés (est_integre) ne peuvent pas être supprimés car le
-- code lit leurs valeurs par leur clé ; ils restent renommables, masquables
-- et réordonnables. Les champs ajoutés sont stockés dans les colonnes
-- champs_personnalises de la table correspondant à leur section.
-- ---------------------------------------------------------------------
CREATE TABLE champ_formulaire (
    id           VARCHAR(32) PRIMARY KEY,
    section      VARCHAR(12) NOT NULL
                 CHECK (section IN ('CLIENT','VEHICLE','INSURANCE','DATES','PAYMENT','NOTES')),
    cle          VARCHAR(60) NOT NULL,
    libelle      VARCHAR(120) NOT NULL,
    type_champ   VARCHAR(10) NOT NULL DEFAULT 'TEXT'
                 CHECK (type_champ IN ('TEXT','NUMBER','DATE','TEXTAREA','SELECT','CHECKBOX')),
    options      TEXT,
    obligatoire  BOOLEAN NOT NULL DEFAULT FALSE,
    visible      BOOLEAN NOT NULL DEFAULT TRUE,
    ordre        SMALLINT NOT NULL DEFAULT 0,
    est_integre  BOOLEAN NOT NULL DEFAULT FALSE,
    aide         VARCHAR(255),
    cree_le      TIMESTAMPTZ NOT NULL DEFAULT now(),
    maj_le       TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (section, cle)
);
CREATE INDEX idx_champ_section ON champ_formulaire(section, ordre);

-- ---------------------------------------------------------------------
-- Journal d'audit : écrit une fois, jamais modifié ni supprimé.
-- ---------------------------------------------------------------------
CREATE TABLE journal_audit (
    id          VARCHAR(32) PRIMARY KEY,
    action      VARCHAR(10) NOT NULL CHECK (action IN ('CREATE','UPDATE','DELETE')),
    type_entite VARCHAR(40) NOT NULL,
    id_entite   VARCHAR(32) NOT NULL,
    description VARCHAR(255) NOT NULL,
    acteur_id   VARCHAR(32) REFERENCES utilisateur(id) ON DELETE SET NULL,
    nom_acteur  VARCHAR(120),
    cree_le     TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_audit_entite ON journal_audit(type_entite, id_entite);
CREATE INDEX idx_audit_date   ON journal_audit(cree_le DESC);
