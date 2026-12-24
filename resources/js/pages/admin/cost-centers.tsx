import { FormDialog } from '@/components/form-dialog';
import AppLayout from '@/layouts/app-layout';
import {
    Badge,
    Card,
    CardContent,
    IconButton,
    NativeSelect,
    PageHeader,
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { Pencil } from '@eduksx/ui/lucide';
import { useState } from 'react';

interface CostCenter {
    id: string;
    code: string;
    name: string;
    short_name: string;
    function_code: string | null;
    lock_version: number;
}

export default function CostCenters({ cost_centers, functions }: { cost_centers: CostCenter[]; functions: Record<string, string> }) {
    const [editing, setEditing] = useState<CostCenter | null>(null);
    return (
        <AppLayout
            title="Kostenstellen"
            current="admin-cost-centers"
            breadcrumbs={[{ label: 'Administration', href: '/admin' }, { label: 'Kostenstellen' }]}
        >
            <PageHeader
                title="Kostenstellen"
                description="Kostenstellen kommen aus dem Excel-Import. Mit der Funktion nach HRM2 lassen sie sich in der Auswertung gliedern."
            />
            <Card>
                <CardContent className="pt-5">
                    <Table scrollLabel="Kostenstellen">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nummer</TableHead>
                                <TableHead>Name</TableHead>
                                <TableHead>Kürzel</TableHead>
                                <TableHead>Funktion</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktionen</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {cost_centers.length === 0 && <TableEmpty colSpan={5}>Noch keine Kostenstellen importiert.</TableEmpty>}
                            {cost_centers.map((c) => (
                                <TableRow key={c.id}>
                                    <TableCell className="font-mono">{c.code}</TableCell>
                                    <TableCell>{c.name}</TableCell>
                                    <TableCell>{c.short_name}</TableCell>
                                    <TableCell>
                                        {c.function_code ? (
                                            `${c.function_code} ${functions[c.function_code] ?? ''}`
                                        ) : (
                                            <Badge variant="warning">Fehlt</Badge>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <IconButton
                                            size="icon-sm"
                                            variant="ghost"
                                            label={`Kostenstelle ${c.code} bearbeiten`}
                                            icon={<Pencil />}
                                            onClick={() => setEditing(c)}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
            {editing && (
                <FormDialog
                    title={`Kostenstelle ${editing.code}`}
                    submitLabel="Speichern"
                    method="patch"
                    url={`/admin/kostenstellen/${editing.id}`}
                    initial={{
                        name: editing.name,
                        short_name: editing.short_name,
                        function_code: editing.function_code ?? '',
                        lock_version: editing.lock_version,
                    }}
                    fields={[
                        { name: 'name', label: 'Name', required: true, input: { maxLength: 120 } },
                        { name: 'short_name', label: 'Kürzel', required: true, input: { maxLength: 40 } },
                        {
                            name: 'function_code',
                            label: 'Funktion nach HRM2',
                            render: (value, set) => (
                                <NativeSelect value={value} onChange={(e) => set(e.target.value)}>
                                    <option value="">Nicht zugeordnet</option>
                                    {Object.entries(functions).map(([code, name]) => (
                                        <option key={code} value={code}>
                                            {code} {name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            ),
                        },
                    ]}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}
