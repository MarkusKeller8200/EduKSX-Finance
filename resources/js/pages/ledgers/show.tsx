import { Amount, Facts, Metrics, StateBadge, UsageBar } from '@/components/finance';
import { Findings } from '@/components/findings';
import { FormDialog, MONEY_INPUT } from '@/components/form-dialog';
import AppLayout from '@/layouts/app-layout';
import { chf, date } from '@/lib/format';
import { type Finding, type SharedData, type Summary, type YearRef } from '@/types';
import {
    AlertDialog,
    Button,
    buttonClasses,
    Card,
    CardContent,
    CardHeader,
    Checkbox,
    cn,
    NativeSelect,
    PageHeader,
    SearchField,
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { CalendarPlus, ChartColumn, Download, Plus, WalletCards, Wrench } from '@eduksx/ui/lucide';
import { Link, router, usePage } from '@inertiajs/react';
import { Fragment, useMemo, useState } from 'react';

interface Props {
    ledger: YearRef;
    summary: Summary;
    template: { original_name: string; findings: Finding[] | null; created_at: string } | null;
    has_budget: boolean;
    next_year_exists: boolean;
    cost_centers: { id: string; code: string; name: string }[];
    known_accounts: { code: string; name: string }[];
}

export default function LedgerShow({ ledger, summary, template, has_budget, next_year_exists, cost_centers, known_accounts }: Props) {
    const { can } = usePage<SharedData>().props.auth;
    const [filter, setFilter] = useState('');
    const [critical, setCritical] = useState(false);
    const [dialog, setDialog] = useState<'budget' | 'year' | 'account' | null>(null);
    const groups = useMemo(() => {
        const q = filter.trim().toLowerCase();
        return summary.groups
            .map((g) => ({
                ...g,
                filtered: q !== '' || critical,
                accounts: g.accounts.filter(
                    (a) =>
                        `${a.number} ${a.name} ${a.title}`.toLowerCase().includes(q) &&
                        (!critical || ['over', 'unfunded', 'warning'].includes(a.state)),
                ),
            }))
            .filter((g) => g.accounts.length > 0);
    }, [filter, critical, summary.groups]);
    const { totals, forecast: f } = summary;

    return (
        <AppLayout title={ledger.title} current={`ledger-${ledger.id}`} breadcrumbs={[{ label: 'Kostenkontrolle' }, { label: String(ledger.year) }]}>
            <PageHeader
                title={ledger.title}
                description={`Beträge in CHF, Stand ${date(f.as_of)}`}
                actions={
                    <>
                        {can.write && has_budget && (
                            <Button variant="outline" icon={<WalletCards />} onClick={() => setDialog('budget')}>
                                Budget übernehmen
                            </Button>
                        )}
                        {can.import && (
                            <Button variant="outline" icon={<Plus />} onClick={() => setDialog('account')}>
                                Konto anlegen
                            </Button>
                        )}
                        {can.import && !next_year_exists && (
                            <Button variant="outline" icon={<CalendarPlus />} onClick={() => setDialog('year')}>
                                Neues Jahr
                            </Button>
                        )}
                        <Link href={`/auswertung/${ledger.id}`} className={buttonClasses({ variant: 'outline' })}>
                            <ChartColumn aria-hidden="true" /> Auswertung
                        </Link>
                        {template && (
                            <a href={`/rechnungskontrolle/${ledger.id}/export`} className={buttonClasses()}>
                                <Download aria-hidden="true" /> Excel exportieren
                            </a>
                        )}
                    </>
                }
            />

            <Metrics
                items={[
                    { label: 'Kredit (Budget und Nachträge)', value: chf(totals.credit_cents) },
                    { label: 'Ausgegeben', value: chf(totals.effective_cents) },
                    { label: 'Verpflichtet, noch offen', value: chf(totals.open_cents) },
                    { label: 'Verfügbar', value: <Amount cents={totals.available_cents} /> },
                ]}
            />

            <Card>
                <CardHeader title="Konten" description="Verfügbar ist der Kredit abzüglich der Ausgaben und der offenen Verpflichtungen." />
                <CardContent className="grid gap-4">
                    <div className="flex flex-wrap items-center gap-4">
                        <div className="w-full max-w-sm">
                            <SearchField
                                aria-label="Konto suchen"
                                placeholder="Konto suchen, Nummer oder Name"
                                value={filter}
                                onValueChange={setFilter}
                            />
                        </div>
                        <Checkbox label="Nur Konten mit wenig Spielraum" checked={critical} onChange={(e) => setCritical(e.target.checked)} />
                    </div>
                    <Table scrollLabel="Konten">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Konto</TableHead>
                                <TableHead>Stand</TableHead>
                                <TableHead numeric>Budget</TableHead>
                                <TableHead numeric>Nachträge</TableHead>
                                <TableHead numeric>Ausgegeben</TableHead>
                                <TableHead numeric>Offen</TableHead>
                                <TableHead numeric>Verfügbar</TableHead>
                                <TableHead>Ausgeschöpft</TableHead>
                                <TableHead numeric>Rechnungen</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {groups.length === 0 && <TableEmpty colSpan={9}>Kein Konto passt zur Auswahl.</TableEmpty>}
                            {groups.map((g) => (
                                <Fragment key={g.cost_center.id}>
                                    <TableRow className="bg-muted/50 font-medium">
                                        <TableCell colSpan={2}>
                                            {g.cost_center.code} {g.cost_center.location ?? g.cost_center.name}
                                        </TableCell>
                                        {g.filtered ? (
                                            <TableCell colSpan={7} />
                                        ) : (
                                            <>
                                                <TableCell numeric>{chf(g.budget_cents)}</TableCell>
                                                <TableCell numeric>{chf(g.supplement_cents)}</TableCell>
                                                <TableCell numeric>{chf(g.effective_cents)}</TableCell>
                                                <TableCell numeric>{chf(g.open_cents)}</TableCell>
                                                <TableCell numeric>
                                                    <Amount cents={g.available_cents} />
                                                </TableCell>
                                                <TableCell colSpan={2} />
                                            </>
                                        )}
                                    </TableRow>
                                    {g.accounts.map((a) => (
                                        <TableRow key={a.id}>
                                            <TableCell className="min-w-56">
                                                <Link href={`/rechnungskontrolle/${ledger.id}/konten/${a.id}`}>{a.name}</Link>
                                                <div className="text-muted-foreground font-mono text-xs">{a.number}</div>
                                            </TableCell>
                                            <TableCell>
                                                <StateBadge state={a.state} label={a.state_label} />
                                            </TableCell>
                                            <TableCell numeric>{chf(a.budget_cents)}</TableCell>
                                            <TableCell numeric>{a.supplement_cents === 0 ? '' : chf(a.supplement_cents)}</TableCell>
                                            <TableCell numeric>{chf(a.effective_cents)}</TableCell>
                                            <TableCell numeric>{a.open_cents === 0 ? '' : chf(a.open_cents)}</TableCell>
                                            <TableCell numeric>
                                                <Amount cents={a.available_cents} />
                                            </TableCell>
                                            <TableCell>
                                                <UsageBar
                                                    usage={a.credit_cents > 0 ? (a.effective_cents + a.open_cents) / a.credit_cents : null}
                                                    state={a.state}
                                                />
                                            </TableCell>
                                            <TableCell numeric>{a.invoice_count}</TableCell>
                                        </TableRow>
                                    ))}
                                </Fragment>
                            ))}
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell colSpan={2}>Total Ausgaben</TableCell>
                                <TableCell numeric>{chf(totals.budget_cents)}</TableCell>
                                <TableCell numeric>{chf(totals.supplement_cents)}</TableCell>
                                <TableCell numeric>{chf(totals.effective_cents)}</TableCell>
                                <TableCell numeric>{chf(totals.open_cents)}</TableCell>
                                <TableCell numeric>
                                    <Amount cents={totals.available_cents} />
                                </TableCell>
                                <TableCell colSpan={2} />
                            </TableRow>
                            {summary.income && (
                                <TableRow>
                                    <TableCell colSpan={2}>Total Erträge</TableCell>
                                    <TableCell numeric>{chf(summary.income.budget_cents)}</TableCell>
                                    <TableCell />
                                    <TableCell numeric>{chf(summary.income.effective_cents)}</TableCell>
                                    <TableCell colSpan={4} />
                                </TableRow>
                            )}
                        </TableFooter>
                    </Table>
                </CardContent>
            </Card>

            <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
                <Card>
                    <CardHeader
                        title="Hochrechnung"
                        description="Schreibt die bisherigen Ausgaben gleichmässig bis Ende Jahr fort. Einmalige grosse Ausgaben verzerren die Schätzung."
                    />
                    <CardContent>
                        <Facts
                            items={[
                                ['Stand', `${date(f.as_of)}, Tag ${f.days_elapsed} von ${f.days_in_year}`],
                                ['Budget pro Tag', chf(f.budget_per_day_cents)],
                                ['Ausgaben pro Tag bisher', chf(f.spent_per_day_cents)],
                                ['Verfügbar pro Tag bis Jahresende', <Amount cents={f.remaining_per_day_cents} />],
                                ['Geschätzte Ausgaben Ende Jahr', chf(f.projected_cents)],
                                ['Abweichung zum Budget', <Amount cents={f.projected_saving_cents} />],
                            ]}
                        />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader
                        title="Excel-Vorlage"
                        description={
                            template
                                ? `${template.original_name}, importiert ${date(template.created_at)}. Formate und übrige Inhalte bleiben beim Export unverändert, fehlerhafte Formeln repariert er.`
                                : 'Keine Vorlage vorhanden. Der Export braucht zuerst einen Import.'
                        }
                    />
                    {template && (
                        <CardContent>
                            <Findings findings={template.findings ?? []} />
                            <Link
                                href={`/rechnungskontrolle/${ledger.id}/formeln`}
                                className={cn(buttonClasses({ variant: 'outline', size: 'sm' }), 'mt-4')}
                            >
                                <Wrench aria-hidden="true" /> Reparierte Formeln ansehen
                            </Link>
                        </CardContent>
                    )}
                </Card>
            </div>

            <AlertDialog
                open={dialog === 'budget'}
                onOpenChange={() => setDialog(null)}
                title={`Budget ${ledger.year} übernehmen?`}
                description="Die Budgetbeträge aller Konten werden mit den Werten aus der Budgeteingabe überschrieben."
                confirmLabel="Übernehmen"
                tone="default"
                onConfirm={() =>
                    router.post(`/rechnungskontrolle/${ledger.id}/budget-uebernehmen`, {}, { preserveScroll: true, onFinish: () => setDialog(null) })
                }
            />
            {dialog === 'account' && (
                <FormDialog
                    title="Konto anlegen"
                    description="Der Excel-Export ergänzt dafür ein Blatt im Aufbau der bestehenden Konten und eine Zeile in der Übersicht."
                    submitLabel="Anlegen"
                    url={`/rechnungskontrolle/${ledger.id}/konten`}
                    initial={{ cost_center_id: '', code: '', name: '', budget: '' }}
                    fields={[
                        {
                            name: 'cost_center_id',
                            label: 'Kostenstelle',
                            required: true,
                            render: (value, set) => (
                                <NativeSelect value={value} onChange={(e) => set(e.target.value)}>
                                    <option value="">Bitte wählen</option>
                                    {cost_centers.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.code} {c.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            ),
                        },
                        {
                            name: 'code',
                            label: 'Sachkonto',
                            required: true,
                            hint: 'Zum Beispiel 3104.00',
                            input: { maxLength: 7, list: 'bekannte-sachkonten', autoComplete: 'off' },
                        },
                        { name: 'name', label: 'Bezeichnung', hint: 'Leer lassen, wenn das Sachkonto schon besteht', input: { maxLength: 200 } },
                        { name: 'budget', label: 'Budget (CHF)', hint: 'Leer lassen, wenn das Budget beschlossen ist', input: MONEY_INPUT },
                    ]}
                    onClose={() => setDialog(null)}
                />
            )}
            <datalist id="bekannte-sachkonten">
                {known_accounts.map((a) => (
                    <option key={a.code} value={a.code}>
                        {a.name}
                    </option>
                ))}
            </datalist>
            {dialog === 'year' && (
                <FormDialog
                    title="Neues Rechnungsjahr anlegen"
                    description="Gleiche Konten und Excel-Vorlage, ohne Rechnungen. Das Budget je Konto kommt aus der Budgeteingabe des neuen Jahres, falls vorhanden."
                    submitLabel="Anlegen"
                    url={`/rechnungskontrolle/${ledger.id}/neues-jahr`}
                    initial={{ year: ledger.year + 1 }}
                    fields={[{ name: 'year', label: 'Jahr', required: true, input: { type: 'number', min: 2000, max: 2100 } }]}
                    onClose={() => setDialog(null)}
                />
            )}
        </AppLayout>
    );
}
