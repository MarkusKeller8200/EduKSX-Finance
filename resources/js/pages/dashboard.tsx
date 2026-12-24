import { UsageBar } from '@/components/usage-bar';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { chf, date, percent } from '@/lib/format';
import { type SharedData, type Summary, type YearRef } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { FileUp, Receipt, Wallet } from 'lucide-react';

interface Props {
    ledgers: YearRef[];
    budgets: YearRef[];
    current: { ledger: YearRef; summary: Summary } | null;
}

export default function Dashboard({ ledgers, budgets, current }: Props) {
    const { auth } = usePage<SharedData>().props;
    return (
        <AppLayout breadcrumbs={[{ title: 'Übersicht', href: '/' }]}>
            <Head title="Übersicht" />
            {ledgers.length === 0 && budgets.length === 0 && (
                <Card>
                    <CardHeader>
                        <CardTitle>Willkommen</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <p>Noch keine Daten. Importieren Sie zuerst Ihre bestehende Budgeteingabe und Rechnungskontrolle aus Excel – die Dateien bleiben als Vorlage für einen originalgetreuen Export erhalten.</p>
                        {auth.can.import && (
                            <Link href="/import" className="inline-flex items-center gap-2 font-medium underline underline-offset-4">
                                <FileUp className="size-4" /> Excel importieren
                            </Link>
                        )}
                    </CardContent>
                </Card>
            )}

            {current && (
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle>{current.ledger.title}</CardTitle>
                        <Link href={`/rechnungskontrolle/${current.ledger.id}`} className="text-sm underline underline-offset-4">
                            Zur Rechnungskontrolle
                        </Link>
                    </CardHeader>
                    <CardContent>
                        <div className="grid gap-4 sm:grid-cols-4">
                            <Kpi label="Budget" value={chf(current.summary.totals.budget_cents, true)} />
                            <Kpi label="Effektive Ausgaben" value={chf(current.summary.totals.effective_cents, true)} />
                            <Kpi label="Restbetrag" value={chf(current.summary.totals.rest_cents, true)} tone={current.summary.totals.rest_cents < 0 ? 'text-red-600' : undefined} />
                            <Kpi label="Hochrechnung Jahresende" value={chf(current.summary.forecast.projected_cents, true)} hint={`Stand ${date(current.summary.forecast.as_of)} · ausgeschöpft ${percent(current.summary.totals.usage)}`} />
                        </div>
                        <div className="mt-6 grid gap-3 md:grid-cols-3">
                            {current.summary.groups.map((g) => (
                                <div key={g.cost_center.id} className="rounded-lg border p-3">
                                    <div className="flex items-center justify-between text-sm font-medium">
                                        <span>
                                            {g.cost_center.code} {g.cost_center.short_name}
                                        </span>
                                        <span className="tabular-nums">{chf(g.rest_cents)}</span>
                                    </div>
                                    <div className="text-muted-foreground mb-2 text-xs">Rest von {chf(g.budget_cents)}</div>
                                    <UsageBar usage={g.budget_cents ? g.effective_cents / g.budget_cents : null} />
                                </div>
                            ))}
                        </div>
                    </CardContent>
                </Card>
            )}

            <div className="grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Receipt className="size-5" /> Rechnungskontrolle
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <YearList items={ledgers} base="/rechnungskontrolle" empty="Noch keine Rechnungskontrolle importiert." />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Wallet className="size-5" /> Budget
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <YearList items={budgets} base="/budget" empty="Noch kein Budget importiert." />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function Kpi({ label, value, hint, tone }: { label: string; value: string; hint?: string; tone?: string }) {
    return (
        <div>
            <div className="text-muted-foreground text-xs">{label}</div>
            <div className={`text-xl font-semibold tabular-nums ${tone ?? ''}`}>{value}</div>
            {hint && <div className="text-muted-foreground text-xs">{hint}</div>}
        </div>
    );
}

function YearList({ items, base, empty }: { items: YearRef[]; base: string; empty: string }) {
    if (items.length === 0) {
        return <p className="text-muted-foreground text-sm">{empty}</p>;
    }
    return (
        <ul className="divide-y">
            {items.map((item) => (
                <li key={item.id}>
                    <Link href={`${base}/${item.id}`} className="hover:bg-muted/60 flex items-center justify-between px-1 py-2 text-sm">
                        <span>{item.title}</span>
                        <span className="text-muted-foreground">{item.year}</span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}
