import { FormDialog } from '@/components/form-dialog';
import AppLayout from '@/layouts/app-layout';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Card,
    CardContent,
    CopyField,
    formatDateTime,
    MoreMenu,
    NativeSelect,
    PageHeader,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { UserPlus } from '@eduksx/ui/lucide';
import { router } from '@inertiajs/react';
import { useState } from 'react';

interface Account {
    id: string;
    name: string;
    email: string;
    role: string;
    role_label: string;
    second_factor: boolean;
    disabled: boolean;
    last_login_at: string | null;
    self: boolean;
}

interface Props {
    accounts: Account[];
    roles: { value: string; label: string }[];
    new_password: { email: string; password: string } | null;
}

type Action = 'password' | 'factor' | 'disable' | 'enable';

export default function Accounts({ accounts, roles, new_password }: Props) {
    const [creating, setCreating] = useState(false);
    const [action, setAction] = useState<{ type: Action; account: Account } | null>(null);
    const options = { preserveScroll: true, onFinish: () => setAction(null) };
    const url = (a: Account) => `/admin/konten/${a.id}`;
    const texts: Record<Action, { title: string; description: string; confirm: string; run: (a: Account) => void; tone: 'default' | 'destructive' }> =
        {
            password: {
                title: 'Neues Passwort setzen?',
                description: 'Das bisherige Passwort gilt nicht mehr, laufende Sitzungen enden. Das neue Passwort erscheint einmal zum Weitergeben.',
                confirm: 'Passwort setzen',
                tone: 'default',
                run: (a) => router.post(`${url(a)}/passwort`, {}, options),
            },
            factor: {
                title: 'Zweiten Faktor zurücksetzen?',
                description:
                    'Zuerst sicherstellen, dass die Anfrage wirklich von dieser Person kommt. Sie richtet den zweiten Faktor danach neu ein.',
                confirm: 'Zurücksetzen',
                tone: 'destructive',
                run: (a) => router.delete(`${url(a)}/zwei-faktor`, options),
            },
            disable: {
                title: 'Konto sperren?',
                description: 'Die Person wird sofort abgemeldet und kann sich nicht mehr anmelden. Ihre Einträge bleiben erhalten.',
                confirm: 'Sperren',
                tone: 'destructive',
                run: (a) => router.patch(url(a), { disabled: true }, options),
            },
            enable: {
                title: 'Konto entsperren?',
                description: 'Die Person kann sich wieder anmelden.',
                confirm: 'Entsperren',
                tone: 'default',
                run: (a) => router.patch(url(a), { disabled: false }, options),
            },
        };
    const text = action && texts[action.type];

    return (
        <AppLayout
            title="Konten und Rollen"
            current="admin-accounts"
            breadcrumbs={[{ label: 'Administration', href: '/admin' }, { label: 'Konten und Rollen' }]}
        >
            <PageHeader
                title="Konten und Rollen"
                description="Lesen: alles ansehen und exportieren. Bearbeiten: Rechnungen und Budgetentwurf. Verwalten: zusätzlich Beschlüsse, Import und Administration."
                actions={
                    <Button icon={<UserPlus />} onClick={() => setCreating(true)}>
                        Konto anlegen
                    </Button>
                }
            />
            {new_password && (
                <Alert variant="success" title={`Einmalpasswort für ${new_password.email}`} announce>
                    <p className="mb-3">
                        Nur jetzt sichtbar. Bitte auf sicherem Weg weitergeben. Bei der ersten Anmeldung wählt die Person ein eigenes Passwort.
                    </p>
                    <CopyField label="Einmalpasswort" value={new_password.password} />
                </Alert>
            )}
            <Card>
                <CardContent className="pt-5">
                    <Table scrollLabel="Konten">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Person</TableHead>
                                <TableHead>Rolle</TableHead>
                                <TableHead>Zweiter Faktor</TableHead>
                                <TableHead>Letzte Anmeldung</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktionen</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {accounts.map((a) => (
                                <TableRow key={a.id}>
                                    <TableCell>
                                        {a.name} {a.disabled && <Badge variant="destructive">Gesperrt</Badge>}
                                        <div className="text-muted-foreground text-xs">{a.email}</div>
                                    </TableCell>
                                    <TableCell>
                                        {a.self ? (
                                            a.role_label
                                        ) : (
                                            <NativeSelect
                                                aria-label={`Rolle von ${a.name}`}
                                                value={a.role}
                                                onChange={(e) => router.patch(url(a), { role: e.target.value }, { preserveScroll: true })}
                                                className="w-40"
                                            >
                                                {roles.map((r) => (
                                                    <option key={r.value} value={r.value}>
                                                        {r.label}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {a.second_factor ? <Badge variant="success">Eingerichtet</Badge> : <Badge variant="outline">Fehlt</Badge>}
                                    </TableCell>
                                    <TableCell>{a.last_login_at ? formatDateTime(a.last_login_at) : 'Noch nie'}</TableCell>
                                    <TableCell className="text-right">
                                        {!a.self && (
                                            <MoreMenu
                                                label={`Aktionen für ${a.name}`}
                                                items={[
                                                    {
                                                        id: 'password',
                                                        label: 'Neues Passwort setzen',
                                                        onSelect: () => setAction({ type: 'password', account: a }),
                                                    },
                                                    {
                                                        id: 'factor',
                                                        label: 'Zweiten Faktor zurücksetzen',
                                                        disabled: !a.second_factor,
                                                        onSelect: () => setAction({ type: 'factor', account: a }),
                                                    },
                                                    a.disabled
                                                        ? {
                                                              id: 'enable',
                                                              label: 'Entsperren',
                                                              onSelect: () => setAction({ type: 'enable', account: a }),
                                                          }
                                                        : {
                                                              id: 'disable',
                                                              label: 'Sperren',
                                                              destructive: true,
                                                              onSelect: () => setAction({ type: 'disable', account: a }),
                                                          },
                                                ]}
                                            />
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
            {creating && (
                <FormDialog
                    title="Konto anlegen"
                    description="Das Passwort wird erzeugt und einmal angezeigt."
                    submitLabel="Anlegen"
                    url="/admin/konten"
                    initial={{ name: '', email: '', role: 'reader' }}
                    fields={[
                        { name: 'name', label: 'Name', required: true, input: { maxLength: 120, autoComplete: 'off' } },
                        { name: 'email', label: 'E-Mail', required: true, input: { type: 'email', autoComplete: 'off' } },
                        {
                            name: 'role',
                            label: 'Rolle',
                            required: true,
                            render: (value, set) => (
                                <NativeSelect value={value} onChange={(e) => set(e.target.value)}>
                                    {roles.map((r) => (
                                        <option key={r.value} value={r.value}>
                                            {r.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            ),
                        },
                    ]}
                    onClose={() => setCreating(false)}
                />
            )}
            {action && text && (
                <AlertDialog
                    open
                    onOpenChange={() => setAction(null)}
                    title={`${action.account.name}: ${text.title}`}
                    description={text.description}
                    confirmLabel={text.confirm}
                    tone={text.tone}
                    onConfirm={() => text.run(action.account)}
                />
            )}
        </AppLayout>
    );
}
