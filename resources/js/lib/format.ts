/** Beträge in Rappen als CHF in Schweizer Schreibweise: 1'234.50 */
export function chf(cents: number | null | undefined, withCurrency = false): string {
    if (cents === null || cents === undefined) {
        return '';
    }
    const value = new Intl.NumberFormat('de-CH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(cents / 100);
    return withCurrency ? `CHF ${value}` : value;
}

/** Eingabefeld: Rappen als Text ohne Tausendertrennzeichen */
export function centsToInput(cents: number | null | undefined): string {
    if (cents === null || cents === undefined) {
        return '';
    }
    return (cents / 100).toFixed(2);
}

/** Datum ISO → DD.MM.YYYY (DB-Standard D2) */
export function date(iso: string | null | undefined): string {
    if (!iso) {
        return '';
    }
    const [y, m, d] = iso.substring(0, 10).split('-');
    return `${d}.${m}.${y}`;
}

export function percent(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return '–';
    }
    return `${Math.round(value * 1000) / 10} %`;
}

/** Farbe nach Ausschöpfung des Budgets */
export function usageTone(usage: number | null | undefined): string {
    if (usage === null || usage === undefined) {
        return 'bg-muted';
    }
    if (usage > 1) {
        return 'bg-red-500';
    }
    if (usage > 0.85) {
        return 'bg-amber-500';
    }
    return 'bg-emerald-500';
}
