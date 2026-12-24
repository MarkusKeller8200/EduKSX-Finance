import { type Finding } from '@/types';
import { Info, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

/** Hinweise aus der Prüfung der Excel-Datei (Plausibilitätsprüfung) */
export function Findings({ findings, title = 'Prüfung der Excel-Datei' }: { findings: Finding[]; title?: string }) {
    const [all, setAll] = useState(false);
    if (!findings || findings.length === 0) {
        return <p className="text-muted-foreground text-sm">Keine Auffälligkeiten gefunden.</p>;
    }
    const warnings = findings.filter((f) => f.level === 'warning');
    const infos = findings.filter((f) => f.level !== 'warning');
    const shown = all ? [...warnings, ...infos] : warnings.slice(0, 12);
    return (
        <div className="space-y-2">
            <p className="text-sm font-medium">
                {title}: {warnings.length} Warnungen, {infos.length} Hinweise
            </p>
            <ul className="space-y-1 text-sm">
                {shown.map((f, i) => (
                    <li key={i} className="flex gap-2">
                        {f.level === 'warning' ? <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" /> : <Info className="text-muted-foreground mt-0.5 size-4 shrink-0" />}
                        <span>
                            <span className="text-muted-foreground font-mono text-xs">
                                {f.sheet}
                                {f.cell ? `!${f.cell}` : ''}
                            </span>{' '}
                            {f.message}
                        </span>
                    </li>
                ))}
            </ul>
            {(warnings.length > 12 || infos.length > 0) && (
                <button type="button" className="text-sm underline underline-offset-4" onClick={() => setAll(!all)}>
                    {all ? 'Weniger anzeigen' : `Alle ${findings.length} anzeigen`}
                </button>
            )}
        </div>
    );
}
