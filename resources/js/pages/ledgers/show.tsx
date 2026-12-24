import { Findings } from '@/components/findings';
import { UsageBar } from '@/components/usage-bar';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { chf, date } from '@/lib/format';
import { type Finding, type SharedData, type Summary, type YearRef } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CalendarPlus, Download, Search, WalletCards } from 'lucide-react';
import { useMemo, useState } from 'react';

interface Props {
    ledger: YearRef;
    summary: Summary;
    accounts: { id: string; number: string; name: string; cost_center: string }[];
    template: { original_name: string; findings: Finding[] | null; created_at: string } | null;
    has_budget: boolean;
    next_year_exists: boolean;
}

export default function LedgerShow({ ledger, summary, template, has_budget, next_year_exists }: Props) {
    const { auth } = usePage<SharedData>().props;
    const [filter, setFilter] = useState('');
    const groups = useMemo(() => {
        const q = filter.trim().toLowerCase();
        if (!q) return summary.groups;
        return summary.groups
            .map((g) => ({ ...g, accounts: g.accounts.filter((a) => `${a.number} ${a.name} ${a.title}`.toLowerCase().includes(q)) }))
            .filter((g) => g.accounts.length > 0);
    }, [filter, summary.groups]);
    const f = summary.forecast;

    return (
        <AppLayout breadcrumbs={[{ title: 'Übersicht', href: '/' }, { title: ledger.title, href: `/rechnungskontrolle/${ledger.id}` }]}>
            <Head title={ledger.title} />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold">{ledger.title}</h1>
                <div className="flex flex-wrap gap-2">
                    {auth.can.write && has_budget && (
                        <Button variant="outline" onClick={() => confirm(`Budget ${ledger.year} aus der Budgeteingabe in alle Konten übernehmen?`) && router.post(`/rechnungskontrolle/${ledger.id}/budget-uebernehmen`)}>
                            <WalletCards className="size-4" /> Budget übernehmen
                        </Button>
                    )}
                    {auth.can.import && !next_year_exists && <RolloverDialog ledger={ledger} />}
                    {template && (
                        <Button asChild>
                            <a href={`/rechnungskontrolle/${ledger.id}/export`}>
                                <Download className="size-4" /> Excel exportieren
                            </a>
                        </Button>
                    )}
                </div>
            </div>

            <div className="grid gap-4 md:grid-cols-4">
                <Stat label="Budget" value={chf(summary.totals.budget_cents, true)} />
                <Stat label="Effektive Ausgaben" value={chf(summary.totals.effective_cents, true)} />
                <Stat label="Restbetrag" value={chf(summary.totals.rest_cents, true)} tone={summary.totals.rest_cents < 0 ? 'text-red-600' : ''} />
                <Stat label="Geplante Ausgaben (noch nicht verrechnet)" value={chf(summary.totals.planned_cents, true)} />
            </div>

            <Card>
                <CardHeader className="flex flex-row items-center justify-between gap-4">
                    <CardTitle>Konten</CardTitle>
                    <div className="relative w-64">
                        <Search className="text-muted-foreground absolute top-2.5 left-2 size-4" />
                        <Input className="pl-8" placeholder="Konto suchen …" value={filter} onChange={(e) => setFilter(e.target.value)} aria-label="Konto suchen" />
                    </div>
                </CardHeader>
                <CardContent className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="text-muted-foreground border-b text-left text-xs">
                                <th className="py-2 pr-2 font-medium">Kontonummer</th>
                                <th className="py-2 pr-2 font-medium">Name</th>
                                <th className="py-2 pr-2 text-right font-medium">Budget</th>
                                <th className="py-2 pr-2 text-right font-medium">Effektive Ausgaben</th>
                                <th className="py-2 pr-2 text-right font-medium">Restbetrag</th>
                                <th className="py-2 pr-2 font-medium">Ausgeschöpft</th>
                                <th className="py-2 text-right font-medium">Rechnungen</th>
                            </tr>
                        </thead>
                        {groups.map((g) => (
                            <tbody key={g.cost_center.id}>
                                <tr>
                                    <th colSpan={7} className="pt-4 pb-1 text-left text-sm font-semibold">
                                        {g.cost_center.location ?? g.cost_center.name} <span className="text-muted-foreground font-normal">· Kostenstelle {g.cost_center.code}</span>
                                    </th>
                                </tr>
                                {g.accounts.map((a) => (
                                    <tr key={a.id} className="hover:bg-muted/50 border-b">
                                        <td className="py-1.5 pr-2 font-mono text-xs">
                                            <Link href={`/rechnungskontrolle/${ledger.id}/konten/${a.id}`} className="underline-offset-4 hover:underline">
                                                {a.number}
                                            </Link>
                                        </td>
                                        <td className="py-1.5 pr-2">
                                            <Link href={`/rechnungskontrolle/${ledger.id}/konten/${a.id}`}>{a.name}</Link>
                                        </td>
                                        <td className="py-1.5 pr-2 text-right tabular-nums">{chf(a.budget_cents)}</td>
                                        <td className="py-1.5 pr-2 text-right tabular-nums">{chf(a.effective_cents)}</td>
                                        <td className={`py-1.5 pr-2 text-right tabular-nums ${a.rest_cents < 0 ? 'font-medium text-red-600' : ''}`}>{chf(a.rest_cents)}</td>
                                        <td className="py-1.5 pr-2">
                                            <UsageBar usage={a.usage} />
                                        </td>
                                        <td className="py-1.5 text-right tabular-nums">{a.invoice_count}</td>
                                    </tr>
                                ))}
                                <tr className="font-medium">
                                    <td colSpan={2} className="py-2 pr-2">
                                        Zwischentotal {g.cost_center.short_name}
                                    </td>
                                    <td className="py-2 pr-2 text-right tabular-nums">{chf(g.budget_cents)}</td>
                                    <td className="py-2 pr-2 text-right tabular-nums">{chf(g.effective_cents)}</td>
                                    <td className="py-2 pr-2 text-right tabular-nums">{chf(g.rest_cents)}</td>
                                    <td colSpan={2} />
                                </tr>
                            </tbody>
                        ))}
                        <tfoot>
                            <tr className="border-t-2 font-semibold">
                                <td colSpan={2} className="py-2 pr-2">
                                    Gesamttotal
                                </td>
                                <td className="py-2 pr-2 text-right tabular-nums">{chf(summary.totals.budget_cents)}</td>
                                <td className="py-2 pr-2 text-right tabular-nums">{chf(summary.totals.effective_cents)}</td>
                                <td className="py-2 pr-2 text-right tabular-nums">{chf(summary.totals.rest_cents)}</td>
                                <td colSpan={2} className="py-2">
                                    <UsageBar usage={summary.totals.usage} />
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </CardContent>
            </Card>

            <div className="grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle>Hochrechnung</CardTitle>
                    </CardHeader>
                    <CardContent className="grid grid-cols-2 gap-3 text-sm">
                        <Row label="Stand" value={`${date(f.as_of)} (Tag ${f.days_elapsed} von ${f.days_in_year})`} />
                        <Row label="Budget pro Tag" value={chf(f.budget_per_day_cents, true)} />
                        <Row label="Ausgaben pro Tag bisher" value={chf(f.spent_per_day_cents, true)} />
                        <Row label="Verfügbar pro Tag bis Jahresende" value={chf(f.remaining_per_day_cents, true)} />
                        <Row label="Jahresrechnung (Schätzung)" value={chf(f.projected_cents, true)} />
                        <Row label="Einsparung (geschätzt)" value={chf(f.projected_saving_cents, true)} tone={f.projected_saving_cents < 0 ? 'text-red-600' : 'text-emerald-700'} />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle>Excel-Vorlage</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        {template ? (
                            <>
                                <p>
                                    Export auf Grundlage von <span className="font-medium">{template.original_name}</span> (importiert {date(template.created_at)}). Formate, Formeln und alle übrigen Inhalte bleiben unverändert.
                                </p>
                                <Findings findings={template.findings ?? []} />
                            </>
                        ) : (
                            <p className="text-muted-foreground">Keine Vorlage – zuerst eine Abrechnung importieren.</p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function Stat({ label, value, tone }: { label: string; value: string; tone?: string }) {
    return (
        <div className="rounded-xl border p-4">
            <div className="text-muted-foreground text-xs">{label}</div>
            <div className={`text-xl font-semibold tabular-nums ${tone ?? ''}`}>{value}</div>
        </div>
    );
}

function Row({ label, value, tone }: { label: string; value: string; tone?: string }) {
    return (
        <>
            <div className="text-muted-foreground">{label}</div>
            <div className={`text-right tabular-nums ${tone ?? ''}`}>{value}</div>
        </>
    );
}

function RolloverDialog({ ledger }: { ledger: YearRef }) {
    const { data, setData, post, processing } = useForm({ year: ledger.year + 1 });
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <CalendarPlus className="size-4" /> Neues Jahr
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Neues Rechnungsjahr anlegen</DialogTitle>
                    <DialogDescription>
                        Gleiche Konten und Excel-Vorlage, ohne Rechnungen. Das Budget je Konto kommt aus der Budgeteingabe des neuen Jahres, falls vorhanden. Beim Export werden Kalenderjahr und Jahresanfang angepasst.
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-2">
                    <Label htmlFor="year">Jahr</Label>
                    <Input id="year" type="number" value={data.year} onChange={(e) => setData('year', Number(e.target.value))} />
                </div>
                <DialogFooter>
                    <Button disabled={processing} onClick={() => post(`/rechnungskontrolle/${ledger.id}/neues-jahr`)}>
                        Anlegen
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
