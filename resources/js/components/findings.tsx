import { type Finding } from '@/types';
import { Button } from '@eduksx/ui';
import { Info, TriangleAlert } from '@eduksx/ui/lucide';
import { useState } from 'react';

/** Hinweise aus der Prüfung der Excel-Datei (Plausibilitätsprüfung) */
export function Findings({ findings, title = 'Prüfung der Excel-Datei' }: { findings: Finding[]; title?: string }) {
    const [all, setAll] = useState(false);
    if (findings.length === 0) {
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
                        {f.level === 'warning' ? (
                            <TriangleAlert className="text-warning mt-0.5 size-4 shrink-0" aria-label="Warnung" />
                        ) : (
                            <Info className="text-info mt-0.5 size-4 shrink-0" aria-label="Hinweis" />
                        )}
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
                <Button variant="outline" size="sm" onClick={() => setAll(!all)}>
                    {all ? 'Weniger anzeigen' : `Alle ${findings.length} anzeigen`}
                </Button>
            )}
        </div>
    );
}
