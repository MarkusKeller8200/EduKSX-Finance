import { AmountBars } from '@/components/charts';
import { Amount, Metrics } from '@/components/finance';
import { Findings } from '@/components/findings';
import { FormDialog, type FormField, MONEY_INPUT } from '@/components/form-dialog';
import AppLayout from '@/layouts/app-layout';
import { centsToInput, chf, date } from '@/lib/format';
import { type Finding, type SharedData } from '@/types';
import {
    Alert,
    Badge,
    Button,
    buttonClasses,
    Card,
    CardContent,
    CardHeader,
    cn,
    DeleteButton,
    Field,
    IconButton,
    NativeSelect,
    normalizeSearch,
    PageHeader,
    SearchField,
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { Download, Pencil, Plus } from '@eduksx/ui/lucide';
import { router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

interface Row {
    type: 'group' | 'line' | 'project' | 'closing' | 'total' | 'subtotal';
    level: number;
    code: string | null;
    name: string;
    /** Beträge in Rappen, Prozente als Text */
    cells: (number | string | null)[];
    /** Zeile zum Bearbeiten; leer bei Summen */
    line: string | null;
    note?: string | null;
    /** Angabe zum Bearbeiten, z. B. Einwohnerzahl */
    input?: string;
}

interface Input {
    name: string;
    /** Spalten mit einem Wert: 0 Jahr, 1 Vergleich, 2 Vorjahr */
    columns: number[];
    cents: [number | null, number | null, number | null];
    lock_version: number | null;
}

interface Line {
    section: string;
    cents: [number | null, number | null, number | null];
    note: string | null;
    lock_version: number;
}

interface Code {
    code: string;
    name: string;
}

interface ChartRow {
    label: string;
    current_cents: number;
    compare_cents: number;
}

interface Charts {
    expense: ChartRow[];
    income: ChartRow[];
    functions: ChartRow[];
    years: { label: string; expense_cents: number; income_cents: number; net_investment_cents: number }[];
}

interface Props {
    statement: {
        id: string;
        title: string;
        entity: string;
        kind: 'budget' | 'accounts';
        original_name: string;
        imported_at: string | null;
        edited_at: string | null;
        findings: Finding[];
        checks_passed: number;
        lock_version: number;
    };
    columns: [string, string, string];
    views: Record<string, string>;
    charts: Charts | null;
    table: { key: string; title: string; subtitle: string; columns: { group: string | null; label: string }[]; rows: Row[] } | null;
    lines: Record<string, Line>;
    inputs: Record<string, Input>;
    totals: Record<'expense' | 'income' | 'result' | 'net_investment', [number, number, number]>;
    checks: { label: string; difference_cents: number }[];
    institutions: Code[];
    dimensions: Code[];
    has_balance: boolean;
}

/** Zeilen, die zum Suchtext passen, mit den Überschriften darüber */
function filterRows(rows: Row[], query: string): Row[] {
    const words = normalizeSearch(query).split(/\s+/).filter(Boolean);
    if (words.length === 0) return rows;
    const shown = new Set<Row>();
    let path: Row[] = [];
    for (const row of rows) {
        path = [...path.filter((p) => p.level < row.level), row];
        const text = normalizeSearch(`${row.code ?? ''} ${row.name} ${row.note ?? ''}`);
        if (row.type !== 'total' && row.type !== 'subtotal' && words.every((w) => text.includes(w))) path.forEach((p) => shown.add(p));
    }
    return rows.filter((r) => shown.has(r));
}

/** Grafiken: links die Sachgruppen, rechts Aufgaben und Verlauf */
function StatementCharts({ charts, columns }: { charts: Charts; columns: Props['columns'] }) {
    const compared = (title: string, rows: ChartRow[]) =>
        rows.length > 0 && (
            <AmountBars
                title={title}
                valueLabel={columns[0]}
                secondaryLabel={columns[1]}
                data={rows.map((r) => ({ label: r.label, cents: r.current_cents, secondary_cents: r.compare_cents }))}
            />
        );
    return (
        <div className="grid grid-cols-1 items-start gap-10 xl:grid-cols-2">
            <div className="grid gap-10">
                {compared('Aufwand nach Sachgruppen', charts.expense)}
                {compared('Ertrag nach Sachgruppen', charts.income)}
            </div>
            <div className="grid gap-10">
                <AmountBars
                    title="Aufwand und Ertrag im Vergleich"
                    valueLabel="Aufwand"
                    secondaryLabel="Ertrag"
                    data={charts.years.map((y) => ({ label: y.label, cents: y.expense_cents, secondary_cents: y.income_cents }))}
                />
                <AmountBars
                    title="Nettoinvestitionen im Vergleich"
                    valueLabel="Nettoinvestitionen"
                    data={charts.years.map((y) => ({ label: y.label, cents: y.net_investment_cents }))}
                />
                {compared('Nettoaufwand nach Aufgaben, ohne Finanzen und Steuern', charts.functions)}
            </div>
        </div>
    );
}

export default function StatementShow({
    statement,
    columns,
    views,
    charts,
    table,
    lines,
    inputs,
    totals,
    checks,
    institutions,
    dimensions,
    has_balance,
}: Props) {
    const { can } = usePage<SharedData>().props.auth;
    const [query, setQuery] = useState('');
    const [editing, setEditing] = useState<Row | null>(null);
    const [adding, setAdding] = useState(false);
    const url = `/schulgemeinde/${statement.id}`;
    const rows = useMemo(() => filterRows(table?.rows ?? [], query), [table, query]);
    const heads = table?.columns ?? [];
    const grouped = heads.some((c) => c.group !== null);
    const hasNotes = table?.key.startsWith('notes_') ?? false;
    const editable = can.write && (table?.rows.some((r) => r.line || r.input) ?? false);
    const line = editing?.line ? lines[editing.line] : undefined;
    const input = editing?.input ? inputs[editing.input] : undefined;
    const isBalance = line?.section === 'balance';

    const amountFields: FormField[] = isBalance
        ? [
              { name: 'compare', label: 'Anfang des Jahres (CHF)', input: MONEY_INPUT },
              { name: 'current', label: 'Ende des Jahres (CHF)', input: MONEY_INPUT },
          ]
        : [
              { name: 'current', label: `${columns[0]} (CHF)`, input: MONEY_INPUT },
              { name: 'compare', label: `${columns[1]} (CHF)`, input: MONEY_INPUT },
              { name: 'prior', label: `${columns[2]} (CHF)`, input: MONEY_INPUT },
          ];
    const noteField: FormField = {
        name: 'note',
        label: 'Begründung der Abweichung',
        hint: `Unterschied zwischen ${columns[0]} und ${columns[1]}. Bitte keine Namen von Personen.`,
        long: true,
    };
    const codeSelect = (options: Code[], empty: string): FormField['render'] =>
        function Select(value, set) {
            return (
                <NativeSelect value={value} onChange={(e) => set(e.target.value)}>
                    <option value="">{empty}</option>
                    {options.map((o) => (
                        <option key={o.code} value={o.code}>
                            {o.code} {o.name}
                        </option>
                    ))}
                </NativeSelect>
            );
        };

    return (
        <AppLayout
            title={statement.title}
            current={`statement-${statement.id}`}
            breadcrumbs={[{ label: 'Schulgemeinde' }, { label: statement.title }]}
        >
            <PageHeader
                title={statement.title}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        {statement.entity}
                        {statement.edited_at ? (
                            <Badge variant="warning">Bearbeitet am {date(statement.edited_at)}</Badge>
                        ) : (
                            <Badge variant="secondary">Wie im PDF</Badge>
                        )}
                    </span>
                }
                actions={
                    <>
                        {can.write && (
                            <Button icon={<Plus />} variant="outline" onClick={() => setAdding(true)}>
                                Zeile hinzufügen
                            </Button>
                        )}
                        <a href={`${url}/excel/export`} className={buttonClasses({ variant: 'outline' })}>
                            <Download aria-hidden="true" /> Excel
                        </a>
                        <a href={`${url}/export`} className={buttonClasses({ variant: 'outline' })}>
                            <Download aria-hidden="true" /> Tabellen als PDF
                        </a>
                        <a href={`${url}/export?umfang=vollstaendig`} className={buttonClasses()}>
                            <Download aria-hidden="true" /> Ganzes Dokument als PDF
                        </a>
                    </>
                }
            />
            {statement.edited_at && (
                <Alert variant="info" title="Die Zahlen weichen vom eingelesenen PDF ab">
                    Das ganze Dokument enthält weiterhin die ursprünglichen Seiten mit Bericht, Anträgen und Beschlüssen. Ein Hinweisblatt nennt diese
                    Seiten, die Tabellen sind als Entwurf bezeichnet.
                </Alert>
            )}
            {checks.length > 0 && (
                <Alert variant="warning" title="Diese Teile passen noch nicht zusammen">
                    <ul className="list-disc pl-5">
                        {checks.map((c) => (
                            <li key={c.label}>
                                {c.label}: Unterschied {chf(c.difference_cents, true)}
                            </li>
                        ))}
                    </ul>
                </Alert>
            )}
            <Metrics
                items={[
                    { label: 'Aufwand', value: chf(totals.expense[0]) },
                    { label: 'Ertrag', value: chf(totals.income[0]) },
                    { label: totals.result[0] < 0 ? 'Aufwandüberschuss' : 'Ertragsüberschuss', value: <Amount cents={totals.result[0]} /> },
                    { label: 'Nettoinvestitionen', value: chf(totals.net_investment[0]) },
                ]}
            />
            <Card>
                <CardContent className="grid gap-4 pt-5">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Ansicht">
                            <NativeSelect
                                value={charts ? 'grafiken' : (table?.key ?? '')}
                                onChange={(e) => router.get(url, { ansicht: e.target.value }, { preserveScroll: true, preserveState: true })}
                            >
                                {Object.entries(views).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        {!charts && (
                            <Field label="Suchen">
                                <SearchField value={query} onValueChange={setQuery} placeholder="Nummer oder Bezeichnung" />
                            </Field>
                        )}
                    </div>
                    {charts && <StatementCharts charts={charts} columns={columns} />}
                    {!charts && (
                        <Table scrollLabel={table ? `${table.title}, ${table.subtitle}` : 'Tabelle'}>
                            <TableHeader>
                                {grouped && (
                                    <TableRow>
                                        <TableHead colSpan={2} />
                                        {heads
                                            .filter((_, i) => i % 2 === 0)
                                            .map((c) => (
                                                <TableHead key={c.group} colSpan={2} scope="colgroup" className="text-right">
                                                    {c.group}
                                                </TableHead>
                                            ))}
                                        {editable && <TableHead />}
                                    </TableRow>
                                )}
                                <TableRow>
                                    <TableHead>Nummer</TableHead>
                                    <TableHead>Bezeichnung</TableHead>
                                    {heads.map((c, i) => (
                                        <TableHead key={i} numeric>
                                            {c.label}
                                        </TableHead>
                                    ))}
                                    {hasNotes && <TableHead>Begründung</TableHead>}
                                    {editable && (
                                        <TableHead>
                                            <span className="sr-only">Bearbeiten</span>
                                        </TableHead>
                                    )}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.length === 0 && (
                                    <TableEmpty colSpan={heads.length + 2 + (hasNotes ? 1 : 0) + (editable ? 1 : 0)}>
                                        Keine Zeilen gefunden.
                                    </TableEmpty>
                                )}
                                {rows.map((r, i) => (
                                    <TableRow key={i} className={cn(['group', 'total', 'subtotal'].includes(r.type) && 'bg-muted/40 font-medium')}>
                                        <TableCell className="whitespace-nowrap tabular-nums">{r.code}</TableCell>
                                        <TableCell className={cn('min-w-56', r.type === 'project' && 'pl-6')}>{r.name}</TableCell>
                                        {r.cells.map((c, j) => (
                                            <TableCell key={j} numeric>
                                                {typeof c === 'string' ? c : <Amount cents={c} />}
                                            </TableCell>
                                        ))}
                                        {hasNotes && <TableCell className="min-w-72">{r.note}</TableCell>}
                                        {editable && (
                                            <TableCell>
                                                {(r.line || (r.input && inputs[r.input])) && (
                                                    <IconButton
                                                        size="sm"
                                                        variant="ghost"
                                                        label={`${r.code ?? ''} ${r.name} bearbeiten`}
                                                        icon={<Pencil />}
                                                        onClick={() => setEditing(r)}
                                                    />
                                                )}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    {can.write && !editable && !charts && (
                        <p className="text-muted-foreground text-sm">
                            Diese Ansicht ist gerechnet. Bearbeitet wird in den Ansichten mit Einzelkonten.
                        </p>
                    )}
                    {editable && table?.key.endsWith('_function') && (
                        <p className="text-muted-foreground text-sm">
                            Konten ohne Stift fassen mehrere Institutionen zusammen. Sie lassen sich in der Ansicht nach Institutionen bearbeiten.
                        </p>
                    )}
                </CardContent>
            </Card>
            <Card>
                <CardHeader
                    title="Eingelesene Datei"
                    description={`${statement.original_name}, eingelesen am ${date(statement.imported_at)}. ${statement.checks_passed} gedruckte Totale stimmten mit den Einzelbeträgen überein.`}
                    action={
                        <a href={`${url}/original/export`} className={buttonClasses({ variant: 'outline', size: 'sm' })}>
                            <Download aria-hidden="true" /> Original
                        </a>
                    }
                />
                <CardContent className="grid gap-4">
                    <Findings findings={statement.findings} title="Prüfung der Datei" />
                    {can.import && (
                        <div>
                            <DeleteButton
                                itemKind="Abschluss mit allen Änderungen"
                                itemName={statement.title}
                                onDelete={() => router.delete(url, { data: { lock_version: statement.lock_version } })}
                            />
                        </div>
                    )}
                </CardContent>
            </Card>
            {editing?.input && input && (
                <FormDialog
                    title={input.name}
                    description="Diese Angabe lässt sich nicht aus den Einzelbeträgen rechnen."
                    submitLabel="Speichern"
                    method="patch"
                    url={`${url}/angaben/${editing.input}`}
                    initial={{
                        current: centsToInput(input.cents[0]),
                        compare: centsToInput(input.cents[1]),
                        prior: centsToInput(input.cents[2]),
                        lock_version: input.lock_version,
                    }}
                    fields={(['current', 'compare', 'prior'] as const)
                        .map((name, i) => ({ name, label: columns[i] ?? '', input: MONEY_INPUT, shown: input.columns.includes(i) }))
                        .filter((f) => f.shown)}
                    onClose={() => setEditing(null)}
                />
            )}
            {editing && line && (
                <FormDialog
                    title={`${editing.code ?? ''} ${editing.name}`}
                    description={
                        <span className="grid gap-3">
                            {line.section.endsWith('_dim')
                                ? 'Die Zeile der Institution ändert sich um dieselbe Differenz, sofern das Konto dort eindeutig ist.'
                                : isBalance
                                  ? 'Aktiven positiv, Passiven negativ.'
                                  : 'Aufwand und Ertrag werden beide positiv erfasst. Leer bedeutet kein Betrag.'}
                            <span>
                                <DeleteButton
                                    itemKind="Zeile"
                                    itemName={`${editing.code ?? ''} ${editing.name}`}
                                    onDelete={() =>
                                        router.delete(`/schulgemeinde/zeilen/${editing.line}`, {
                                            data: { lock_version: line.lock_version },
                                            preserveScroll: true,
                                            onSuccess: () => setEditing(null),
                                        })
                                    }
                                />
                            </span>
                        </span>
                    }
                    submitLabel="Speichern"
                    method="patch"
                    url={`/schulgemeinde/zeilen/${editing.line}`}
                    initial={{
                        current: centsToInput(line.cents[0]),
                        compare: centsToInput(line.cents[1]),
                        prior: centsToInput(line.cents[2]),
                        lock_version: line.lock_version,
                        ...(isBalance || line.section.endsWith('_dim') ? {} : { note: line.note }),
                    }}
                    fields={isBalance || line.section.endsWith('_dim') ? amountFields : [...amountFields, noteField]}
                    onClose={() => setEditing(null)}
                />
            )}
            {adding && (
                <FormDialog
                    title="Zeile hinzufügen"
                    submitLabel="Hinzufügen"
                    url={`${url}/zeilen`}
                    initial={{
                        account_code: '',
                        account_name: '',
                        institution_code: '',
                        dimension_code: '',
                        project_code: '',
                        project_name: '',
                        current: '',
                        compare: '',
                        prior: '',
                        note: '',
                    }}
                    fields={[
                        {
                            name: 'account_code',
                            label: 'Konto',
                            required: true,
                            hint: `3 Aufwand, 4 Ertrag, 5 bis 8 Investitionen${has_balance ? ', 1 und 2 Bilanz' : ''}. Zum Beispiel 3104.00`,
                            input: { maxLength: 7, inputMode: 'decimal' },
                        },
                        {
                            name: 'account_name',
                            label: 'Bezeichnung des Kontos',
                            hint: 'Nur nötig, wenn das Konto im Dokument neu ist',
                            input: { maxLength: 300 },
                        },
                        {
                            name: 'institution_code',
                            label: 'Institution',
                            hint: has_balance ? 'Bei Bilanzkonten leer lassen' : undefined,
                            render: codeSelect(institutions, 'Bitte wählen'),
                        },
                        ...(dimensions.length > 0
                            ? [
                                  {
                                      name: 'dimension_code',
                                      label: 'Dimension',
                                      hint: 'Nur für Institutionen mit Dimensionen',
                                      render: (value: string, set: (v: string) => void) => (
                                          <NativeSelect value={value} onChange={(e) => set(e.target.value)}>
                                              <option value="">Keine</option>
                                              {dimensions.map((d) => (
                                                  <option key={d.code} value={d.code.split('/')[1]}>
                                                      {d.code} {d.name}
                                                  </option>
                                              ))}
                                          </NativeSelect>
                                      ),
                                  },
                              ]
                            : []),
                        { name: 'project_code', label: 'Vorhaben', hint: 'Nur für Investitionen, zum Beispiel INV00123', input: { maxLength: 20 } },
                        { name: 'project_name', label: 'Bezeichnung des Vorhabens', input: { maxLength: 300 } },
                        { name: 'current', label: `${columns[0]} (CHF)`, input: MONEY_INPUT },
                        { name: 'compare', label: `${columns[1]} (CHF)`, input: MONEY_INPUT },
                        { name: 'prior', label: `${columns[2]} (CHF)`, input: MONEY_INPUT },
                        noteField,
                    ]}
                    onClose={() => setAdding(false)}
                />
            )}
        </AppLayout>
    );
}
