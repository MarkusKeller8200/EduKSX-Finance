import AppLayout from '@/layouts/app-layout';
import { Button, Card, CardContent, CardHeader, Checkbox, Field, Input, PageHeader } from '@eduksx/ui';
import { useForm } from '@inertiajs/react';

type Value = string | number | boolean | null;

interface Item {
    key: string;
    type: string;
    label: string;
    hint: string | null;
    unit: string | null;
    min: number | null;
    max: number | null;
    value: Value;
    locked: boolean;
}

function Group({ label, items }: { label: string; items: Item[] }) {
    // Schlüssel enthalten Punkte: Werte flach führen und erst beim Senden verpacken
    const { data, setData, put, processing, transform, isDirty } = useForm<{ values: Record<string, Value> }>({
        values: Object.fromEntries(items.filter((i) => !i.locked).map((i) => [i.key, i.value])),
    });
    const set = (key: string, value: Value) => setData((d) => ({ values: { ...d.values, [key]: value } }));
    return (
        <Card>
            <CardHeader title={label} />
            <CardContent>
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        transform((d) => ({
                            values: Object.fromEntries(
                                Object.entries(d.values).map(([k, v]) => [k, items.find((i) => i.key === k)?.type === 'int' ? Number(v) : v]),
                            ),
                        }));
                        put('/admin/einstellungen', { preserveScroll: true });
                    }}
                >
                    {items.map((i) => {
                        const hint = [i.hint, i.locked && 'Durch die Umgebung des Servers festgelegt.'].filter(Boolean).join(' ');
                        const value = i.locked ? i.value : data.values[i.key];
                        return i.type === 'bool' ? (
                            <Checkbox
                                key={i.key}
                                label={i.label}
                                hint={hint || undefined}
                                disabled={i.locked}
                                checked={value === true}
                                onChange={(e) => set(i.key, e.target.checked)}
                            />
                        ) : (
                            <Field key={i.key} label={i.unit ? `${i.label} (${i.unit})` : i.label} hint={hint || undefined} disabled={i.locked}>
                                <Input
                                    type={i.type === 'int' ? 'number' : i.type === 'email' ? 'email' : i.type === 'url' ? 'url' : 'text'}
                                    min={i.min ?? undefined}
                                    max={i.max ?? undefined}
                                    value={String(value ?? '')}
                                    onChange={(e) => set(i.key, e.target.value)}
                                />
                            </Field>
                        );
                    })}
                    <div>
                        <Button type="submit" loading={processing} disabled={!isDirty}>
                            Speichern
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

export default function AdminSettings({ groups }: { groups: { key: string; label: string; items: Item[] }[] }) {
    return (
        <AppLayout
            title="Einstellungen"
            current="admin-settings"
            breadcrumbs={[{ label: 'Administration', href: '/admin' }, { label: 'Einstellungen' }]}
        >
            <PageHeader title="Einstellungen" description="Gelten für die ganze Anwendung." />
            <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
                {groups
                    .filter((g) => g.items.length > 0)
                    .map((g) => (
                        <Group key={g.key} label={g.label} items={g.items} />
                    ))}
            </div>
        </AppLayout>
    );
}
