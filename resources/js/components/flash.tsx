import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CheckCircle2, TriangleAlert } from 'lucide-react';

export function Flash() {
    const { flash } = usePage<SharedData>().props;
    if (!flash?.success && !flash?.error) {
        return null;
    }
    return (
        <div className="space-y-2" role="status" aria-live="polite">
            {flash.success && (
                <div className="flex items-center gap-2 rounded-md border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100">
                    <CheckCircle2 className="size-4" /> {flash.success}
                </div>
            )}
            {flash.error && (
                <div className="flex items-center gap-2 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100">
                    <TriangleAlert className="size-4" /> {flash.error}
                </div>
            )}
        </div>
    );
}
