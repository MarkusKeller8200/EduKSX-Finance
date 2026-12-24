import { Facts } from '@/components/finance';
import AppLayout from '@/layouts/app-layout';
import { Alert, Card, CardContent, CardHeader, PageHeader } from '@eduksx/ui';

interface Props {
    imprint: { operator: string; address: string; contact: string; privacy_contact: string };
}

const mail = (address: string) => (address ? <a href={`mailto:${address}`}>{address}</a> : 'nicht erfasst');

export default function Imprint({ imprint }: Props) {
    return (
        <AppLayout title="Impressum">
            <PageHeader title="Impressum" />
            {!imprint.operator && (
                <Alert variant="warning">
                    Die Angaben zur Betreiberin fehlen noch. Erfasst werden sie in der Administration unter «Einstellungen».
                </Alert>
            )}
            <Card className="max-w-3xl">
                <CardHeader title="Betreiberin dieser Anwendung" />
                <CardContent>
                    <Facts
                        items={[
                            ['Name', imprint.operator || 'nicht erfasst'],
                            ['Anschrift', imprint.address || 'nicht erfasst'],
                            ['Anfragen', mail(imprint.contact)],
                            ['Datenschutz', mail(imprint.privacy_contact)],
                        ]}
                    />
                </CardContent>
            </Card>
            <Card className="max-w-3xl">
                <CardHeader title="Software" />
                <CardContent className="text-sm">
                    <p>
                        EduKSX-Finance ist freie Software unter der Lizenz AGPL-3.0-or-later, entwickelt von MarKusSXCH. Angaben zu Lizenzen und
                        Haftung stehen unter <a href="/rechtliches">Rechtliches</a>.
                    </p>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
