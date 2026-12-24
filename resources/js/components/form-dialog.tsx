import { Button, Dialog, type DialogProps, Field, Input, Textarea } from '@eduksx/ui';
import { useForm } from '@inertiajs/react';
import { type InputHTMLAttributes, type ReactNode, useId } from 'react';

type Values = Record<string, string | number | boolean | null>;

export interface FormField {
    name: string;
    label: string;
    hint?: ReactNode;
    required?: boolean;
    /** mehrzeilig */
    long?: boolean;
    input?: InputHTMLAttributes<HTMLInputElement>;
    /** eigenes Feld statt Textfeld, z. B. Auswahl */
    render?: (value: string, set: (value: string) => void) => ReactNode;
}

interface Props {
    title: string;
    description?: ReactNode;
    size?: DialogProps['size'];
    submitLabel: string;
    url: string;
    method?: 'post' | 'put' | 'patch';
    initial: Values;
    fields: FormField[];
    onClose: () => void;
}

/** Dialog mit Formular: Felder, Fehler des Servers, Knopf mit Ladeanzeige. Schliesst nach Erfolg. */
export function FormDialog({ title, description, size, submitLabel, url, method = 'post', initial, fields, onClose }: Props) {
    const id = useId();
    const { data, setData, submit, processing, errors } = useForm<Values>(initial);
    return (
        <Dialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={title}
            description={description}
            size={size}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button type="submit" form={id} loading={processing}>
                        {submitLabel}
                    </Button>
                </>
            }
        >
            <form
                id={id}
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    submit(method, url, {
                        preserveScroll: true,
                        onSuccess: (page) => !(page.props.flash as { error?: string } | undefined)?.error && onClose(),
                    });
                }}
            >
                {fields.map((f) => {
                    const value = String(data[f.name] ?? '');
                    const set = (v: string) => setData(f.name, v);
                    return (
                        <Field key={f.name} label={f.label} hint={f.hint} required={f.required} error={errors[f.name]}>
                            {f.render ? (
                                f.render(value, set)
                            ) : f.long ? (
                                <Textarea rows={3} maxLength={1000} value={value} onChange={(e) => set(e.target.value)} />
                            ) : (
                                <Input value={value} onChange={(e) => set(e.target.value)} {...f.input} />
                            )}
                        </Field>
                    );
                })}
            </form>
        </Dialog>
    );
}

/** Felder zu einem Beschluss: Datum, Organ, Nummer */
export const DECISION_FIELDS: FormField[] = [
    { name: 'decided_on', label: 'Beschluss vom', required: true, input: { type: 'date' } },
    {
        name: 'decided_by',
        label: 'Beschlossen durch',
        required: true,
        hint: 'Zuständiges Organ, z. B. Schulpflege oder Gemeindeversammlung',
        input: { maxLength: 120 },
    },
    { name: 'decision_ref', label: 'Beschlussnummer', input: { maxLength: 120 } },
];

export const MONEY_INPUT: InputHTMLAttributes<HTMLInputElement> = { inputMode: 'decimal', placeholder: "z. B. 1'234.50" };
