<?php
namespace App\Models;

use App\Core\Database;

/** Indicateurs et graphiques de la page d'accueil. */
final class TableauDeBord
{
    public static function indicateurs(): array
    {
        $debutMois     = date('Y-m-01');
        $debutPrecedent = date('Y-m-01', strtotime('-1 month'));

        $clients       = (int) Database::scalar('SELECT COUNT(*) FROM client');
        $clientsAvant  = (int) Database::scalar('SELECT COUNT(*) FROM client WHERE cree_le < ?', [$debutMois]);

        $actifs        = (int) Database::scalar("SELECT COUNT(*) FROM contrat WHERE statut = 'ACTIVE'");
        $actifsAvant   = (int) Database::scalar(
            "SELECT COUNT(*) FROM contrat WHERE statut = 'ACTIVE' AND cree_le < ?",
            [$debutMois]
        );

        $encaisseMois  = (float) Database::scalar(
            'SELECT COALESCE(SUM(montant), 0) FROM paiement WHERE date_paiement >= ?',
            [$debutMois]
        );
        $encaissePrec  = (float) Database::scalar(
            'SELECT COALESCE(SUM(montant), 0) FROM paiement WHERE date_paiement >= ? AND date_paiement < ?',
            [$debutPrecedent, $debutMois]
        );

        $retards       = (int) Database::scalar("SELECT COUNT(*) FROM echeance WHERE statut = 'OVERDUE'");

        return [
            'clients'        => ['valeur' => $clients,      'evolution' => self::evolution($clients, $clientsAvant)],
            'contrats'       => ['valeur' => $actifs,       'evolution' => self::evolution($actifs, $actifsAvant)],
            'encaisse_mois'  => ['valeur' => $encaisseMois, 'evolution' => self::evolution($encaisseMois, $encaissePrec)],
            'retards'        => ['valeur' => $retards,      'evolution' => null],
        ];
    }

    private static function evolution(float $actuel, float $precedent): ?float
    {
        if ($precedent <= 0) {
            return $actuel > 0 ? 100.0 : null;
        }
        return round((($actuel - $precedent) / $precedent) * 100, 1);
    }

    /** Encaissements des douze derniers mois, pour le graphique. */
    public static function encaissementsParMois(int $mois = 12): array
    {
        $rows = Database::all(
            "SELECT to_char(date_trunc('month', date_paiement), 'YYYY-MM') AS periode,
                    SUM(montant) AS total
               FROM paiement
              WHERE date_paiement >= date_trunc('month', CURRENT_DATE) - INTERVAL '{$mois} months'
              GROUP BY 1
              ORDER BY 1"
        );

        $parPeriode = [];
        foreach ($rows as $row) {
            $parPeriode[$row['periode']] = (float) $row['total'];
        }

        $serie = [];
        for ($i = $mois - 1; $i >= 0; $i--) {
            $cle = date('Y-m', strtotime("-{$i} months"));
            $serie[] = [
                'libelle' => self::moisCourt($cle),
                'montant' => $parPeriode[$cle] ?? 0.0,
            ];
        }
        return $serie;
    }

    private static function moisCourt(string $ym): string
    {
        $noms = ['01'=>'Jan','02'=>'Fév','03'=>'Mar','04'=>'Avr','05'=>'Mai','06'=>'Juin',
                 '07'=>'Juil','08'=>'Août','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Déc'];
        return $noms[substr($ym, 5, 2)] ?? $ym;
    }

    /** Répartition des contrats par statut. */
    public static function repartitionStatuts(): array
    {
        $rows = Database::all('SELECT statut, COUNT(*) AS total FROM contrat GROUP BY statut');

        $repartition = [];
        foreach (Contrat::STATUTS as $code => $libelle) {
            $repartition[$code] = ['libelle' => $libelle, 'total' => 0];
        }
        foreach ($rows as $row) {
            if (isset($repartition[$row['statut']])) {
                $repartition[$row['statut']]['total'] = (int) $row['total'];
            }
        }
        return $repartition;
    }

    public static function derniersContrats(int $limite = 6): array
    {
        return Database::all(
            "SELECT c.id, c.numero_contrat, c.statut, c.prime_totale, c.devise, c.cree_le,
                    cl.prenom, cl.nom, v.matricule
               FROM contrat c
               JOIN client cl  ON cl.id = c.client_id
               JOIN vehicule v ON v.id  = c.vehicule_id
              ORDER BY c.cree_le DESC
              LIMIT {$limite}"
        );
    }

    /** Totaux reçus et restant dus, affichés sous le graphique. */
    public static function totaux(): array
    {
        return [
            'recu' => (float) Database::scalar('SELECT COALESCE(SUM(montant), 0) FROM paiement'),
            'du'   => (float) Database::scalar(
                "SELECT COALESCE(SUM(e.montant), 0) - COALESCE((
                            SELECT SUM(p.montant) FROM paiement p
                             JOIN echeance e2 ON e2.id = p.echeance_id
                             WHERE e2.statut <> 'CANCELLED'), 0)
                   FROM echeance e WHERE e.statut IN ('PENDING', 'OVERDUE')"
            ),
        ];
    }
}
