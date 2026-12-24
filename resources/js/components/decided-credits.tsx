import { Amount } from '@/components/finance';
import { DECISION_FIELDS, FormDialog, MONEY_INPUT } from '@/components/form-dialog';
import { date } from '@/lib/format';
import { type DecidedCredit } from '@/types';
import {
    Button,
    Card,
    CardContent,
    CardHeader,
    DeleteButton,
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    todayIso,
} from '@eduksx/ui';
import { Plus } from '@eduksx/ui/lucide';
import { router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    /** «Nachtragskredit» oder «Zusatzkredit» */
    kind: string;
    description: string;
    credits: DecidedCredit[];
    storeUrl: string;
    deleteBase: string;
    editable: boolean;
}

/** Zusätzliche Kredite mit Beschluss: Nachtragskredite je Konto und Zusatzkredite zu einem Verpflichtungskredit */
export function DecidedCredits({ kind, description, credits, storeUrl, deleteBase, editable }: Props) {
    const [open, setOpen] = useState(false);
    return (
        <Card>
            <CardHeader
                title={`${kind}e`}
                description={description}
                action={
                    editable && (
                        <Button variant="outline" size="sm" icon={<Plus />} onClick={() => setOpen(true)}>
                            {kind} erfassen
                        </Button>
                    )
                }
            />
            <CardContent>
                <Table scrollLabel={`${kind}e`}>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Beschluss vom</TableHead>
                            <TableHead>Durch</TableHead>
                            <TableHead>Nummer</TableHead>
                            <TableHead>Begründung</TableHead>
                            <TableHead numeric>Betrag</TableHead>
                            {editable && (
                                <TableHead>
                                    <span className="sr-only">Aktionen</span>
                                </TableHead>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {credits.length === 0 && <TableEmpty colSpan={editable ? 6 : 5}>Keine {kind}e erfasst.</TableEmpty>}
                        {credits.map((c) => (
                            <TableRow key={c.id}>
                                <TableCell>{date(c.decided_on)}</TableCell>
                                <TableCell>{c.decided_by}</TableCell>
                                <TableCell>{c.decision_ref}</TableCell>
                                <TableCell>{c.reason}</TableCell>
                                <TableCell numeric>
                                    <Amount cents={c.amount_cents} />
                                </TableCell>
                                {editable && (
                                    <TableCell className="text-right">
                                        <DeleteButton
                                            iconOnly
                                            size="sm"
                                            itemKind={kind}
                                            itemName={`vom ${date(c.decided_on)}`}
                                            onDelete={() =>
                                                router.delete(`${deleteBase}/${c.id}`, {
                                                    data: { lock_version: c.lock_version },
                                                    preserveScroll: true,
                                                })
                                            }
                                        />
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </CardContent>
            {open && (
                <FormDialog
                    title={`${kind} erfassen`}
                    submitLabel="Erfassen"
                    url={storeUrl}
                    initial={{ amount: '', decided_on: todayIso(), decided_by: '', decision_ref: '', reason: '' }}
                    fields={[
                        { name: 'amount', label: 'Betrag (CHF)', required: true, input: MONEY_INPUT },
                        ...DECISION_FIELDS,
                        { name: 'reason', label: 'Begründung', required: true, long: true },
                    ]}
                    onClose={() => setOpen(false)}
                />
            )}
        </Card>
    );
}
