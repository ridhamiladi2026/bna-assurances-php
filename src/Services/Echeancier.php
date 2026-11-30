<?php
namespace App\Services;

/**
 * Calcul de l'échéancier d'un contrat.
 *
 * À partir de la prime totale, du premier versement et de la périodicité,
 * on répartit le solde restant sur des échéances régulières. Les montants
 * sont arrondis au millime ; l'écart d'arrondi est reporté sur la dernière
 * échéance pour que la somme corresponde exactement au solde.
 */
final class Echeancier
{
    /** Durées proposées dans le formulaire, en mois. */
    public const DUREES = [
        1  => '1 mois',
        3  => '3 mois',
        6  => '6 mois',
        12 => '1 an',
    ];

    /** Nombre de mois séparant deux échéances pour chaque périodicité. */
    public const PERIODICITES = [
        'ONE_TIME'       => ['libelle' => 'Paiement unique',  'mois' => 0],
        'MONTHLY'        => ['libelle' => 'Mensuelle',        'mois' => 1],
        'EVERY_2_MONTHS' => ['libelle' => 'Tous les 2 mois',  'mois' => 2],
        'QUARTERLY'      => ['libelle' => 'Trimestrielle',    'mois' => 3],
        'EVERY_4_MONTHS' => ['libelle' => 'Tous les 4 mois',  'mois' => 4],
        'SEMI_ANNUAL'    => ['libelle' => 'Semestrielle',     'mois' => 6],
        'ANNUAL'         => ['libelle' => 'Annuelle',         'mois' => 12],
    ];

    /**
     * Date de fin d'une couverture de N mois commençant à $debut.
     *
     * Un jour est retranché pour qu'un contrat d'un an aille par exemple du
     * 1er mars au 28 février, et non au 1er mars de l'année suivante — sinon
     * la journée du renouvellement serait couverte deux fois.
     */
    public static function dateFin(string $debut, int $mois): string
    {
        return (new \DateTimeImmutable($debut))
            ->modify("+{$mois} months")
            ->modify('-1 day')
            ->format('Y-m-d');
    }

    /**
     * Durée d'un contrat en mois, ou null si les dates ne correspondent pas
     * à un nombre entier de mois. On compte jusqu'au lendemain de la date de
     * fin, puisque celle-ci a été reculée d'un jour à la création.
     */
    public static function dureeEnMois(?string $debut, ?string $fin): ?int
    {
        if (empty($debut) || empty($fin)) {
            return null;
        }
        $d = new \DateTimeImmutable($debut);
        $f = (new \DateTimeImmutable($fin))->modify('+1 day');

        $diff = $d->diff($f);
        $mois = $diff->y * 12 + $diff->m;

        return $diff->d === 0 && $mois > 0 ? $mois : null;
    }

    /**
     * Construit l'échéancier.
     *
     * @return array{echeances:array<int,array{numero:int,date:string,montant:float}>,
     *               solde:float, nombre:int}
     */
    public static function calculer(
        float $primeTotale,
        float $premierVersement,
        string $dateDebut,
        ?string $dateFin,
        string $periodicite
    ): array {
        $solde = round($primeTotale - $premierVersement, 3);

        if ($solde <= 0.0009 || $periodicite === 'ONE_TIME') {
            return ['echeances' => [], 'solde' => max(0, $solde), 'nombre' => 0];
        }

        $pas = self::PERIODICITES[$periodicite]['mois'] ?? 1;
        if ($pas < 1) {
            return ['echeances' => [], 'solde' => $solde, 'nombre' => 0];
        }

        $nombre = self::nombreEcheances($dateDebut, $dateFin, $pas);
        if ($nombre < 1) {
            return ['echeances' => [], 'solde' => $solde, 'nombre' => 0];
        }

        $base      = floor(($solde / $nombre) * 1000) / 1000;
        $echeances = [];
        $cumul     = 0.0;
        $depart    = new \DateTimeImmutable($dateDebut);

        for ($i = 1; $i <= $nombre; $i++) {
            $montant = ($i === $nombre) ? round($solde - $cumul, 3) : $base;
            $cumul  += $montant;

            $echeances[] = [
                'numero'  => $i,
                'date'    => $depart->modify('+' . ($pas * $i) . ' months')->format('Y-m-d'),
                'montant' => $montant,
            ];
        }

        return ['echeances' => $echeances, 'solde' => $solde, 'nombre' => $nombre];
    }

    /**
     * Combien d'échéances tiennent dans la période de couverture.
     * Sans date de fin, on retient une année de plan de paiement.
     */
    private static function nombreEcheances(string $debut, ?string $fin, int $pas): int
    {
        $mois = $fin !== null ? self::dureeEnMois($debut, $fin) : null;

        if ($mois === null && $fin !== null) {
            // Dates libres : on compte les mois entamés.
            $d    = new \DateTimeImmutable($debut);
            $f    = new \DateTimeImmutable($fin);
            $diff = $d->diff($f);
            $mois = $diff->y * 12 + $diff->m + ($diff->d > 0 ? 1 : 0);
        }
        $mois ??= 12;

        return (int) max(1, floor($mois / $pas));
    }

    public static function libellePeriodicite(?string $code): string
    {
        return self::PERIODICITES[$code]['libelle'] ?? '—';
    }
}
