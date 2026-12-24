import { CreditBars, type CreditUsage, SpendingChart, type Trend } from '@/components/charts';
import { Amount, Metrics, StateBadge } from '@/components/finance';
import AppLayout from '@/layouts/app-layout';
import { chf, date } from '@/lib/format';
import { type SharedData, type Summary, type YearRef } from '@/types';
import {
    buttonClasses,
    Card,
    CardContent,
    CardHeader,
    EmptyState,
    PageHeader,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { FileUp } from '@eduksx/ui/lucide';
import { Link, usePage } from '@inertiajs/react';

interface Props {
    ledgers: YearRef[];
    budgets: YearRef[];
    current: {
        ledger: YearRef;
        summary: Summary;
        trend: Trend;
        breakdown: { cost_centers: CreditUsage[]; account_groups: CreditUsage[] };
    } | null;
    yearly: CreditUsage[];
    commitments: CreditUsage[];
}

/** Unter dem Verlauf: Hochrechnung im laufenden Jahr und Beträge ohne Rechnungsdatum */
function trendNotes({ ledger, summary, trend }: NonNullable<Props['current']>): string {
    const { days_elapsed, days_in_year, projected_cents } = summary.forecast;
    return [
        days_elapsed > 0 && days_elapsed < days_in_year && `Hochrechnung auf Jahresende: ${chf(projected_cents, true)}.`,
        trend.undated_cents !== 0 && `Ohne Rechnungsdatum und darum nicht im Verlauf: ${chf(trend.undated_cents, true)}.`,
        trend.previous_undated_cents !== 0 && `Im Vorjahr ohne Rechnungsdatum: ${chf(trend.previous_undated_cents, true)}.`,
        !trend.previous && `Für ${ledger.year - 1} gibt es keine Rechnungskontrolle zum Vergleichen.`,
    ]
        .filter(Boolean)
        .join(' ');
}

export default function Dashboard({ ledgers, budgets, current, yearly, commitments }: Props) {
    const { auth } = usePage<SharedData>().props;
    const attention = (current?.summary.groups.flatMap((g) => g.accounts) ?? [])
        .filter((a) => ['over', 'unfunded', 'warning'].includes(a.state))
        .sort((a, b) => a.available_cents - b.available_cents);

    return (
        <AppLayout title="Übersicht" current="home">
            <PageHeader
                title="Übersicht"
                description={
                    current ? `${current.ledger.title}, Stand ${date(current.summary.forecast.as_of)}` : 'Budget und Kostenkontrolle nach HRM2'
                }
                actions={
                    current &&
                    ledgers.length > 1 && (
                        <nav aria-label="Jahr" className="no-print flex flex-wrap gap-2">
                            {ledgers.map((l) => (
                                <Link
                                    key={l.id}
                                    href={`/?jahr=${l.year}`}
                                    aria-current={l.id === current.ledger.id ? 'page' : undefined}
                                    preserveScroll
                                    className={buttonClasses({ variant: l.id === current.ledger.id ? 'default' : 'outline', size: 'sm' })}
                                >
                                    {l.year}
                                </Link>
                            ))}
                        </nav>
                    )
                }
            />

            {ledgers.length === 0 && budgets.length === 0 && (
                <EmptyState
                    icon={<FileUp />}
                    title="Noch keine Daten"
                    description="Zuerst die bestehende Budgeteingabe und die Rechnungskontrolle aus Excel importieren. Die Dateien bleiben als Vorlage für den Export erhalten."
                    action={
                        auth.can.import && (
                            <Link href="/import" className={buttonClasses()}>
                                Importieren
                            </Link>
                        )
                    }
                />
            )}

            {current && (
                <>
                    <Metrics
                        items={[
                            { label: 'Kredit (Budget und Nachträge)', value: chf(current.summary.totals.credit_cents) },
                            { label: 'Ausgegeben', value: chf(current.summary.totals.effective_cents) },
                            { label: 'Verpflichtet, noch offen', value: chf(current.summary.totals.open_cents) },
                            { label: 'Verfügbar', value: <Amount cents={current.summary.totals.available_cents} /> },
                        ]}
                    />
                    <p className="text-muted-foreground text-sm">
                        Belegt sind die Ausgaben und die offenen Verpflichtungen. Ertragskonten zählen in den Grafiken nicht mit.
                    </p>
                    <Card>
                        <CardHeader title={`Verlauf ${current.ledger.year}`} description={trendNotes(current)} />
                        <CardContent>
                            <SpendingChart
                                key={current.ledger.id}
                                year={current.ledger.year}
                                trend={current.trend}
                                creditCents={current.summary.totals.credit_cents}
                            />
                        </CardContent>
                    </Card>
                </>
            )}
            {(current || yearly.length > 1 || commitments.length > 0) && (
                <div className="grid grid-cols-1 items-start gap-5 xl:grid-cols-2">
                    {current && (
                        <>
                            <Card>
                                <CardHeader
                                    title="Konten mit wenig Spielraum"
                                    description={
                                        attention.length === 0
                                            ? 'Alle Konten sind im Rahmen.'
                                            : `${attention.length} ${attention.length === 1 ? 'Konto' : 'Konten'} nahe an oder über dem Kredit`
                                    }
                                />
                                {attention.length > 0 && (
                                    <CardContent>
                                        <Table scrollLabel="Konten mit wenig Spielraum">
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>Konto</TableHead>
                                                    <TableHead>Stand</TableHead>
                                                    <TableHead numeric>Verfügbar</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {attention.slice(0, 10).map((a) => (
                                                    <TableRow key={a.id}>
                                                        <TableCell>
                                                            <Link href={`/rechnungskontrolle/${current.ledger.id}/konten/${a.id}`}>
                                                                {a.number} {a.name}
                                                            </Link>
                                                        </TableCell>
                                                        <TableCell>
                                                            <StateBadge state={a.state} label={a.state_label} />
                                                        </TableCell>
                                                        <TableCell numeric>
                                                            <Amount cents={a.available_cents} />
                                                        </TableCell>
                                                    </TableRow>
                                                ))}
                                            </TableBody>
                                        </Table>
                                    </CardContent>
                                )}
                            </Card>
                            {current.breakdown.cost_centers.length > 0 && (
                                <Card>
                                    <CardHeader
                                        title="Kostenstellen"
                                        action={<Link href={`/rechnungskontrolle/${current.ledger.id}`}>Kostenkontrolle</Link>}
                                    />
                                    <CardContent>
                                        <CreditBars
                                            key={current.ledger.id}
                                            title="Belegt und Kredit je Kostenstelle"
                                            data={current.breakdown.cost_centers}
                                        />
                                    </CardContent>
                                </Card>
                            )}
                            {current.breakdown.account_groups.length > 0 && (
                                <Card>
                                    <CardHeader title="Sachgruppen" action={<Link href={`/auswertung/${current.ledger.id}`}>Auswertung HRM2</Link>} />
                                    <CardContent>
                                        <CreditBars
                                            key={current.ledger.id}
                                            title="Belegt und Kredit je Sachgruppe"
                                            data={current.breakdown.account_groups}
                                        />
                                    </CardContent>
                                </Card>
                            )}
                        </>
                    )}

                    {yearly.length > 1 && (
                        <Card>
                            <CardHeader title="Jahresvergleich" description="Kredit mit Nachträgen; für das kommende Jahr das Budget" />
                            <CardContent>
                                <CreditBars title="Belegt und Kredit je Jahr" data={yearly} />
                            </CardContent>
                        </Card>
                    )}
                    {commitments.length > 0 && (
                        <Card>
                            <CardHeader
                                title="Verpflichtungskredite"
                                description="Laufende Kredite über alle Jahre"
                                action={<Link href="/verpflichtungskredite">Alle Kredite</Link>}
                            />
                            <CardContent>
                                <CreditBars title="Belegt und Kredit je Vorhaben" data={commitments} />
                            </CardContent>
                        </Card>
                    )}
                </div>
            )}
        </AppLayout>
    );
}
