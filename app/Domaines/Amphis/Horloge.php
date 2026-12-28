<?php

namespace App\Domaines\Amphis;

use App\Domaines\Reglages\Reglages;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Les heures d'amphi sont tapées et lues à l'heure de l'école (réglage
 * amphis.fuseau), alors que la base garde des instants en UTC comme tout le
 * site. Toute conversion passe par ici.
 */
class Horloge
{
    /** MariaDB ne garde pas un instant (« timestamp ») après janvier 2038 : une date plus lointaine ferait une page d'erreur. */
    public const DERNIERE_ANNEE = 2037;

    public static function fuseau(): string
    {
        $nom = (string) Reglages::valeur('amphis.fuseau');

        return in_array($nom, timezone_identifiers_list(), true) ? $nom : 'Europe/Paris';
    }

    /** Un instant, vu à l'heure de l'école (pour l'afficher). */
    public static function local(CarbonInterface $instant): CarbonImmutable
    {
        return CarbonImmutable::instance($instant)->setTimezone(self::fuseau());
    }

    /** « 2026-12-14 » + « 14:30 » tapés à l'heure de l'école → un instant UTC, ou null si illisible. */
    public static function depuisLocal(string $date, string $heure): ?CarbonImmutable
    {
        try {
            $instant = CarbonImmutable::createFromFormat('!Y-m-d H:i', trim($date).' '.trim($heure), self::fuseau());
        } catch (Throwable) {
            return null;
        }

        if (! $instant || $instant->format('Y-m-d H:i') !== trim($date).' '.trim($heure) || $instant->year > self::DERNIERE_ANNEE) {
            return null;
        }

        return $instant->utc();
    }

    /** Aujourd'hui, « 2026-12-14 », à l'heure de l'école (pas celle du serveur). */
    public static function aujourdhui(): string
    {
        return self::local(now())->format('Y-m-d');
    }

    /** Minuit d'un jour de l'école (« 2026-12-14 » ou une date), en instant UTC : début d'une période à comparer à la base. */
    public static function debutDuJour(CarbonInterface|string $jour): CarbonImmutable
    {
        return CarbonImmutable::parse(self::dateDuJour($jour).' 00:00:00', self::fuseau())->utc();
    }

    /** La dernière seconde d'un jour de l'école, en instant UTC : fin (incluse) d'une période. */
    public static function finDuJour(CarbonInterface|string $jour): CarbonImmutable
    {
        return CarbonImmutable::parse(self::dateDuJour($jour).' 00:00:00', self::fuseau())->endOfDay()->utc();
    }

    private static function dateDuJour(CarbonInterface|string $jour): string
    {
        return $jour instanceof CarbonInterface ? $jour->format('Y-m-d') : substr(trim($jour), 0, 10);
    }

    /** Le lundi de la semaine qui contient ce jour, à 00:00 heure de l'école. */
    public static function lundiDe(?string $jour = null): CarbonImmutable
    {
        $base = $jour && self::depuisLocal($jour, '00:00') ? CarbonImmutable::parse($jour, self::fuseau()) : CarbonImmutable::now(self::fuseau());

        return $base->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
    }

    /** « lundi 14 décembre » (heure de l'école). */
    public static function jour(CarbonInterface $instant): string
    {
        return self::local($instant)->locale('fr')->isoFormat('dddd D MMMM');
    }

    /** Un instant lisible à l'heure de l'école, au format PHP donné (« d/m H:i » par défaut). */
    public static function afficher(CarbonInterface $instant, string $format = 'd/m H:i'): string
    {
        return self::local($instant)->format($format);
    }

    /** « 14:30 » (heure de l'école). */
    public static function heure(CarbonInterface $instant): string
    {
        return self::local($instant)->format('H:i');
    }
}
