import { percent, usageTone } from '@/lib/format';

export function UsageBar({ usage }: { usage: number | null }) {
    const width = usage === null ? 0 : Math.min(100, Math.max(0, usage * 100));
    return (
        <div className="flex items-center gap-2" title={`Ausgeschöpft: ${percent(usage)}`}>
            <div className="bg-muted h-2 w-24 overflow-hidden rounded-full" role="progressbar" aria-valuenow={Math.round(width)} aria-valuemin={0} aria-valuemax={100}>
                <div className={`h-full ${usageTone(usage)}`} style={{ width: `${width}%` }} />
            </div>
            <span className="text-muted-foreground w-14 text-right text-xs tabular-nums">{percent(usage)}</span>
        </div>
    );
}
