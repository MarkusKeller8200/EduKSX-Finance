import { Findings } from '@/components/findings';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { chf, date } from '@/lib/format';
import { type Finding, type YearRef } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Download } from 'lucide-react';

interface Center {
    id: string;
    code: string;
    name: string;
    short_name: string;
}

interface Row {
    id: string;
    code: string;
    name: string;
    amounts: Record<string, number>;
    previous: Record<string, number>;
    total_cents: number;
    previous_total_cents: number;
    position_count: number;
}

interface Props {
    budget: YearRef;
    overview: { cost_centers: Center[]; accounts: Row[]; totals: Record<string, number> };
    template: { original_name: string; findings: Finding[] | null; created_at: string } | null;
}

export default function BudgetShow({ budget, overview, template }: Props) {
    const total = Object.values(overview.totals).reduce((a, b) => a + b, 0);
    const previous = overview.accounts.reduce((a, r) => a + r.previous_total_cents, 0);
    return (
        <AppLayout breadcrumbs={[{ title: 'Übersicht', href: '/' }, { title: budget.title, href: `/budget/${budget.id}` }]}>
            <Head title={budget.title} />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold">{budget.title}</h1>
                {template && (
                    <Button asChild>
                        <a href={`/budget/${budget.id}/export`}>
                            <Download className="size-4" /> Excel exportieren
                        </a>
                    </Button>
                )}
            </div>
            <Card>
                <CardContent className="overflow-x-auto pt-6">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="text-muted-foreground border-b text-left text-xs">
                                <th className="py-2 pr-2 font-medium">Konto</th>
                                <th className="py-2 pr-2 font-medium">Bezeichnung</th>
                                {overview.cost_centers.map((c) => (
                                    <th key={c.id} className="py-2 pr-2 text-right font-medium">
                                        {c.code} {c.short_name}
                                    </th>
                                ))}
                                <th className="py-2 pr-2 text-right font-medium">Total {budget.year}</th>
                                <th className="py-2 pr-2 text-right font-medium">Budget {budget.year - 1}</th>
                                <th className="py-2 text-right font-medium">Differenz</th>
                            </tr>
                        </thead>
                        <tbody>
                            {overview.accounts.map((r) => {
                                const diff = r.total_cents - r.previous_total_cents;
                                return (
                                    <tr key={r.id} className="hover:bg-muted/50 border-b">
                                        <td className="py-1.5 pr-2 font-mono text-xs">
                                            <Link href={`/budget/${budget.id}/konten/${r.id}`} className="hover:underline">
                                                xx30.{r.code}
                                            </Link>
                                        </td>
                                        <td className="py-1.5 pr-2">
                                            <Link href={`/budget/${budget.id}/konten/${r.id}`}>{r.name}</Link> <span className="text-muted-foreground text-xs">({r.position_count})</span>
                                        </td>
                                        {overview.cost_centers.map((c) => (
                                            <td key={c.id} className="py-1.5 pr-2 text-right tabular-nums">
                                                {chf(r.amounts[c.id] ?? 0)}
                                            </td>
                                        ))}
                                        <td className="py-1.5 pr-2 text-right font-medium tabular-nums">{chf(r.total_cents)}</td>
                                        <td className="text-muted-foreground py-1.5 pr-2 text-right tabular-nums">{chf(r.previous_total_cents)}</td>
                                        <td className={`py-1.5 text-right tabular-nums ${diff > 0 ? 'text-red-600' : diff < 0 ? 'text-emerald-700' : ''}`}>{chf(diff)}</td>
                                    </tr>
                                );
                            })}
                        </tbody>
                        <tfoot>
                            <tr className="border-t-2 font-semibold">
                                <td colSpan={2} className="py-2">
                                    Total
                                </td>
                                {overview.cost_centers.map((c) => (
                                    <td key={c.id} className="py-2 pr-2 text-right tabular-nums">
                                        {chf(overview.totals[c.id] ?? 0)}
                                    </td>
                                ))}
                                <td className="py-2 pr-2 text-right tabular-nums">{chf(total)}</td>
                                <td className="py-2 pr-2 text-right tabular-nums">{chf(previous)}</td>
                                <td className="py-2 text-right tabular-nums">{chf(total - previous)}</td>
                            </tr>
                        </tfoot>
                    </table>
                </CardContent>
            </Card>
            {template && (
                <Card>
                    <CardHeader>
                        <CardTitle>Excel-Vorlage</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <p>
                            Export auf Grundlage von <span className="font-medium">{template.original_name}</span> (importiert {date(template.created_at)}). Alle Blätter (z. B. Hilfstabelle, Lohnkosten, Total), Kommentare und Formate bleiben erhalten; neue Positionen fügen in allen Blättern Zeilen mit den passenden Formeln ein.
                        </p>
                        <Findings findings={template.findings ?? []} />
                    </CardContent>
                </Card>
            )}
        </AppLayout>
    );
}
