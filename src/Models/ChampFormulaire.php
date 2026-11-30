<?php
namespace App\Models;

use App\Core\Database;

/**
 * Champs du formulaire de création de contrat, paramétrables par le
 * responsable.
 *
 * Les champs intégrés correspondent à ceux codés dans le formulaire : ils
 * peuvent être renommés, réordonnés, masqués ou rendus obligatoires, mais
 * jamais supprimés, car le code lit leurs valeurs par leur clé. Les champs
 * ajoutés par un responsable sont stockés dans la colonne
 * champs_personnalises de la table correspondant à leur section.
 */
final class ChampFormulaire
{
    public const SECTIONS = [
        'CLIENT'    => 'Informations du client',
        'VEHICLE'   => 'Informations du véhicule',
        'INSURANCE' => "Informations d'assurance",
        'DATES'     => 'Dates de couverture',
        'PAYMENT'   => 'Prime et paiement',
        'NOTES'     => 'Notes internes',
    ];

    public const TYPES = [
        'TEXT'     => 'Texte',
        'NUMBER'   => 'Nombre',
        'DATE'     => 'Date',
        'TEXTAREA' => 'Texte long',
        'SELECT'   => 'Liste déroulante',
        'CHECKBOX' => 'Case à cocher',
    ];

    /** Les champs réellement présents dans le formulaire, dans l'ordre. */
    private const INTEGRES = [
        ['CLIENT',    'prenom',               'Prénom',                     'TEXT',     true],
        ['CLIENT',    'nom',                  'Nom',                        'TEXT',     true],
        ['CLIENT',    'cin',                  'CIN',                        'TEXT',     true],
        ['CLIENT',    'date_naissance',       'Date de naissance',          'DATE',     false],
        ['CLIENT',    'telephone',            'Téléphone',                  'TEXT',     true],
        ['CLIENT',    'telephone_secondaire', 'Téléphone secondaire',       'TEXT',     false],
        ['CLIENT',    'email',                'E-mail',                     'TEXT',     false],
        ['CLIENT',    'adresse',              'Adresse',                    'TEXT',     false],
        ['CLIENT',    'ville',                'Ville',                      'TEXT',     false],
        ['CLIENT',    'code_postal',          'Code postal',                'TEXT',     false],
        ['VEHICLE',   'type_immatriculation', "Type d'immatriculation",     'SELECT',   true],
        ['VEHICLE',   'matricule',            'Matricule',                  'TEXT',     true],
        ['VEHICLE',   'numero_carte_grise',   'N° de carte grise',          'TEXT',     false],
        ['VEHICLE',   'marque',               'Marque',                     'TEXT',     true],
        ['VEHICLE',   'annee_fabrication',    'Année de fabrication',       'NUMBER',   true],
        ['INSURANCE', 'compagnie',            "Compagnie d'assurance",      'TEXT',     true],
        ['INSURANCE', 'type_assurance',       "Type d'assurance",           'SELECT',   true],
        ['INSURANCE', 'garanties',            'Garanties',                  'TEXTAREA', false],
        ['INSURANCE', 'statut',               'Statut du contrat',          'SELECT',   true],
        ['DATES',     'date_debut',           'Date de début',              'DATE',     true],
        ['DATES',     'duree',                'Durée de couverture',        'SELECT',   true],
        ['DATES',     'date_fin',             'Date de fin',                'DATE',     false],
        ['PAYMENT',   'prime_totale',         'Prime totale',               'NUMBER',   true],
        ['PAYMENT',   'premier_versement',    'Premier versement',          'NUMBER',   false],
        ['PAYMENT',   'periodicite',          'Périodicité',                'SELECT',   true],
        ['PAYMENT',   'mode_paiement',        'Mode de paiement',           'SELECT',   false],
        ['NOTES',     'notes_internes',       'Notes internes',             'TEXTAREA', false],
        ['NOTES',     'score_manuel',         'Score du client',            'SELECT',   false],
    ];

    /** Crée les champs intégrés s'ils n'existent pas encore. */
    public static function garantirLesIntegres(): void
    {
        $existants = (int) Database::scalar('SELECT COUNT(*) FROM champ_formulaire WHERE est_integre = TRUE');
        if ($existants >= count(self::INTEGRES)) {
            return;
        }

        $ordre = 0;
        foreach (self::INTEGRES as [$section, $cle, $libelle, $type, $obligatoire]) {
            Database::run(
                'INSERT INTO champ_formulaire (id, section, cle, libelle, type_champ, obligatoire, ordre, est_integre)
                 VALUES (?, ?, ?, ?, ?, ?, ?, TRUE)
                 ON CONFLICT (section, cle) DO NOTHING',
                [Database::newId(), $section, $cle, $libelle, $type, $obligatoire ? 't' : 'f', $ordre++]
            );
        }
    }

    /** Tous les champs, groupés par section et triés. */
    public static function parSection(): array
    {
        self::garantirLesIntegres();

        $groupes = [];
        foreach (array_keys(self::SECTIONS) as $section) {
            $groupes[$section] = [];
        }

        foreach (Database::all('SELECT * FROM champ_formulaire ORDER BY section, ordre, libelle') as $champ) {
            $groupes[$champ['section']][] = $champ;
        }

        return $groupes;
    }

    /** Champs ajoutés par le responsable pour une section donnée. */
    public static function personnalises(string $section): array
    {
        return Database::all(
            'SELECT * FROM champ_formulaire
              WHERE section = ? AND est_integre = FALSE AND visible = TRUE
              ORDER BY ordre, libelle',
            [$section]
        );
    }

    /** Libellés et visibilité des champs intégrés, indexés par clé. */
    public static function configurationIntegres(): array
    {
        self::garantirLesIntegres();

        $config = [];
        foreach (Database::all('SELECT * FROM champ_formulaire WHERE est_integre = TRUE') as $champ) {
            $config[$champ['cle']] = [
                'libelle'     => $champ['libelle'],
                'visible'     => self::estVrai($champ['visible']),
                'obligatoire' => self::estVrai($champ['obligatoire']),
                'aide'        => $champ['aide'],
            ];
        }
        return $config;
    }

    public static function find(string $id): ?array
    {
        return Database::first('SELECT * FROM champ_formulaire WHERE id = ?', [$id]);
    }

    /** Génère une clé technique à partir du libellé, sans collision. */
    public static function genererCle(string $libelle, string $section): string
    {
        $base = strtolower(trim($libelle));
        $base = str_replace(
            ['à','â','ä','é','è','ê','ë','î','ï','ô','ö','ù','û','ü','ç',"'",'’'],
            ['a','a','a','e','e','e','e','i','i','o','o','u','u','u','c','_','_'],
            $base
        );
        $base = preg_replace('/[^a-z0-9]+/', '_', $base);
        $base = trim((string) $base, '_');
        if ($base === '') {
            $base = 'champ';
        }

        $cle = $base;
        $i   = 2;
        while ((int) Database::scalar(
            'SELECT COUNT(*) FROM champ_formulaire WHERE section = ? AND cle = ?',
            [$section, $cle]
        ) > 0) {
            $cle = $base . '_' . $i++;
        }
        return $cle;
    }

    public static function ajouter(array $data): string
    {
        $id  = Database::newId();
        $cle = self::genererCle($data['libelle'], $data['section']);

        $ordre = (int) Database::scalar(
            'SELECT COALESCE(MAX(ordre), 0) + 1 FROM champ_formulaire WHERE section = ?',
            [$data['section']]
        );

        Database::run(
            'INSERT INTO champ_formulaire (id, section, cle, libelle, type_champ, options,
                                           obligatoire, visible, ordre, est_integre, aide)
             VALUES (?, ?, ?, ?, ?, ?, ?, TRUE, ?, FALSE, ?)',
            [
                $id,
                $data['section'],
                $cle,
                $data['libelle'],
                $data['type_champ'],
                $data['options'] ?: null,
                !empty($data['obligatoire']) ? 't' : 'f',
                $ordre,
                $data['aide'] ?: null,
            ]
        );

        JournalAudit::ecrire('CREATE', 'champ_formulaire', $id, "Champ ajouté au formulaire : {$data['libelle']}");
        return $id;
    }

    public static function modifier(string $id, array $data): void
    {
        Database::run(
            'UPDATE champ_formulaire
                SET libelle = ?, type_champ = ?, options = ?, obligatoire = ?,
                    visible = ?, aide = ?, maj_le = now()
              WHERE id = ?',
            [
                $data['libelle'],
                $data['type_champ'],
                $data['options'] ?: null,
                !empty($data['obligatoire']) ? 't' : 'f',
                !empty($data['visible']) ? 't' : 'f',
                $data['aide'] ?: null,
                $id,
            ]
        );

        JournalAudit::ecrire('UPDATE', 'champ_formulaire', $id, "Champ modifié : {$data['libelle']}");
    }

    /** Un champ intégré ne peut pas être supprimé, seulement masqué. */
    public static function supprimer(string $id): bool
    {
        $champ = self::find($id);
        if ($champ === null) {
            return false;
        }
        if (self::estVrai($champ['est_integre'])) {
            return false;
        }

        Database::run('DELETE FROM champ_formulaire WHERE id = ?', [$id]);
        JournalAudit::ecrire('DELETE', 'champ_formulaire', $id, "Champ supprimé : {$champ['libelle']}");
        return true;
    }

    /** Applique un nouvel ordre d'affichage (glisser-déposer). */
    public static function reordonner(array $idsOrdonnes): void
    {
        Database::transaction(static function () use ($idsOrdonnes): void {
            $ordre = 0;
            foreach ($idsOrdonnes as $id) {
                Database::run(
                    'UPDATE champ_formulaire SET ordre = ?, maj_le = now() WHERE id = ?',
                    [$ordre++, $id]
                );
            }
        });
    }

    /** PostgreSQL renvoie les booléens sous forme de chaîne selon le pilote. */
    public static function estVrai($value): bool
    {
        return $value === true || $value === 't' || $value === '1' || $value === 1;
    }
}
