<?php

namespace App\Finance;

/**
 * Kontenrahmen HRM2 der Zürcher Gemeinden: Artengliederung (Sachgruppen) und funktionale Gliederung Bildung. Quelle:
 * Handbuch über den Finanzhaushalt der Zürcher Gemeinden, Kapitel 07 (Stand 2026). Konto = Funktion.Sachkonto.Detail.
 *
 * Enthalten sind nur die Stufen, die das Modul zum Gruppieren braucht (1. und 2. Stelle, Funktionen der Bildung).
 * Namen der einzelnen Sachkonten kommen aus dem Kontenplan der Schule. Die Namen der Sachgruppen 60–67 folgen dem
 * gesamtschweizerischen Kontenrahmen HRM2; vor einem amtlichen Gebrauch mit dem Handbuch abgleichen.
 */
final class Hrm2
{
    /** Erfolgsrechnung und Investitionsrechnung: Kontenklasse (1. Stelle) */
    public const CLASSES = [
        '3' => 'Aufwand',
        '4' => 'Ertrag',
        '5' => 'Investitionsausgaben',
        '6' => 'Investitionseinnahmen',
    ];

    /** Sachgruppen (2 Stellen) */
    public const GROUPS = [
        '30' => 'Personalaufwand',
        '31' => 'Sach- und übriger Betriebsaufwand',
        '33' => 'Abschreibungen Verwaltungsvermögen',
        '34' => 'Finanzaufwand',
        '35' => 'Einlagen in Spezialfinanzierungen und Fonds',
        '36' => 'Transferaufwand',
        '37' => 'Durchlaufende Beiträge',
        '38' => 'Ausserordentlicher Aufwand',
        '39' => 'Interne Verrechnungen',
        '40' => 'Fiskalertrag',
        '41' => 'Regalien und Konzessionen',
        '42' => 'Entgelte',
        '43' => 'Übrige Erträge',
        '44' => 'Finanzertrag',
        '45' => 'Entnahmen aus Spezialfinanzierungen und Fonds',
        '46' => 'Transferertrag',
        '47' => 'Durchlaufende Beiträge',
        '48' => 'Ausserordentlicher Ertrag',
        '49' => 'Interne Verrechnungen',
        '50' => 'Sachanlagen',
        '51' => 'Investitionsausgaben auf Rechnung Dritter',
        '52' => 'Immaterielle Anlagen',
        '54' => 'Darlehen',
        '55' => 'Beteiligungen und Grundkapitalien',
        '56' => 'Eigene Investitionsbeiträge',
        '57' => 'Durchlaufende Investitionsbeiträge',
        '59' => 'Übertrag an Bilanz',
        '60' => 'Übertragung von Sachanlagen in das Finanzvermögen',
        '61' => 'Rückerstattungen von Investitionsausgaben auf Rechnung Dritter',
        '62' => 'Übertragung von immateriellen Anlagen in das Finanzvermögen',
        '63' => 'Investitionsbeiträge für eigene Rechnung',
        '64' => 'Rückzahlung von Darlehen',
        '65' => 'Übertragung von Beteiligungen in das Finanzvermögen',
        '66' => 'Rückzahlung eigener Investitionsbeiträge',
        '67' => 'Durchlaufende Investitionsbeiträge',
        '69' => 'Übertrag an Bilanz',
    ];

    /** Funktionale Gliederung: Aufgaben der Bildung (4 Stellen) */
    public const FUNCTIONS = [
        '2110' => 'Primarstufe 1–2 (Kindergarten)',
        '2120' => 'Primarstufe 3–8',
        '2130' => 'Sekundarstufe I',
        '2140' => 'Musikschule',
        '2170' => 'Schulliegenschaften',
        '2180' => 'Tagesbetreuung',
        '2190' => 'Schulleitung',
        '2191' => 'Schulverwaltung',
        '2192' => 'Volksschule, Sonstiges',
        '2201' => 'Kommunale Sonderschule',
    ];

    /**
     * Kontierungshilfe ICT nach dem Merkblatt «ICT-Kosten» des Gemeindeamts (Stand 1.9.2026).
     *
     * @var list<array{topic: string, account: string, note: string}>
     */
    public const ICT_GUIDE = [
        ['topic' => 'Hardware kaufen, ab Aktivierungsgrenze', 'account' => '5060', 'note' => 'Investitionsrechnung; Abschreibung über 3300.6x'],
        ['topic' => 'Hardware kaufen, unter der Aktivierungsgrenze', 'account' => '3113', 'note' => 'Erfolgsrechnung'],
        ['topic' => 'Hardware mieten', 'account' => '3161', 'note' => 'Erfolgsrechnung'],
        ['topic' => 'Operatives Leasing', 'account' => '3162', 'note' => 'Erfolgsrechnung'],
        ['topic' => 'Software, mehrjährig und ab Aktivierungsgrenze', 'account' => '5200', 'note' => 'Investitionsrechnung; Abschreibung über 3320.0x'],
        ['topic' => 'Software, einjährig oder unter der Aktivierungsgrenze', 'account' => '3118', 'note' => 'Erfolgsrechnung'],
        ['topic' => 'Cloud, SaaS, Hosting', 'account' => '3133', 'note' => 'Erfolgsrechnung'],
        ['topic' => 'Unterhalt gekaufter Software', 'account' => '3158', 'note' => 'Erfolgsrechnung'],
        ['topic' => 'Unterhalt und Reparatur von Hardware', 'account' => '3153', 'note' => 'Erfolgsrechnung'],
        ['topic' => 'Support, Beratung, Telefonie', 'account' => '3130', 'note' => 'Erfolgsrechnung'],
        ['topic' => 'Schulung des Personals', 'account' => '3090', 'note' => 'Erfolgsrechnung'],
        ['topic' => 'Toner und Verbrauchsmaterial', 'account' => '3100', 'note' => 'Erfolgsrechnung'],
        ['topic' => 'Digitale Lehrmittel, Lizenz für ein Jahr', 'account' => '3104', 'note' => 'Erfolgsrechnung'],
    ];

    public static function classCode(string $account): string
    {
        return substr($account, 0, 1);
    }

    public static function groupCode(string $account): string
    {
        return substr($account, 0, 2);
    }

    public static function groupName(string $account): string
    {
        return self::GROUPS[self::groupCode($account)] ?? 'Nicht zugeordnet';
    }

    public static function className(string $account): string
    {
        return self::CLASSES[self::classCode($account)] ?? 'Nicht zugeordnet';
    }

    /** Ertrag und Investitionseinnahmen: Mehr als budgetiert ist hier keine Überschreitung. */
    public static function isIncome(string $account): bool
    {
        return in_array(self::classCode($account), ['4', '6'], true);
    }

    public static function functionName(?string $code): ?string
    {
        return $code === null ? null : (self::FUNCTIONS[$code] ?? "Funktion {$code}");
    }

    /**
     * Gehört eine Ausgabe in die Investitionsrechnung? Hinweis für Konten, die gekaufte Hardware oder Software in der
     * Erfolgsrechnung führen. Die Grenze legt die Schule fest; massgebend sind die Gesamtkosten des Geschäfts, der
     * einzelne Rechnungsbetrag ist nur ein Anhaltspunkt.
     */
    public static function capitalizationHint(string $account, ?int $amountCents, int $thresholdCents): ?string
    {
        if ($thresholdCents <= 0 || $amountCents === null || $amountCents < $thresholdCents) {
            return null;
        }

        return match (substr($account, 0, 4)) {
            '3110', '3111', '3112', '3113', '3119' => 'Der Betrag erreicht die Aktivierungsgrenze. Gehört die Anschaffung in die Investitionsrechnung (506x Mobilien)?',
            '3118' => 'Der Betrag erreicht die Aktivierungsgrenze. Gehört mehrjährig genutzte Software in die Investitionsrechnung (520x Software)?',
            default => null,
        };
    }
}
