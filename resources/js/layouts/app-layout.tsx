import { Flash } from '@/components/flash';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import { type BreadcrumbItem } from '@/types';

interface AppLayoutProps {
    children: React.ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}

export default function AppLayout({ children, breadcrumbs }: AppLayoutProps) {
    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            <main className="flex flex-1 flex-col gap-4 p-4">
                <Flash />
                {children}
            </main>
        </AppLayoutTemplate>
    );
}
